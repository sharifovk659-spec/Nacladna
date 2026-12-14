<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SubscriptionMiddleware;
use App\Models\Invoice;
use App\Services\RateLimiter;
use App\Services\ReturnException;
use App\Services\ReturnService;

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
