<?php

namespace App\Controllers;

use App\Core\Database;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Helpers\Validator;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SubscriptionMiddleware;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceQrCode;
use App\Services\ActivityLogger;
use App\Services\InvoiceService;
use App\Services\PdfService;
use App\Services\RateLimiter;

class InvoiceController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.view');
        $companyId = CompanyMiddleware::companyId();
        $search = trim($_GET['q'] ?? '');
        $status = trim($_GET['status'] ?? '');
        $clientId = (int)($_GET['client_id'] ?? 0);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $dateFrom = trim($_GET['date_from'] ?? '');
        $dateTo = trim($_GET['date_to'] ?? '');
        $result = Invoice::all($companyId, $search, $status, $clientId, $page, 20, $dateFrom, $dateTo);

        $pageTitle = 'Накладные';
        extract($result);
        ob_start();
        require ROOT_DIR . '/views/invoices/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function create(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.create');
        SubscriptionMiddleware::check();

        $pageTitle = 'Новая накладная';
        $preClientId = (int)($_GET['client_id'] ?? 0);
        $invoice = null;
        $items = [];
        $old = $_SESSION['invoice_old'] ?? [];
        $error = $_SESSION['invoice_error'] ?? null;
        unset($_SESSION['invoice_old'], $_SESSION['invoice_error']);
        ob_start();
        require ROOT_DIR . '/views/invoices/create.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function edit(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.edit');
        SubscriptionMiddleware::check();

        $companyId = CompanyMiddleware::companyId();
        $invoice = Invoice::findForCompany((int)$id, $companyId);
        if (!$invoice) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        if (Invoice::hasReturns($companyId, (int)$id)) {
            $_SESSION['invoice_error'] = Invoice::HAS_RETURNS_ERROR;
            Response::redirect('/invoices/' . (int)$id);
        }

        $pageTitle = 'Редактировать накладную';
        $preClientId = (int)($invoice['client_id'] ?? 0);
        $items = Invoice::getItems((int)$id);
        $old = $_SESSION['invoice_old'] ?? [];
        $error = $_SESSION['invoice_error'] ?? null;
        unset($_SESSION['invoice_old'], $_SESSION['invoice_error']);
        ob_start();
        require ROOT_DIR . '/views/invoices/create.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function store(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.create');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId = (int)$_SESSION['user_id'];
        (new RateLimiter())->enforce(
            "invoice_create:{$companyId}:{$userId}",
            (int)($_ENV['RATE_LIMIT_INVOICE_CREATE'] ?? 120), 60,
            'Слишком много накладных за минуту.'
        );
        $data = $this->payloadFromRequest();

        try {
            $result = InvoiceService::create($companyId, $userId, $data, 'invoice_created');
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Invoice create failed: ' . $e->getMessage());
            $_SESSION['invoice_error'] = $e->getMessage();
            $_SESSION['invoice_old'] = $_POST;
            Response::redirect('/invoices/create');
        }

        $_SESSION['flash_success'] = 'Накладная ' . ($result['number'] ?? '') . ' создана!';
        Response::redirect('/invoices/' . $result['id']);
    }

    public function update(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.edit');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId = (int)$_SESSION['user_id'];
        $data = $this->payloadFromRequest();

        try {
            $result = InvoiceService::update((int)$id, $companyId, $userId, $data, 'invoice_updated');
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Invoice update failed: ' . $e->getMessage());
            $_SESSION['invoice_error'] = $e->getMessage();
            $_SESSION['invoice_old'] = $_POST;
            Response::redirect('/invoices/' . (int)$id . '/edit');
        }

        $_SESSION['flash_success'] = 'Накладная обновлена.';
        Response::redirect('/invoices/' . $result['id']);
    }

    public function show(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.view');
        $companyId = CompanyMiddleware::companyId();
        $invoice = Invoice::findForCompany((int)$id, $companyId);
        if (!$invoice) { http_response_code(404); require ROOT_DIR . '/views/errors/404.php'; return; }

        $items = Invoice::getItems((int)$id);
        $payments = Invoice::getPayments((int)$id);
        $db = Database::getInstance();
        $companySt = $db->prepare('SELECT * FROM companies WHERE id = ? LIMIT 1');
        $companySt->execute([$companyId]);
        $company = $companySt->fetch() ?: [];
        $companyLogoUrl = \App\Models\Company::logoPublicUrl($company['logo_path'] ?? null, $companyId);
        $qr = InvoiceQrCode::syncForInvoice((int)$id, $companyId);
        $qrImageDataUri = $qr
            ? InvoiceQrCode::imageDataUri($qr['qr_image_path'] ?? null, (string)$qr['public_url'])
            : null;
        $publicShareUrl = $qr ? (string)$qr['public_url'] : Invoice::shareUrl($invoice);
        // Phase 07.2 — Returns history + per-line already-returned qty for the form.
        $returnsHistory = [];
        $itemsReturned = [];
        try {
            $returnsHistory = \App\Services\ReturnService::listForInvoice($companyId, (int)$id);
            $rowsSt = $db->prepare(
                "SELECT ri.source_invoice_item_id AS iid, COALESCE(SUM(ri.quantity), 0) AS qty
                 FROM return_items ri JOIN returns r ON r.id = ri.return_id
                 WHERE r.company_id = ? AND r.source_invoice_id = ? AND r.status != 'cancelled'
                 GROUP BY ri.source_invoice_item_id"
            );
            $rowsSt->execute([$companyId, (int)$id]);
            foreach ($rowsSt->fetchAll() as $r) { $itemsReturned[(int)$r['iid']] = (float)$r['qty']; }
        } catch (\Throwable $e) {
            // returns tables may be missing on main DB; keep empty arrays.
        }
        // Phase 07.4/07.5 UI — advance balance + confirmer candidates for the
        // return form's overflow strategy (advance / cash_refund).
        $clientAdvanceBalance = '0.00';
        $confirmerCandidates = [];
        try {
            if (!empty($invoice['client_id'])) {
                $clientAdvanceBalance = \App\Services\AdvanceService::balanceForClient($companyId, (int)$invoice['client_id']);
            }
            $myUserId = (int)($_SESSION['user_id'] ?? 0);
            foreach (\App\Models\CompanyUser::listForCompany($companyId) as $cu) {
                if ((int)$cu['user_id'] === $myUserId || $cu['status'] !== 'active') { continue; }
                $confirmerCandidates[] = [
                    'user_id' => (int)$cu['user_id'],
                    'label' => trim((string)($cu['display_name'] ?: trim($cu['first_name'] . ' ' . $cu['last_name']))) ?: ('ID ' . $cu['user_id']),
                ];
            }
        } catch (\Throwable $e) {
            // advances tables may be missing on main DB; keep safe defaults.
        }
        $pageTitle = 'Накладная ' . $invoice['invoice_number'];
        ob_start();
        require ROOT_DIR . '/views/invoices/show.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function pdf(string $id): void
    {
        [$invoice, $items, $company, , , $orderNumber, $agentName] = $this->loadInvoiceForPdf($id);

        $pdf = new PdfService();
        $pdf->generate($invoice, $items, $company, null, null, $orderNumber, $agentName);
    }

    public function print(string $id): void
    {
        $this->pdf($id);
    }

    public function downloadPdf(string $id): void
    {
        [$invoice, $items, $company, , , $orderNumber, $agentName] = $this->loadInvoiceForPdf($id);

        $pdf = new PdfService();
        $pdf->download($invoice, $items, $company, null, null, $orderNumber, $agentName);
    }

    public function sendTelegram(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.print');
        Csrf::verifyRequest();

        [$invoice, $items, $company, , , $orderNumber, $agentName] = $this->loadInvoiceForPdf($id);

        $pdf = new PdfService();
        $bytes = $pdf->renderInvoiceBytes($invoice, $items, $company, null, null, $orderNumber, $agentName);

        $userId = (int)($_SESSION['user_id'] ?? 0);
        $ok = \App\Services\TelegramDocumentSender::sendToUser(
            $userId, $bytes, 'invoice-' . $invoice['invoice_number'] . '.pdf',
            'Накладная № ' . $invoice['invoice_number']
        );
        Response::json(['ok' => $ok]);
    }

    /** @return array{0:array,1:array,2:array,3:?string,4:?string,5:?string,6:?string} */
    private function loadInvoiceForPdf(string $id): array
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.print');
        $companyId = CompanyMiddleware::companyId();
        $invoice = Invoice::findForCompany((int)$id, $companyId);
        if (!$invoice) { http_response_code(404); die('Not found'); }

        $items = Invoice::getItems((int)$id);
        $db = Database::getInstance();
        $company = $db->prepare("SELECT * FROM companies WHERE id=? LIMIT 1");
        $company->execute([$companyId]);
        $company = $company->fetch();

        // Still synced so the public QR-share link (Invoice show page's
        // "Поделиться") keeps working — just no longer rendered on the
        // printed document itself (not part of the approved print mockups).
        $qr = InvoiceQrCode::syncForInvoice((int)$id, $companyId);
        $qrImageDataUri = $qr
            ? InvoiceQrCode::imageDataUri($qr['qr_image_path'] ?? null, (string)$qr['public_url'])
            : null;

        $orderNumber = null;
        $agentName = null;
        if (($invoice['source_type'] ?? '') === 'agent_order' && !empty($invoice['source_id'])) {
            $ord = $db->prepare(
                "SELECT ao.order_number, cu.display_name AS agent_name
                 FROM agent_orders ao
                 JOIN company_users cu ON cu.id = ao.agent_id
                 WHERE ao.id=? AND ao.company_id=? LIMIT 1"
            );
            $ord->execute([(int)$invoice['source_id'], $companyId]);
            $ordRow = $ord->fetch();
            if ($ordRow) {
                $orderNumber = $ordRow['order_number'] ?: null;
                $agentName   = $ordRow['agent_name'] ?: null;
            }
        }

        return [$invoice, $items, $company, $qrImageDataUri, $qr['public_url'] ?? null, $orderNumber, $agentName];
    }

    /** Public read-only invoice page (QR link). No authentication. */
    public function publicShow(string $uuid): void
    {
        $public = InvoiceQrCode::findPublicByUuid($uuid);
        if (!$public) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        InvoiceQrCode::recordScan((int)$public['qr_id']);
        $items = InvoiceQrCode::mapPublicItems(Invoice::getItems((int)$public['invoice_id']));

        $invoice = [
            'invoice_number' => $public['invoice_number'],
            'invoice_date' => $public['invoice_date'],
            'subtotal' => $public['subtotal'],
            'discount' => $public['discount'],
            'total' => $public['total'],
            'paid_amount' => $public['paid_amount'],
            'debt_amount' => $public['status'] === 'cancelled' ? 0 : $public['debt_amount'],
            'status' => $public['status'],
            'notes' => $public['notes'],
            'client_name' => $public['client_name'],
            'client_phone' => $public['client_phone'],
        ];
        $companyLogoUrl = (string)($public['company_logo_url'] ?? '');
        $company = [
            'name' => $public['company_name'],
            'phone' => $public['company_phone'],
        ];

        $pageTitle = 'Накладная ' . $invoice['invoice_number'];
        $hideNav = true;
        $hideHeader = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/invoices/public.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function duplicate(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.create');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId = (int)$_SESSION['user_id'];
        try {
            $result = InvoiceService::duplicate((int)$id, $companyId, $userId, 'invoice_duplicated');
            $_SESSION['flash_success'] = 'Накладная дублирована.';
            Response::redirect('/invoices/' . $result['id'] . '/edit');
        } catch (\Throwable $e) {
            $_SESSION['invoice_error'] = $e->getMessage();
            Response::redirect('/invoices/' . (int)$id);
        }
    }

    public function cancel(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.cancel');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId = (int)$_SESSION['user_id'];
        try {
            InvoiceService::cancel((int)$id, $companyId, $userId, 'invoice_cancelled');
            $_SESSION['flash_success'] = 'Накладная отменена.';
        } catch (\Throwable $e) {
            $_SESSION['invoice_error'] = $e->getMessage();
        }
        Response::redirect('/invoices/' . (int)$id);
    }

    public function destroy(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.delete');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId = (int)$_SESSION['user_id'];
        try {
            InvoiceService::softDelete((int)$id, $companyId, $userId, 'invoice_deleted');
            $_SESSION['flash_success'] = 'Накладная удалена.';
            Response::redirect('/invoices');
        } catch (\Throwable $e) {
            $_SESSION['invoice_error'] = $e->getMessage();
            Response::redirect('/invoices/' . (int)$id);
        }
    }

    public function apiIndex(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.view');
        $companyId = CompanyMiddleware::companyId();
        Response::json(Invoice::all(
            $companyId,
            trim($_GET['q'] ?? ''),
            trim($_GET['status'] ?? ''),
            (int)($_GET['client_id'] ?? 0),
            max(1, (int)($_GET['page'] ?? 1)),
            min(100, max(1, (int)($_GET['per_page'] ?? 20))),
            trim($_GET['date_from'] ?? ''),
            trim($_GET['date_to'] ?? '')
        ));
    }

    public function apiShow(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.view');
        $companyId = CompanyMiddleware::companyId();
        $invoice = Invoice::findForCompany((int)$id, $companyId);
        if (!$invoice) {
            Response::json(['error' => 'Not found'], 404);
        }

        Response::json([
            'invoice' => $invoice,
            'items' => Invoice::getItems((int)$id),
            'payments' => Invoice::getPayments((int)$id),
            'share_url' => Invoice::shareUrl($invoice),
        ]);
    }

    public function apiStore(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.create');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId = (int)$_SESSION['user_id'];
        (new RateLimiter())->enforce(
            "invoice_create:{$companyId}:{$userId}",
            (int)($_ENV['RATE_LIMIT_INVOICE_CREATE'] ?? 120), 60,
            'Слишком много накладных за минуту.'
        );
        try {
            $payload = $this->payloadFromJsonRequest();
            $result = InvoiceService::create($companyId, $userId, $payload, 'invoice_created_api');
            Response::json(['ok' => true] + $result, 201);
        } catch (\Throwable $e) {
            Response::json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiUpdate(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.edit');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId = (int)$_SESSION['user_id'];
        try {
            $result = InvoiceService::update((int)$id, $companyId, $userId, $this->payloadFromJsonRequest(), 'invoice_updated_api');
            Response::json(['ok' => true] + $result);
        } catch (\Throwable $e) {
            Response::json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiDelete(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.delete');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId = (int)$_SESSION['user_id'];
        try {
            InvoiceService::softDelete((int)$id, $companyId, $userId, 'invoice_deleted_api');
            Response::json(['ok' => true]);
        } catch (\Throwable $e) {
            Response::json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiCancel(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.cancel');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId = (int)$_SESSION['user_id'];
        try {
            InvoiceService::cancel((int)$id, $companyId, $userId, 'invoice_cancelled_api');
            Response::json(['ok' => true]);
        } catch (\Throwable $e) {
            Response::json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiDuplicate(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.create');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId = (int)$_SESSION['user_id'];
        try {
            $result = InvoiceService::duplicate((int)$id, $companyId, $userId, 'invoice_duplicated_api');
            Response::json(['ok' => true] + $result, 201);
        } catch (\Throwable $e) {
            Response::json(['error' => $e->getMessage()], 422);
        }
    }

    public function apiShare(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.share');
        $companyId = CompanyMiddleware::companyId();
        $invoice = Invoice::findForCompany((int)$id, $companyId);
        if (!$invoice) {
            Response::json(['error' => 'Not found'], 404);
        }

        $qr = InvoiceQrCode::syncForInvoice((int)$id, $companyId);
        $shareUrl = $qr ? (string)$qr['public_url'] : Invoice::shareUrl($invoice);
        $payload = [
            'ok' => true,
            'share_url' => $shareUrl,
        ];
        if ($qr) {
            $payload['public_uuid'] = (string)$qr['public_uuid'];
            $payload['qr_image_data_uri'] = InvoiceQrCode::imageDataUri(
                $qr['qr_image_path'] ?? null,
                (string)$qr['public_url']
            );
        }

        Response::json($payload);
    }

    public function apiCreateClient(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('clients.create');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $payload = $this->payloadFromJsonRequest();
        $validator = Validator::make($payload)
            ->required('name', 'Имя клиента')
            ->maxLen('name', 200, 'Имя клиента')
            ->phone('phone')
            ->maxLen('address', 500, 'Адрес');

        if (!$validator->isValid()) {
            Response::json(['error' => $validator->firstError()], 422);
        }

        $phone = trim((string)($payload['phone'] ?? ''));
        if ($phone !== '') {
            $phone = Validator::normalizePhone($phone);
        }

        $clientId = Client::create($companyId, [
            'name' => trim((string)$payload['name']),
            'phone' => $phone,
            'address' => trim((string)($payload['address'] ?? '')),
            'opening_debt' => '0',
        ]);

        Response::json([
            'ok' => true,
            'client' => Client::findForCompany($clientId, $companyId),
        ], 201);
    }

    private function payloadFromRequest(): array
    {
        $items = json_decode((string)($_POST['items_json'] ?? '[]'), true);
        if (!is_array($items)) {
            $items = [];
        }

        return [
            'client_id' => (int)($_POST['client_id'] ?? 0),
            'items' => $items,
            'discount' => (float)($_POST['discount'] ?? 0),
            'paid_amount' => (float)($_POST['paid_amount'] ?? 0),
            'payment_method' => trim((string)($_POST['payment_method'] ?? 'cash')),
            'notes' => trim((string)($_POST['notes'] ?? '')),
            'invoice_date' => trim((string)($_POST['invoice_date'] ?? date('Y-m-d'))),
            'due_date' => trim((string)($_POST['due_date'] ?? '')),
            'status' => trim((string)($_POST['status'] ?? '')),
            'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? '')),
        ];
    }

    private function payloadFromJsonRequest(): array
    {
        $input = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = [];
        }
        return $input;
    }
}
