<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\StockService;

class StockController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('stock.view');
        $companyId  = CompanyMiddleware::companyId();
        $search     = trim((string)($_GET['q'] ?? ''));
        $rows       = StockService::overview($companyId, $search);
        $warehouses = Warehouse::allForCompany($companyId);

        $pageTitle = 'Остатки на складе';
        ob_start();
        require ROOT_DIR . '/views/stock/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function productMovements(string $productId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('stock.view');
        $companyId = CompanyMiddleware::companyId();
        $product   = Product::findForCompany((int)$productId, $companyId);
        if (!$product) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }
        $balances = StockService::balancesForProduct($companyId, (int)$productId);
        $history  = StockService::historyForProduct($companyId, (int)$productId);

        $pageTitle = 'Движение товара';
        ob_start();
        require ROOT_DIR . '/views/stock/movements.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function transferCreate(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('stock.transfer');
        $companyId  = CompanyMiddleware::companyId();
        $warehouses = Warehouse::allForCompany($companyId);

        $pageTitle = 'Новое перемещение';
        ob_start();
        require ROOT_DIR . '/views/stock/transfer.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function adjustCreate(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('stock.adjust');
        $companyId  = CompanyMiddleware::companyId();
        $direction  = ($_GET['direction'] ?? 'in') === 'out' ? 'out' : 'in';
        $warehouses = Warehouse::allForCompany($companyId);

        $pageTitle = $direction === 'out' ? 'Расход товара' : 'Приход товара';
        ob_start();
        require ROOT_DIR . '/views/stock/adjust.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function apiBalances(string $productId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('stock.view');
        $companyId = CompanyMiddleware::companyId();
        $product   = Product::findForCompany((int)$productId, $companyId);
        if (!$product) {
            Response::json(['error' => 'Товар не найден'], 404);
            return;
        }
        Response::json(['balances' => StockService::balancesForProduct($companyId, (int)$productId)]);
    }

    public function apiTransfer(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('stock.transfer');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        $payload   = $this->payloadFromJsonRequest();
        try {
            $result = StockService::transfer(
                $companyId,
                (int)($payload['from_warehouse_id'] ?? 0),
                (int)($payload['to_warehouse_id'] ?? 0),
                (int)($payload['product_id'] ?? 0),
                (string)($payload['quantity'] ?? '0'),
                $userId,
                trim((string)($payload['idempotency_key'] ?? '')),
                trim((string)($payload['notes'] ?? ''))
            );
            Response::json(['ok' => true] + $result, 201);
        } catch (\Throwable $e) {
            Response::json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiAdjust(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('stock.adjust');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        $payload   = $this->payloadFromJsonRequest();
        $direction = ($payload['direction'] ?? 'in') === 'out' ? 'out' : 'in';
        $warehouseId = (int)($payload['warehouse_id'] ?? 0);
        $productId   = (int)($payload['product_id'] ?? 0);
        $qty         = (string)($payload['quantity'] ?? '0');
        $reason      = trim((string)($payload['reason'] ?? ''));
        $notes       = trim((string)($payload['notes'] ?? ''));

        $db = \App\Core\Database::getInstance();
        $db->beginTransaction();
        try {
            if ($reason === '') {
                throw new \RuntimeException('Укажите причину.');
            }
            // Open the transaction here so the StockService mutation and the
            // products.stock_quantity sync below commit (or roll back) together —
            // adjustIn/adjustOut detect this open tx and join it instead of
            // committing on their own.
            $newBalance = $direction === 'out'
                ? StockService::adjustOut($companyId, $warehouseId, $productId, $qty, $userId, $reason, $notes)
                : StockService::adjustIn($companyId, $warehouseId, $productId, $qty, $userId, $reason, $notes);

            $delta = $direction === 'out' ? ('-' . $qty) : $qty;
            $db->prepare('UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ? AND company_id = ?')
                ->execute([$delta, $productId, $companyId]);

            $db->commit();

            \App\Services\ActivityLogger::log(
                $direction === 'out' ? 'stock_adjustment_out' : 'stock_adjustment_in',
                $companyId,
                $userId,
                'product',
                $productId,
                ['warehouse_id' => $warehouseId, 'quantity' => $qty, 'reason' => $reason]
            );

            Response::json(['ok' => true, 'balance' => $newBalance]);
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            Response::json(['error' => $e->getMessage()], 422);
        }
    }

    private function payloadFromJsonRequest(): array
    {
        $input = json_decode((string)file_get_contents('php://input'), true);
        return is_array($input) ? $input : [];
    }
}
