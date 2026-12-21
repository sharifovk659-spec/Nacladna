<?php

namespace App\Controllers\Admin;

use App\Core\Logger;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Services\ActivityLogger;
use App\Services\MfaService;
use App\Services\RateLimiter;

class AdminAuthController
{
    public function loginPage(): void
    {
        if (!empty($_SESSION['admin_logged_in'])) {
            Response::redirect('/admin/dashboard');
        }
        $error     = $_SESSION['admin_error'] ?? null;
        $pageTitle = 'Панель администратора';
        unset($_SESSION['admin_error']);
        ob_start();
        require ROOT_DIR . '/views/admin/login.php';
        $content = ob_get_clean();
        echo $content;
    }

    public function login(): void
    {
        Csrf::verifyRequest();

        $ip      = RateLimiter::clientIp();
        $limiter = new RateLimiter();
        $r = $limiter->consume("admin_login:{$ip}",
            (int)($_ENV['RATE_LIMIT_ADMIN_LOGIN'] ?? 5), 120);
        if (!$r['allowed']) {
            header('Retry-After: ' . $r['retry_after']);
            $_SESSION['admin_error'] = 'Слишком много попыток. Повторите через ' . $r['retry_after'] . ' с.';
            Response::redirect('/admin');
        }

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        $expectedUser = $_ENV['ADMIN_USERNAME'] ?? 'admin';
        $expectedHash = $_ENV['ADMIN_PASSWORD_HASH'] ?? '';

        // PHASE 13: named platform admins with roles; the .env account stays the built-in superadmin.
        $role = null;
        try {
            $st = \App\Core\Database::getInstance()->prepare('SELECT id, password_hash, role FROM platform_admins WHERE username = ? AND is_active = 1');
            $st->execute([$username]);
            $row = $st->fetch();
        } catch (\PDOException) { $row = false; }
        if ($row && password_verify($password, $row['password_hash'])) {
            $role = $row['role'];
            \App\Core\Database::getInstance()->prepare('UPDATE platform_admins SET last_login_at = NOW() WHERE id = ?')->execute([$row['id']]);
        } elseif (!$row && $username === $expectedUser && $expectedHash !== '' && password_verify($password, $expectedHash)) {
            $role = 'superadmin';
        }

        if ($role === null) {
            Logger::warn('Admin login failed', ['username' => $username, 'ip' => $ip]);
            ActivityLogger::log('admin_login_failed', null, null, null, null, ['username' => $username]);
            $_SESSION['admin_error'] = 'Неверные учётные данные.';
            Response::redirect('/admin');
        }

        $limiter->clear("admin_login:{$ip}");
        session_regenerate_id(true);
        Csrf::rotate();
        // PHASE 15: the password alone never opens the console when a second factor is configured or required.
        if (MfaService::required() || MfaService::find($username)) {
            unset($_SESSION['admin_logged_in'], $_SESSION['admin_username'], $_SESSION['admin_role']);
            $_SESSION['admin_pending'] = ['username' => $username, 'role' => $role, 'at' => time()];
            Response::redirect('/admin/mfa');
        }
        $this->signIn($username, $role);
    }

    private function signIn(string $username, string $role): void
    {
        session_regenerate_id(true);
        Csrf::rotate();
        unset($_SESSION['admin_pending'], $_SESSION['admin_mfa_secret']);
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_username']  = $username;
        $_SESSION['admin_role']      = $role;
        $_SESSION['admin_started_at'] = $_SESSION['admin_last_activity'] = time();
        Logger::info('Admin login success', ['username' => $username, 'ip' => RateLimiter::clientIp()]);
        ActivityLogger::log('admin_login');
        Response::redirect('/admin/dashboard');
    }

    private function pending(): array
    {
        $p = $_SESSION['admin_pending'] ?? null;
        if (!$p || time() - (int)$p['at'] > 300) {
            unset($_SESSION['admin_pending'], $_SESSION['admin_mfa_secret']);
            Response::redirect('/admin');
        }
        return $p;
    }

