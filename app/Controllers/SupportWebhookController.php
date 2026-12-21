<?php

namespace App\Controllers;

use App\Core\Logger;
use App\Services\RateLimiter;
use App\Services\SupportBot;

/** Webhook of the support bot. Separate route and secret from the main bot; fail-closed. */
class SupportWebhookController
{
    public function handle(): void
    {
        $expected = (string)($_ENV['SUPPORT_WEBHOOK_SECRET'] ?? '');
        if ($expected === '' || !hash_equals($expected, (string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''))) {
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $r = (new RateLimiter())->consume('support-webhook:' . RateLimiter::clientIp(), (int)($_ENV['RATE_LIMIT_WEBHOOK'] ?? 120), 60);
        if (!$r['allowed']) {
            header('Retry-After: ' . $r['retry_after']);
            http_response_code(429);
            return;
        }
        $update = json_decode((string)file_get_contents('php://input', false, null, 0, 1024 * 1024), true);
        if (is_array($update)) {
            try {
                SupportBot::handle($update);
            } catch (\Throwable $e) {
                Logger::error('Support bot update failed: ' . $e->getMessage());
                http_response_code(500); // Telegram repeats it
                return;
            }
        }
        echo 'OK';
    }
}
