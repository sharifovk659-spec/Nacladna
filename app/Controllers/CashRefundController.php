<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SubscriptionMiddleware;
use App\Services\CashRefundException;
use App\Services\CashRefundService;
use App\Services\RateLimiter;

class CashRefundController
{
    public function apiIssue(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('payments.refund');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        (new RateLimiter())->enforce("cash_refund:{$companyId}:{$userId}", 20, 60, 'Слишком много возвратов.');

        $payload = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $clientId  = (int)($payload['client_id'] ?? 0);
        $invoiceId = (int)($payload['invoice_id'] ?? 0);
        $returnId  = isset($payload['return_id']) && $payload['return_id'] ? (int)$payload['return_id'] : null;
        $amount    = (string)($payload['amount'] ?? '0');
        // R-075 — no default of 'cash': an unspecified/omitted method must
        // fail the verifiable-rail check in the service, never silently pick one.
        $method    = (string)($payload['method'] ?? '');
        $reason    = (string)($payload['reason'] ?? '');
        $confirmer = (int)($payload['confirmed_by'] ?? 0);
        $idem      = isset($payload['idempotency_key']) ? substr((string)$payload['idempotency_key'], 0, 64) : null;

        if ($clientId <= 0 || $invoiceId <= 0) { Response::json(['error'=>'BAD_REQUEST'], 422); return; }
        try {
            $r = CashRefundService::issue($companyId, $clientId, $invoiceId, $returnId, $amount, $method, $reason, $userId, $confirmer, $idem);
            Response::json($r, $r['duplicate'] ? 200 : 201);
        } catch (CashRefundException $e) {
            $code = $e->getTag() === CashRefundService::ERR_IDEM_CONFLICT ? 409 : 422;
            Response::json(['error' => $e->getTag(), 'message' => $e->getMessage()], $code);
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Cash refund failed: ' . $e->getMessage());
            Response::json(['error' => 'server_error'], 500);
        }
    }
}