    public function mfaPage(): void
    {
        $pending = $this->pending();
        $secret = null;
        $qr = null;
        if (!MfaService::find($pending['username'])) {
            $secret = $_SESSION['admin_mfa_secret'] ??= MfaService::generateSecret();
            $qr = \Endroid\QrCode\Builder\Builder::create()->writer(new \Endroid\QrCode\Writer\PngWriter())
                ->data(MfaService::otpauthUri($pending['username'], $secret))->size(200)->margin(8)->build()->getDataUri();
        }
        $error = $_SESSION['admin_error'] ?? null;
        unset($_SESSION['admin_error']);
        header('Cache-Control: no-store');
        require ROOT_DIR . '/views/admin/mfa.php';
    }

    public function mfaVerify(): void
    {
        Csrf::verifyRequest();
        $pending = $this->pending();
        $username = (string)$pending['username'];
        $limiter = new RateLimiter();
        $r = $limiter->consume("admin_mfa:{$username}", 5, 300);
        if (!$r['allowed']) {
            $_SESSION['admin_error'] = 'Слишком много попыток. Повторите через ' . $r['retry_after'] . ' с.';
            Response::redirect('/admin/mfa');
        }
        $code = (string)($_POST['code'] ?? '');
        if (MfaService::find($username)) {
            $ok = MfaService::verify($username, $code);
        } else {
            $secret = (string)($_SESSION['admin_mfa_secret'] ?? '');
            $step = $secret !== '' ? MfaService::match($secret, $code) : null;
            $ok = $step !== null;
            if ($ok) { MfaService::enable($username, $secret, $step); }
        }
        if (!$ok) {
            Logger::warn('Admin MFA failed', ['username' => $username]);
            ActivityLogger::log('admin_login_failed', null, null, null, null, ['username' => $username, 'stage' => 'mfa']);
            $_SESSION['admin_error'] = 'Неверный или уже использованный код.';
            Response::redirect('/admin/mfa');
        }
        $limiter->clear("admin_mfa:{$username}");
        $this->signIn($username, (string)$pending['role']);
    }

    public function logout(): void
    {
        Csrf::verifyRequest();
        unset($_SESSION['admin_logged_in'], $_SESSION['admin_username'], $_SESSION['admin_role']);
        Response::redirect('/admin');
    }

    /** view: every role · billing: superadmin+billing · support: superadmin+support · manage: superadmin only */
    public const ABILITIES = [
        'view' => ['superadmin', 'billing', 'support'],
        'billing' => ['superadmin', 'billing'],
        'support' => ['superadmin', 'support'],
        'manage' => ['superadmin'],
    ];

    public static function can(string $ability): bool
    {
        return in_array($_SESSION['admin_role'] ?? '', self::ABILITIES[$ability] ?? [], true);
    }

    public static function requireAdmin(string $ability = 'view', bool $activity = true): void
    {
        if (empty($_SESSION['admin_logged_in'])) {
            Response::redirect('/admin');
        }
        $now = time();
        $last = (int)($_SESSION['admin_last_activity'] ?? 0);
        $started = (int)($_SESSION['admin_started_at'] ?? 0);
        if (!$last || $now - $last > (int)($_ENV['SESSION_IDLE_TIMEOUT'] ?? 1800) || $now - $started > (int)($_ENV['SESSION_ABSOLUTE_LIFETIME'] ?? 28800)) {
            unset($_SESSION['admin_logged_in'], $_SESSION['admin_username'], $_SESSION['admin_role']);
            Response::redirect('/admin');
        }
        if ($activity) { $_SESSION['admin_last_activity'] = $now; } // background refresh must not keep a session alive
        // Re-check a named admin on every request so deactivation / role change applies immediately.
        try {
            $st = \App\Core\Database::getInstance()->prepare('SELECT role, is_active FROM platform_admins WHERE username = ?');
            $st->execute([$_SESSION['admin_username'] ?? '']);
            if ($row = $st->fetch()) {
                if (!$row['is_active']) {
                    unset($_SESSION['admin_logged_in'], $_SESSION['admin_username'], $_SESSION['admin_role']);
                    Response::redirect('/admin');
                }
                $_SESSION['admin_role'] = $row['role'];
            }
        } catch (\PDOException) {}
        if (!self::can($ability)) {
            http_response_code(403);
            echo '<!DOCTYPE html><meta charset="utf-8"><title>403</title><p style="font-family:sans-serif;padding:40px">Недостаточно прав для этого действия. <a href="/admin/dashboard">Назад</a></p>';
            exit;
        }
    }
}
