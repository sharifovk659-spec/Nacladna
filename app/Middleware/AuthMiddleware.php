<?php

namespace App\Middleware;

use App\Core\Response;

class AuthMiddleware
{
    public static function check(): void
    {
        if (empty($_SESSION['user_id'])) {
            self::reject('unauthenticated');
        }
        self::enforceExpiry();
        $_SESSION['last_activity'] = time();
    }

    /**
     * Idle + absolute-lifetime check. Destroys the session and emits a 401/
     * redirect when either limit is exceeded. Safe to call on any request
     * that has a logged-in session, including non-middleware endpoints.
     */
    public static function enforceExpiry(): void
    {
        if (empty($_SESSION['user_id'])) return;

        $now  = time();
        $idle = (int)($_ENV['SESSION_IDLE_TIMEOUT'] ?? 1800);
        $abs  = (int)($_ENV['SESSION_ABSOLUTE_LIFETIME'] ?? 28800);

        $last    = (int)($_SESSION['last_activity']     ?? 0);
        $started = (int)($_SESSION['session_started_at'] ?? 0);

        if ($idle > 0 && $last > 0 && ($now - $last) > $idle) {
            self::destroy();
            self::reject('idle_timeout');
        }
        if ($abs > 0 && $started > 0 && ($now - $started) > $abs) {
            self::destroy();
            self::reject('absolute_timeout');
        }
    }

    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    private static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool)$p['secure'], (bool)$p['httponly']);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    private static function reject(string $reason): void
    {
        if (self::isApi()) {
            Response::json(['error' => 'Unauthorized', 'reason' => $reason], 401);
        }
        Response::redirect('/mini-app?expired=' . urlencode($reason));
    }

    private static function isApi(): bool
    {
        return str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/api/');
    }
}
