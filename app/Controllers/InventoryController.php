<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Models\Warehouse;
use App\Services\InventoryConflictException;
use App\Services\InventoryService;

class InventoryController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('inventory.view');
        $companyId = CompanyMiddleware::companyId();
        $sessions  = InventoryService::listForCompany($companyId);

        $pageTitle = 'Инвентаризация';
        ob_start();
        require ROOT_DIR . '/views/inventory/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function create(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('inventory.create');
        $companyId  = CompanyMiddleware::companyId();
        $warehouses = Warehouse::allForCompany($companyId);

        $pageTitle = 'Новая инвентаризация';
        ob_start();
        require ROOT_DIR . '/views/inventory/create.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function show(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('inventory.view');
        $companyId = CompanyMiddleware::companyId();
        $session   = InventoryService::findForCompany($companyId, (int)$id);
        if (!$session) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }
        $canConfirm = PermissionMiddleware::can('inventory.confirm');
        $canCancel  = PermissionMiddleware::can('inventory.cancel');

        $pageTitle = 'Инвентаризация ' . $session['session_number'];
        ob_start();
        require ROOT_DIR . '/views/inventory/show.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function itemEdit(string $id, string $itemId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('inventory.create');
        $companyId = CompanyMiddleware::companyId();
        $item = InventoryService::findItem($companyId, (int)$id, (int)$itemId);
        if (!$item) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $pageTitle = 'Пересчёт товара';
        ob_start();
        require ROOT_DIR . '/views/inventory/item.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function confirmPage(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('inventory.view');
        $companyId = CompanyMiddleware::companyId();
        $session   = InventoryService::findForCompany($companyId, (int)$id);
        if (!$session) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }
        $canConfirm = PermissionMiddleware::can('inventory.confirm');

        $pageTitle = 'Подтверждение инвентаризации';
        ob_start();
        require ROOT_DIR . '/views/inventory/confirm.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function apiStore(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('inventory.create');
        Csrf::verifyRequest();
        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        $payload   = $this->payloadFromJsonRequest();
        try {
            $result = InventoryService::create($companyId, $userId, $payload);
            Response::json(['ok' => true] + $result, 201);
        } catch (\Throwable $e) {
            Response::json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiRecount(string $id, string $itemId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('inventory.create');
        Csrf::verifyRequest();
        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        $payload   = $this->payloadFromJsonRequest();
        try {
            $result = InventoryService::recount(
                $companyId,
                $userId,
                (int)$id,
                (int)$itemId,
                isset($payload['actual_quantity']) ? (string)$payload['actual_quantity'] : null,
                trim((string)($payload['discrepancy_reason'] ?? ''))
            );
            Response::json(['ok' => true] + $result);
        } catch (\Throwable $e) {
            Response::json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiConfirm(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('inventory.confirm');
        Csrf::verifyRequest();
        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        try {
            $result = InventoryService::confirm($companyId, $userId, (int)$id);
            Response::json(['ok' => true] + $result);
        } catch (InventoryConflictException $e) {
            Response::json(['error' => $e->getMessage(), 'conflicts' => $e->conflicts], 409);
        } catch (\Throwable $e) {
            Response::json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiCancel(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('inventory.cancel');
        Csrf::verifyRequest();
        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        try {
            $result = InventoryService::cancel($companyId, $userId, (int)$id);
            Response::json(['ok' => true] + $result);
        } catch (\Throwable $e) {
            Response::json(['error' => $e->getMessage()], 422);
        }
    }

    private function payloadFromJsonRequest(): array
    {
        $input = json_decode((string)file_get_contents('php://input'), true);
        return is_array($input) ? $input : [];
    }
}
