<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SubscriptionMiddleware;
use App\Services\AdvanceException;
use App\Services\AdvanceService;
use App\Services\RateLimiter;

/**
 * Phase 07.4 — advances JSON endpoints.
 */
class AdvanceController
{
    public function apiDeposit(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('advances.manage');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        (new RateLimiter())->enforce("adv_deposit:{$companyId}:{$userId}", 60, 60, 'Слишком много операций.');

        $payload = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $clientId = (int)($payload['client_id'] ?? 0);
        $amount   = (string)($payload['amount'] ?? '0');
        $method   = (string)($payload['payment_method'] ?? 'cash');
        $note     = isset($payload['note']) ? (string)$payload['note'] : null;
        $idem     = isset($payload['idempotency_key']) ? substr((string)$payload['idempotency_key'], 0, 64) : null;

        if ($clientId <= 0) { Response::json(['error'=>'CLIENT_REQUIRED'], 422); return; }
        try {
            $r = AdvanceService::deposit($companyId, $clientId, $amount, $method, $userId, $note, $idem);
            Response::json($r, $r['duplicate'] ? 200 : 201);
        } catch (AdvanceException $e) {
            Response::json(['error' => $e->getTag(), 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Advance deposit failed: ' . $e->getMessage());
            Response::json(['error' => 'server_error'], 500);
        }
    }

    public function apiAllocate(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('advances.manage');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $userId    = (int)$_SESSION['user_id'];
        (new RateLimiter())->enforce("adv_allocate:{$companyId}:{$userId}", 120, 60, 'Слишком много операций.');

        $advanceId = (int)$id;
        $payload = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $invoiceId = (int)($payload['invoice_id'] ?? 0);
        $amount    = (string)($payload['amount'] ?? '0');
        $idem      = isset($payload['idempotency_key']) ? substr((string)$payload['idempotency_key'], 0, 64) : null;

        if ($advanceId <= 0 || $invoiceId <= 0) { Response::json(['error'=>'BAD_REQUEST'], 422); return; }
        try {
            $r = AdvanceService::allocate($companyId, $advanceId, $invoiceId, $amount, $userId, $idem);
            Response::json($r, $r['duplicate'] ? 200 : 201);
        } catch (AdvanceException $e) {
            $code = $e->getTag() === AdvanceService::ERR_ADVANCE_NOT_FOUND
                 || $e->getTag() === AdvanceService::ERR_INVOICE_NOT_FOUND ? 404 : 422;
            if ($e->getTag() === AdvanceService::ERR_IDEM_CONFLICT) { $code = 409; }
            Response::json(['error' => $e->getTag(), 'message' => $e->getMessage()], $code);
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Advance allocate failed: ' . $e->getMessage());
            Response::json(['error' => 'server_error'], 500);
        }
    }

    public function apiForClient(string $clientId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('advances.manage');
        $companyId = CompanyMiddleware::companyId();
        $cid = (int)$clientId;
        Response::json([
            'balance'  => AdvanceService::balanceForClient($companyId, $cid),
            'advances' => AdvanceService::listForClient($companyId, $cid),
        ]);
    }
}
