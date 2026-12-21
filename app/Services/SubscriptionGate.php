<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Response;
use App\Models\Subscription;

/**
 * PHASE 13 — one central read-only gate. Every state-changing tenant request is refused while the subscription is
 * expired or the company suspended, whatever the controller does itself. Reads stay available; no data is touched.
 */
class SubscriptionGate
{
    private const EXEMPT = ['#^/(admin|api/admin|auth|api/auth|bot|subscription|onboarding|join|support|site|welcome|register|recover|contacts)(/|$)#', '#^/logout$#', '#/send-telegram$#'];

    public static function blocks(string $method, string $path, int $companyId): ?string
    {
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) || $companyId <= 0) { return null; }
        foreach (self::EXEMPT as $re) { if (preg_match($re, $path)) { return null; } }
        $st = Database::getInstance()->prepare('SELECT status FROM companies WHERE id = ?');
        $st->execute([$companyId]);
        if ($st->fetchColumn() === 'suspended') { return 'COMPANY_SUSPENDED'; }
        $sub = Subscription::findForCompany($companyId);
        return Subscription::isWritable($sub) ? null : 'SUBSCRIPTION_EXPIRED';
    }

    public static function enforce(string $method, string $uri): void
    {
        $path = rtrim((string)parse_url($uri, PHP_URL_PATH), '/') ?: '/';
        $code = self::blocks(strtoupper($method), $path, (int)($_SESSION['user_id'] ?? 0) > 0 ? (int)($_SESSION['company_id'] ?? 0) : 0);
        if ($code === null) { return; }
        $message = $code === 'COMPANY_SUSPENDED' ? 'Компания приостановлена администратором.' : 'Подписка истекла. Доступ только для просмотра.';
        $json = str_starts_with($path, '/api/')
            || str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
        if ($json) { Response::json(['error' => $message, 'code' => $code], 403); }
        $_SESSION['flash_error'] = $message;
        Response::redirect($code === 'COMPANY_SUSPENDED' ? '/suspended' : '/subscription/expired');
    }
}
