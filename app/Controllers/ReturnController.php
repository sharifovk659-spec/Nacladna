<?php

namespace App\Controllers;

use App\Core\Database;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SubscriptionMiddleware;
use App\Models\Invoice;
use App\Services\PdfService;
use App\Services\RateLimiter;
use App\Services\ReturnException;
use App\Services\ReturnService;
use App\Services\TelegramDocumentSender;

/**
 * Phase 07.2 — Returns. One service, both surfaces.
 */
class ReturnController
{
    public function invoiceReturns(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.view');
        $companyId = CompanyMiddleware::companyId();
        $invoiceId = (int)$id;

        $invoice = Invoice::findForCompany($invoiceId, $companyId);
        if (!$invoice) { Response::json(['error' => 'not_found'], 404); return; }

        Response::json([
            'invoice' => [
                'id' => (int)$invoice['id'],
                'number' => (string)$invoice['invoice_number'],
                'status' => (string)$invoice['status'],
                'total' => (string)$invoice['total'],
                'paid_amount' => (string)$invoice['paid_amount'],
                'debt_amount' => (string)$invoice['debt_amount'],
            ],
            'returns' => ReturnService::listForInvoice($companyId, $invoiceId),
        ]);
    }

    public function show(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.view');
        $companyId = CompanyMiddleware::companyId();
        $ret = ReturnService::findForCompany($companyId, (int)$id);
        if (!$ret) { Response::json(['error' => 'not_found'], 404); return; }
        Response::json(['return' => $ret]);
    }

    public function pdf(string $id): void
    {
        [$return, $items, $company] = $this->loadReturnForPdf($id);
        (new PdfService())->generateReturn($return, $items, $company);
    }

    public function sendTelegram(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.view');
        Csrf::verifyRequest();

        [$return, $items, $company] = $this->loadReturnForPdf($id);
        $bytes = (new PdfService())->renderReturnBytes($return, $items, $company);

        $userId = (int)($_SESSION['user_id'] ?? 0);
        $ok = TelegramDocumentSender::sendToUser(
            $userId, $bytes, 'return-' . $return['return_number'] . '.pdf',
            'Возврат № ' . $return['return_number']
        );
        Response::json(['ok' => $ok]);
    }

    /** @return array{0:array,1:array,2:array} */
    private function loadReturnForPdf(string $id): array
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.view');
        $companyId = CompanyMiddleware::companyId();

        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT r.*, i.invoice_number AS source_invoice_number, i.total AS invoice_total,
                    c.name AS client_name, c.phone AS client_phone
             FROM returns r
             JOIN invoices i ON i.id = r.source_invoice_id
             LEFT JOIN clients c ON c.id = i.client_id
             WHERE r.company_id = ? AND r.id = ? LIMIT 1"
        );
        $st->execute([$companyId, (int)$id]);
        $return = $st->fetch();
        if (!$return) { http_response_code(404); die('Not found'); }

        $lines = $db->prepare("SELECT * FROM return_items WHERE return_id = ? ORDER BY id ASC");
        $lines->execute([(int)$id]);
        $items = $lines->fetchAll();

        $companySt = $db->prepare("SELECT * FROM companies WHERE id=? LIMIT 1");
        $companySt->execute([$companyId]);
        $company = $companySt->fetch();

        // Historical debt reconstruction for the print document's "Долг до
        // возврата / Уменьшение долга / Возврат денег / Остаток долга" block.
        // Read-only: replays the same payments ledger ReturnService::create()
        // itself wrote, never recomputes or mutates invoice totals.
        $creditRow = $db->prepare(
            "SELECT id, amount FROM payments WHERE return_id=? AND source='return_credit' LIMIT 1"
        );
        $creditRow->execute([(int)$id]);
        $credit = $creditRow->fetch();
        $debtReduction = $credit ? (float)$credit['amount'] : 0.0;

        $paidBefore = 0.0;
        if ($credit) {
            $priorSt = $db->prepare(
                "SELECT COALESCE(SUM(amount),0) FROM payments
                 WHERE invoice_id=? AND source != 'cash_refund' AND id < ?"
            );
            $priorSt->execute([(int)$return['source_invoice_id'], (int)$credit['id']]);
            $paidBefore = (float)$priorSt->fetchColumn();
        } else {
            $priorSt = $db->prepare(
                "SELECT COALESCE(SUM(amount),0) FROM payments
                 WHERE invoice_id=? AND source != 'cash_refund'"
            );
            $priorSt->execute([(int)$return['source_invoice_id']]);
            $paidBefore = (float)$priorSt->fetchColumn();
        }

        $refundSt = $db->prepare(
            "SELECT COALESCE(SUM(ABS(amount)),0) FROM payments WHERE return_id=? AND source='cash_refund'"
        );
        $refundSt->execute([(int)$id]);
        $cashRefund = (float)$refundSt->fetchColumn();

        $debtBefore = (float)$return['invoice_total'] - $paidBefore;
        $debtAfter  = max(0.0, $debtBefore - $debtReduction);

        $return['debt_before']    = number_format($debtBefore, 2, '.', '');
        $return['debt_reduction'] = number_format($debtReduction, 2, '.', '');
        $return['cash_refund']    = number_format($cashRefund, 2, '.', '');
        $return['debt_after']     = number_format($debtAfter, 2, '.', '');

        return [$return, $items, $company];
    }

    public function apiStore(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('invoices.edit');
        SubscriptionMiddleware::requireWrite();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];

        (new RateLimiter())->enforce(
            "return_create:{$companyId}:{$userId}",
            (int)($_ENV['RATE_LIMIT_RETURN_CREATE'] ?? 60), 60,
            'Слишком много возвратов за минуту.'
        );

        $payload = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($payload)) { Response::json(['error' => 'invalid_json'], 400); return; }

        // JSON-posted CSRF is already validated upstream by apiCsrf gate on this route.
        Csrf::verifyRequest();

        try {
            $result = ReturnService::create($companyId, $userId, $payload);
        } catch (ReturnException $e) {
            $code = in_array($e->getTag(), [
                ReturnService::ERR_OVER_RETURN,
                ReturnService::ERR_CREDIT_EXCEEDS_DEBT,
                ReturnService::ERR_NO_ITEMS,
                ReturnService::ERR_NON_POSITIVE,
                ReturnService::ERR_UNKNOWN_SOURCE_ITEM,
                ReturnService::ERR_OVERFLOW_STRATEGY,
                ReturnService::ERR_REFUND_CONFIRMER,
                ReturnService::ERR_REFUND_REASON,
                ReturnService::ERR_KASSA_UNVERIFIED,
                ReturnService::ERR_KASSA_INSUFFICIENT,
            ], true) ? 422 : 400;
            if ($e->getTag() === ReturnService::ERR_INVOICE_NOT_FOUND) { $code = 404; }
            if ($e->getTag() === ReturnService::ERR_INVOICE_CANCELLED) { $code = 409; }
            if ($e->getTag() === ReturnService::ERR_INVOICE_DRAFT) { $code = 409; }
            if ($e->getTag() === ReturnService::ERR_IDEM_CONFLICT) { $code = 409; }
            Response::json(['error' => $e->getTag(), 'message' => $e->getMessage()], $code);
            return;
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Return create failed: ' . $e->getMessage());
            Response::json(['error' => 'server_error'], 500);
            return;
        }

        Response::json($result, $result['duplicate'] ? 200 : 201);
    }
}
