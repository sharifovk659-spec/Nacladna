<?php

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Response;
use App\Helpers\Csrf;
use App\Models\User;
use App\Models\Company;
use App\Services\ActivityLogger;
use App\Services\RateLimiter;
use App\Middleware\SubscriptionMiddleware;
use App\Services\TelegramAuth;

class AuthController
{
    public function miniApp(): void
    {
        $pageTitle = 'Nakladna Cloud';
        $hideNav = true;
        $hideHeader = true;
        $hideBottomNav = true;
        $bodyClass = 'mini-app-shell';
        $botUsername = ltrim(trim($_ENV['TELEGRAM_BOT_USERNAME'] ?? ''), '@');
        ob_start();
        require ROOT_DIR . '/views/auth/mini-app.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function loginPage(): void
    {
        // Browser fallback redirects to Mini App entry
        Response::redirect('/mini-app');
    }

    public function telegramLogin(): void
    {
        $ip = RateLimiter::clientIp();
        $limiter = new RateLimiter();
        $limiter->enforce("tg_login:{$ip}",
            (int)($_ENV['RATE_LIMIT_TG_LOGIN'] ?? 10), 60,
            'Слишком много попыток. Подождите минуту.');

        $initData = $_POST['initData'] ?? '';
        if ($initData === '' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
            $json = json_decode(file_get_contents('php://input') ?: '{}', true);
            $initData = (string)($json['initData'] ?? '');
        }

        $botToken = $_ENV['TELEGRAM_BOT_TOKEN'] ?? '';
        if ($botToken === '') {
            Logger::error('Telegram bot token missing');
            Response::json(['error' => 'Сервис авторизации недоступен'], 503);
        }

        try {
            $auth = new TelegramAuth($botToken);
            $tgUser = $auth->verify($initData);
        } catch (\Throwable $e) {
            Logger::warn('Telegram auth failed', ['error' => $e->getMessage(), 'ip' => $ip]);
            ActivityLogger::log('auth_failed', null, null, null, null, ['reason' => $e->getMessage()]);
            Response::json(['error' => 'Ошибка авторизации Telegram', 'code' => 'auth_failed'], 401);
        }

        $user = User::createOrUpdate($tgUser);

        $inviteToken = trim((string)($_POST['invite_token'] ?? $_SESSION['employee_invite_token'] ?? ''));
        if ($inviteToken !== '') {
            try {
                $linked = \App\Models\EmployeeInvite::consume($inviteToken, (int)$user['id']);
                unset($_SESSION['employee_invite_token']);
                $company = User::getCompany((int)$user['id']);
                $limiter->clear("tg_login:{$ip}");
                $this->startSession($user, $company);
                ActivityLogger::log('employee_invite_accepted', (int)$linked['company_id'], (int)$user['id']);
                Response::json([
                    'success' => true,
                    'onboarding_required' => false,
                    'redirect' => '/dashboard',
                    'csrf_token' => Csrf::token(),
                    'user' => [
                        'id' => (int)$user['id'],
                        'first_name' => $user['first_name'],
                        'last_name' => $user['last_name'],
                    ],
                ]);
            } catch (\Throwable $e) {
                Logger::warn('Invite consume failed', ['error' => $e->getMessage()]);
                Response::json(['error' => $e->getMessage(), 'code' => 'invite_failed'], 400);
            }
        }

        $company = User::getCompany((int)$user['id']);

        $limiter->clear("tg_login:{$ip}");
        $this->startSession($user, $company);

        Logger::info('Telegram login', ['user_id' => $user['id']]);
        ActivityLogger::log('auth_login', $company['id'] ?? null, (int)$user['id']);

        Response::json([
            'success' => true,
            'onboarding_required' => $company === null,
            'redirect' => $company ? '/dashboard' : '/onboarding',
            'csrf_token' => Csrf::token(),
            'user' => [
                'id' => (int)$user['id'],
                'first_name' => $user['first_name'],
                'last_name' => $user['last_name'],
            ],
        ]);
    }

    public function status(): void
    {
        \App\Middleware\AuthMiddleware::enforceExpiry();
        if (!empty($_SESSION['user_id'])) {
            $_SESSION['last_activity'] = time();
        }
        if (empty($_SESSION['user_id'])) {
            Response::json([
                'authenticated' => false,
                'onboarding_required' => false,
            ]);
        }

        $userId = (int)$_SESSION['user_id'];
        $requested = (int)($_SESSION['company_id'] ?? 0);
        $company = null;
        if ($requested > 0) {
            $db = Database::getInstance();
            $st = $db->prepare(
                "SELECT c.id, c.name, cu.role
                   FROM company_users cu
                   JOIN companies c ON c.id = cu.company_id
                  WHERE cu.user_id = ? AND cu.company_id = ?
                    AND cu.status = 'active' AND c.status = 'active'
                  LIMIT 1"
            );
            $st->execute([$userId, $requested]);
            $company = $st->fetch() ?: null;
        }
        if (!$company) {
            $company = User::getCompany($userId);
        }
        if ($company) {
            $_SESSION['company_id'] = (int)$company['id'];
            $_SESSION['company_name'] = $company['name'];
            $_SESSION['company_role'] = $company['role'];
            \App\Models\Permission::syncSession($userId, (int)$company['id']);
            $sub = $this->getSubscription((int)$company['id']);
            SubscriptionMiddleware::syncSessionStatus($sub);
        }

        Response::json([
            'authenticated' => true,
            'onboarding_required' => $company === null,
            'redirect' => $company ? '/dashboard' : '/onboarding',
            'csrf_token' => Csrf::token(),
            'user' => $_SESSION['user'] ?? null,
            'company' => $company ? [
                'id' => (int)$company['id'],
                'name' => $company['name'],
                'role' => $company['role'],
            ] : null,
        ]);
    }

    public function mockLogin(): void
    {
        // Rate-limit even the test hook so a runaway script cannot churn
        // through all synthetic tg_ids on the scratch box.
        $limiter = new RateLimiter();
        $limiter->enforce('mock_login:' . RateLimiter::clientIp(),
            (int)($_ENV['RATE_LIMIT_MOCK_LOGIN'] ?? 30), 60,
            'Слишком много попыток mock-login.');

        // Fail-closed multi-layered gate. Mock login is a test-only hack and
        // must never be reachable on a running production or shared instance.
        // Every layer is EXACT (no substring match); a failure logs the layer
        // that refused the request.
        $env        = $_ENV['APP_ENV']        ?? 'production';
        $enabled    = ($_ENV['MOCK_LOGIN_ENABLED'] ?? 'false') === 'true';
        $testMode   = ($_ENV['APP_TEST_MODE']  ?? '')          === '1';
        $dbName     = (string)($_ENV['DB_DATABASE'] ?? '');
        $dbUser     = (string)($_ENV['DB_USERNAME'] ?? '');
        $remoteAddr = $_SERVER['REMOTE_ADDR']  ?? '';

        $allowedDb   = (string)($_ENV['MOCK_LOGIN_ALLOWED_DB']   ?? 'nakladna_e2e_scratch');
        $allowedUser = (string)($_ENV['MOCK_LOGIN_ALLOWED_USER'] ?? 'savfin_e2e');
        $allowedEnvs = ['local', 'e2e', 'test'];

        $isAllowedEnv    = in_array($env, $allowedEnvs, true);
        $isLocalRequest  = in_array($remoteAddr, ['127.0.0.1', '::1'], true);
        $isExactDb       = ($dbName === $allowedDb);
        $isExactUser     = ($dbUser === $allowedUser);

        // Runtime assertion against the live PDO: SELECT DATABASE() and
        // CURRENT_USER() must match. Env can lie; the server cannot.
        $runtimeDbOk   = false;
        $runtimeUserOk = false;
        try {
            $pdo = Database::getInstance();
            $runtimeDbOk   = ((string)$pdo->query('SELECT DATABASE()')->fetchColumn()   === $allowedDb);
            $runtimeUserOk = str_starts_with((string)$pdo->query('SELECT CURRENT_USER()')->fetchColumn(), $allowedUser . '@');
        } catch (\Throwable $e) {
            // leave both false → refuse
        }

        if (!$isAllowedEnv || !$enabled || !$testMode || !$isExactDb || !$isExactUser
            || !$isLocalRequest || !$runtimeDbOk || !$runtimeUserOk) {
            Logger::warn('mock-login refused', [
                'env'            => $env,
                'env_ok'         => $isAllowedEnv,
                'enabled'        => $enabled,
                'test_mode'      => $testMode,
                'db'             => $dbName,
                'db_exact'       => $isExactDb,
                'db_runtime_ok'  => $runtimeDbOk,
                'user'           => $dbUser,
                'user_exact'     => $isExactUser,
                'user_runtime_ok'=> $runtimeUserOk,
                'remote'         => $remoteAddr,
            ]);
            Response::json(['error' => 'Mock login disabled'], 403);
        }

        // Optional override for isolation tests: pick an alternate telegram
        // id via ?tg= or tg_id POST param. Already behind the full gate above.
        $override = (int)($_POST['tg_id'] ?? $_GET['tg'] ?? 0);
        $telegramId = ($override >= 100000001 && $override <= 999999999)
            ? $override
            : (int)($_ENV['MOCK_TELEGRAM_ID'] ?? 100000001);
        $tgUser = [
            'id' => $telegramId,
            'first_name' => 'Демо-' . $telegramId,
            'last_name' => 'Пользователь',
            'username' => 'demo_user_' . $telegramId,
        ];

        $user = User::createOrUpdate($tgUser);
        $company = User::getCompany((int)$user['id']);
        $this->startSession($user, $company);
        Logger::info('Mock login', ['user_id' => $user['id']]);

        Response::json([
            'success' => true,
            'onboarding_required' => $company === null,
            'redirect' => $company ? '/dashboard' : '/onboarding',
            'csrf_token' => Csrf::token(),
        ]);
    }

    /**
     * Switch the authenticated user to one of their OWN active companies.
     * Refuses any company_id the user does not have an active membership in.
     */
    public function switchCompany(): void
    {
        if (empty($_SESSION['user_id'])) {
            Response::json(['error' => 'Unauthorized'], 401);
        }
        (new RateLimiter())->enforce(
            'switch_company:' . (int)$_SESSION['user_id'],
            (int)($_ENV['RATE_LIMIT_SWITCH'] ?? 20), 60,
            'Слишком много переключений компаний.'
        );
        $token = $_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!Csrf::verify((string)$token)) {
            Response::json(['error' => 'CSRF validation failed'], 419);
        }
        $target = (int)($_POST['company_id'] ?? 0);
        
        if ($target <= 0) {
            Response::json(['error' => 'company_id required'], 400);
        }
        $userId = (int)$_SESSION['user_id'];
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT c.id, c.name, cu.role
               FROM company_users cu
               JOIN companies c ON c.id = cu.company_id
              WHERE cu.user_id = ?
                AND cu.company_id = ?
                AND cu.status = 'active'
                AND c.status = 'active'
              LIMIT 1"
        );
        $st->execute([$userId, $target]);
        $row = $st->fetch();
        if (!$row) {
            Logger::warn('switch-company refused', ['user_id' => $userId, 'target' => $target]);
            Response::json(['error' => 'Forbidden'], 403);
        }
        $_SESSION['company_id']   = (int)$row['id'];
        $_SESSION['company_name'] = $row['name'];
        $_SESSION['company_role'] = $row['role'];
        \App\Models\Permission::syncSession($userId, (int)$row['id']);
        Response::json(['success' => true, 'company_id' => (int)$row['id'], 'role' => $row['role']]);
    }

    public function logout(): void
    {
        Csrf::verifyRequest(); // the CRM cookie is SameSite=None, so logout must not be forgeable cross-site
        $userId = $_SESSION['user_id'] ?? null;
        $companyId = $_SESSION['company_id'] ?? null;

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool)$params['secure'], (bool)$params['httponly']);
        }
        session_destroy();

        if ($userId) {
            ActivityLogger::log('auth_logout', $companyId ? (int)$companyId : null, (int)$userId);
        }

        if (str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/api/') || ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json') {
            Response::json(['success' => true]);
        }

        Response::redirect('/mini-app');
    }

    private function startSession(array $user, ?array $company): void
    {
        // Rotate session id to defeat session-fixation and rotate the CSRF
        // token so a leaked pre-login value cannot cross the auth boundary.
        session_regenerate_id(true);
        Csrf::rotate();
        $now = time();
        $_SESSION['session_started_at'] = $now;
        $_SESSION['last_activity']      = $now;
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user'] = [
            'id' => (int)$user['id'],
            'first_name' => $user['first_name'],
            'last_name' => $user['last_name'],
            'username' => $user['telegram_username'],
            'photo_url' => $user['photo_url'],
        ];

        unset($_SESSION['company_id'], $_SESSION['company_name'], $_SESSION['company_role'], $_SESSION['sub_status'], $_SESSION['permissions'], $_SESSION['company_user_id']);

        if ($company) {
            $_SESSION['company_id'] = (int)$company['id'];
            $_SESSION['company_name'] = $company['name'];
            $_SESSION['company_role'] = $company['role'];
            \App\Models\Permission::syncSession((int)$user['id'], (int)$company['id']);
            $full = Company::findForCompany((int)$company['id'], (int)$company['id']);
            if ($full) {
                Company::syncSessionLocale($full);
            }
            $sub = $this->getSubscription((int)$company['id']);
            SubscriptionMiddleware::syncSessionStatus($sub);
        }

        Csrf::token();
    }

    private function getSubscription(int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT id, plan, status, trial_end, ends_at FROM subscriptions WHERE company_id = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$companyId]);
        return $st->fetch() ?: null;
    }
}
