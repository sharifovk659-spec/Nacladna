<?php

namespace App\Controllers;

use App\Core\Database;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\PdfService;
use App\Services\PurchaseService;
use App\Services\TelegramDocumentSender;



class PurchaseController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('purchases.view');
        $companyId = CompanyMiddleware::companyId();
        $search    = trim((string)($_GET['q'] ?? ''));
        $purchases = PurchaseService::listForCompany($companyId, $search);

        $pageTitle = 'Закупки';
        ob_start();
        require ROOT_DIR . '/views/purchases/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function create(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('purchases.create');
        $companyId = CompanyMiddleware::companyId();
        $warehouse = Warehouse::defaultForCompany($companyId);
        $preSupplierId = (int)($_GET['supplier_id'] ?? 0);
        $preSupplier = $preSupplierId > 0 ? Supplier::findForCompany($preSupplierId, $companyId) : null;

        $pageTitle = 'Новая закупка';
        ob_start();
        require ROOT_DIR . '/views/purchases/create.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function show(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('purchases.view');
        $companyId = CompanyMiddleware::companyId();
        $purchase  = PurchaseService::findForCompany($companyId, (int)$id);
        if (!$purchase) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $canConfirm = $purchase['status'] === 'draft' && PermissionMiddleware::can('purchases.confirm');
        $canCancel  = $purchase['status'] === 'draft' && PermissionMiddleware::can('purchases.cancel');

        $pageTitle = 'Закупка ' . $purchase['purchase_number'];
        ob_start();
        require ROOT_DIR . '/views/purchases/show.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function pdf(string $id): void
    {
        [$purchase, $company] = $this->loadPurchaseForPdf($id);
        (new PdfService())->generatePurchase($purchase, $company);
    }

    public function sendTelegram(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('purchases.view');
        Csrf::verifyRequest();

        [$purchase, $company] = $this->loadPurchaseForPdf($id);
        $bytes = (new PdfService())->renderPurchaseBytes($purchase, $company);

        $userId = (int)($_SESSION['user_id'] ?? 0);
        $ok = TelegramDocumentSender::sendToUser(
            $userId, $bytes, 'purchase-' . $purchase['purchase_number'] . '.pdf',
            'Закупка № ' . $purchase['purchase_number']
        );
        Response::json(['ok' => $ok]);
    }

    /** @return array{0:array,1:array} */
    private function loadPurchaseForPdf(string $id): array
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('purchases.view');
        $companyId = CompanyMiddleware::companyId();
        $purchase  = PurchaseService::findForCompany($companyId, (int)$id);
        if (!$purchase) { http_response_code(404); die('Not found'); }

        $db = Database::getInstance();
        $companySt = $db->prepare("SELECT * FROM companies WHERE id=? LIMIT 1");
        $companySt->execute([$companyId]);
        $company = $companySt->fetch();

        $pd = \App\Services\FinanceService::purchasePaidDebt($companyId, $purchase);
        $purchase['paid_amount'] = $pd['paid'];
        $purchase['debt_amount'] = $pd['debt'];

        return [$purchase, $company];
    }

    public function apiStore(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('purchases.create');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        try {
            $payload = $this->payloadFromJsonRequest();
            $result  = PurchaseService::create($companyId, $userId, $payload);
            Response::json(['ok' => true] + $result, 201);
        } catch (\Throwable $e) {
            Response::json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiConfirm(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('purchases.confirm');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        try {
            $result = PurchaseService::confirm($companyId, $userId, (int)$id);
            Response::json(['ok' => true] + $result);
        } catch (\Throwable $e) {
            Response::json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiCancel(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('purchases.cancel');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        try {
            $result = PurchaseService::cancel($companyId, $userId, (int)$id);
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
