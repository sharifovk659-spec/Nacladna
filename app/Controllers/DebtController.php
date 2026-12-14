<?php

namespace App\Controllers;

use App\Core\Database;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SubscriptionMiddleware;
use App\Services\ActivityLogger;
use App\Services\PaymentException;
use App\Services\PaymentService;
use App\Services\RateLimiter;

class DebtController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('debts.view');
        $companyId = CompanyMiddleware::companyId();
        $db        = Database::getInstance();
        $search    = trim($_GET['q'] ?? '');

        $where  = "c.company_id = ? AND c.status='active'";
        $params = [$companyId];
        if ($search !== '') {
            $where   .= " AND (c.name LIKE ? OR c.phone LIKE ?)";
            $like     = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $debtors = $db->prepare(
            "SELECT c.*,
               COALESCE(SUM(i.debt_amount), 0) + c.opening_debt AS total_debt
             FROM clients c
             LEFT JOIN invoices i ON i.client_id=c.id
                AND i.deleted_at IS NULL
                AND i.status IN ('unpaid', 'partial')
                AND i.debt_amount > 0
             WHERE {$where}
             GROUP BY c.id
             HAVING total_debt > 0
             ORDER BY total_debt DESC"
        );
        $debtors->execute($params);
        $debtors = $debtors->fetchAll();

        $totalDebt = array_sum(array_column($debtors, 'total_debt'));

        $pageTitle = 'Долги';
        ob_start();
        require ROOT_DIR . '/views/debts/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function show(string $clientId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('debts.view');
        $companyId = CompanyMiddleware::companyId();
        $db        = Database::getInstance();

        $client = $db->prepare("SELECT * FROM clients WHERE id=? AND company_id=? LIMIT 1");
        $client->execute([(int)$clientId, $companyId]);
        $client = $client->fetch();
        if (!$client) { http_response_code(404); require ROOT_DIR . '/views/errors/404.php'; return; }

        $invoices = $db->prepare(
            "SELECT * FROM invoices
             WHERE client_id=? AND company_id=?
               AND deleted_at IS NULL
               AND status IN ('unpaid', 'partial')
             ORDER BY invoice_date DESC"
        );
        $invoices->execute([(int)$clientId, $companyId]);
        $invoices = $invoices->fetchAll();

        $payments = $db->prepare(
            "SELECT p.*, i.invoice_number FROM payments p JOIN invoices i ON i.id=p.invoice_id WHERE p.client_id=? AND p.company_id=? ORDER BY p.created_at DESC LIMIT 20"
        );
        $payments->execute([(int)$clientId, $companyId]);
        $payments = $payments->fetchAll();

        $totalDebt = (float)$client['opening_debt'];
        foreach ($invoices as $inv) {
            $totalDebt += (float)$inv['debt_amount'];
        }

        // Phase 07.4 UI — advance balance + active advances for the allocate control.
        $advanceBalance = '0.00';
        $activeAdvances = [];
        try {
            $advanceBalance = \App\Services\AdvanceService::balanceForClient($companyId, (int)$clientId);
            $activeAdvances = array_values(array_filter(
                \App\Services\AdvanceService::listForClient($companyId, (int)$clientId),
                static fn($a) => $a['status'] === 'active'
            ));
        } catch (\Throwable $e) {
            // advances tables may be missing on main DB.
        }

        $error = $_SESSION['debt_error'] ?? null;
        unset($_SESSION['debt_error']);
        $flash = $_SESSION['flash_success'] ?? null;
        unset($_SESSION['flash_success']);

        $pageTitle = 'Долг: ' . htmlspecialchars($client['name']);
        ob_start();
        require ROOT_DIR . '/views/debts/show.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function pay(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('debts.manage');
        PermissionMiddleware::require('payments.create');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = $_SESSION['user_id'];

        // Per-user cap. Idempotency is preserved: a replay with the same key
        // that squeezes through will get the same payment_id back from the
        // service; a replay that hits the cap simply retries later and the
        // UNIQUE (company_id, idempotency_key) index still forbids a double
        // debit. Limit is well above legitimate wholesale throughput.
        (new RateLimiter())->enforce(
            "payment_create:{$companyId}:{$userId}",
            (int)($_ENV['RATE_LIMIT_PAYMENT_CREATE'] ?? 120), 60,
            'Слишком много платежей за минуту.'
        );

        $invoiceId = (int)($_POST['invoice_id'] ?? 0);
        $amount    = (string)($_POST['amount'] ?? '0');
        $method    = (string)($_POST['payment_method'] ?? 'cash');
        $idemKey   = isset($_POST['idempotency_key']) && $_POST['idempotency_key'] !== ''
            ? (string)$_POST['idempotency_key']
            : null;

        // Never trust client_id from POST — derive it from the authed invoice
        // record so a cross-tenant attacker cannot even cause a redirect to a
        // client_id of another company.
        $invoice   = \App\Models\Invoice::findForCompany($invoiceId, $companyId);
        $clientId  = $invoice ? (int)$invoice['client_id'] : 0;
        if (!$invoice) {
            $_SESSION['debt_error'] = 'Накладная не найдена.';
            Response::redirect('/debts');
            return;
        }

        try {
            $result = PaymentService::recordPayment(
                $companyId,
                $invoiceId,
                $amount,
                $method,
                (int)$userId,
                $idemKey
            );
            $_SESSION['flash_success'] = 'Оплата ' . number_format((float)$result['amount'], 2) . ' с. принята.';
        } catch (PaymentException $e) {
            \App\Core\Logger::error('Debt payment failed: ' . $e->getTag());
            $_SESSION['debt_error'] = $e->getMessage();
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Debt payment crash: ' . $e->getMessage());
            $_SESSION['debt_error'] = 'Ошибка при обработке платежа.';
        }

        Response::redirect('/debts/' . $clientId);
    }

    /**
     * Phase 07.3 — multi-invoice allocation (FIFO) from a single payment.
     * JSON POST; returns the batch_id, allocations and leftover (if any).
     */
    public function apiApplyMulti(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('debts.manage');
        PermissionMiddleware::require('payments.create');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];

        (new RateLimiter())->enforce(
            "payment_apply:{$companyId}:{$userId}",
            (int)($_ENV['RATE_LIMIT_PAYMENT_APPLY'] ?? 60), 60,
            'Слишком много распределений за минуту.'
        );

        $payload = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($payload)) { Response::json(['error' => 'invalid_json'], 400); return; }

        $clientId = (int)($payload['client_id'] ?? 0);
        $amount   = (string)($payload['amount'] ?? '0');
        $method   = (string)($payload['payment_method'] ?? 'cash');

        try {
            $result = PaymentService::applyMulti($companyId, $clientId, $amount, $method, $userId);
            Response::json($result);
        } catch (PaymentException $e) {
            $code = $e->getTag() === PaymentService::ERR_NO_DEBT ? 409 : 422;
            Response::json(['error' => $e->getTag(), 'message' => $e->getMessage()], $code);
        } catch (\Throwable $e) {
            \App\Core\Logger::error('applyMulti failed: ' . $e->getMessage());
            Response::json(['error' => 'server_error'], 500);
        }
    }

    /**
     * Phase 07.3 — reverse a mistaken cash/card/bank payment. Requires a
     * written reason; the reversal row carries it so Audit Log can show
     * «кто, когда, почему». One reversal per original (DB UNIQUE).
     */
    public function apiReverse(string $paymentId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('debts.manage');
        PermissionMiddleware::require('payments.adjust');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];

        (new RateLimiter())->enforce(
            "payment_reverse:{$companyId}:{$userId}",
            (int)($_ENV['RATE_LIMIT_PAYMENT_REVERSE'] ?? 30), 60,
            'Слишком много сторнирований за минуту.'
        );

        $payload = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $reason  = (string)($payload['reason'] ?? '');

        try {
            $result = PaymentService::reverse($companyId, (int)$paymentId, $reason, $userId);
            Response::json($result);
        } catch (PaymentException $e) {
            $code = 422;
            if ($e->getTag() === PaymentService::ERR_PAYMENT_NOT_FOUND) { $code = 404; }
            if ($e->getTag() === PaymentService::ERR_ALREADY_REVERSED)  { $code = 409; }
            if ($e->getTag() === PaymentService::ERR_UNREVERSIBLE)      { $code = 409; }
            Response::json(['error' => $e->getTag(), 'message' => $e->getMessage()], $code);
        } catch (\Throwable $e) {
            \App\Core\Logger::error('reverse failed: ' . $e->getMessage());
            Response::json(['error' => 'server_error'], 500);
        }
    }
}
