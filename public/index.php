<?php

declare(strict_types=1);

define('START_TIME', microtime(true));

// Allow Hostinger document root (PUBLIC_DIR) to bootstrap app from APP_DIR
$appRootOverride = getenv('APP_ROOT') ?: null;
if (!$appRootOverride && is_file(__DIR__ . '/.app_root')) {
    $appRootOverride = trim((string)file_get_contents(__DIR__ . '/.app_root'));
}
define('ROOT_DIR', ($appRootOverride !== null && $appRootOverride !== '')
    ? rtrim($appRootOverride, "/\\")
    : dirname(__DIR__));

// Autoloader
require ROOT_DIR . '/vendor/autoload.php';

// Load .env
$dotenv = Dotenv\Dotenv::createImmutable(ROOT_DIR);
$dotenv->safeLoad();

// Timezone
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Asia/Dushanbe');

// Error handling
$isDebug = filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN);
if ($isDebug) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(0);
}

set_exception_handler(function (\Throwable $e) use ($isDebug) {
    \App\Core\Logger::error($e->getMessage(), [
        'file' => $e->getFile(),
        'line' => $e->getLine(),
    ]);
    http_response_code(500);
    if ($isDebug) {
        echo '<pre>' . htmlspecialchars($e->getMessage()) . "\n" . htmlspecialchars($e->getTraceAsString()) . '</pre>';
    } else {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Internal server error']);
    }
    exit;
});

// Security headers
header('X-Content-Type-Options: nosniff');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
header_remove('X-Powered-By');
// HSTS only when the request really arrived over HTTPS (directly or via the host's TLS terminator).
if ((($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
    header('Strict-Transport-Security: max-age=31536000');
}
// Views still use inline scripts/styles, so 'unsafe-inline' stays; the policy still blocks foreign scripts,
// plugins, <base> hijacking and form posts to other sites.
$__csp = "default-src 'self'; script-src 'self' 'unsafe-inline' https://telegram.org https://www.googletagmanager.com; "
    . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' data: https://fonts.gstatic.com; "
    . "img-src 'self' data: blob: https:; connect-src 'self' https://*.google-analytics.com https://*.googletagmanager.com; "
    . "object-src 'none'; base-uri 'self'; form-action 'self'";

// Decide iframe policy per route: Mini App must be embeddable by Telegram Web,
// everything else (admin panel, admin API) keeps strict SAMEORIGIN clickjacking defense.
$__uri = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
// PHASE 12: the Mini App navigates from /mini-app to /dashboard, /invoices, ... inside the Telegram iframe, so every
// CRM page must be embeddable by Telegram origins ONLY (CSP frame-ancestors). Only the super-admin panel stays SAMEORIGIN.
$__isMiniAppContext = !(
    $__uri === '/admin' ||
    str_starts_with($__uri, '/admin/') ||
    str_starts_with($__uri, '/api/admin')
);

if ($__isMiniAppContext) {
    // Allow embedding ONLY by Telegram Web origins.
    header("Content-Security-Policy: $__csp; frame-ancestors https://web.telegram.org https://*.telegram.org 'self'");
    header_remove('X-Frame-Options');
} else {
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: $__csp; frame-ancestors 'self'");
}

// Maintenance mode: a flag file blocks all requests except /health, so deploy
// scripts can still confirm the box is up while writes are paused for a migration.
$__maintenanceFlag = ROOT_DIR . '/storage/maintenance.flag';
if ($__uri !== '/health' && $__isMiniAppContext && is_file($__maintenanceFlag)) {
    http_response_code(503);
    header('Retry-After: 120');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Техникӣ хизматрасонӣ</title></head>'
        . '<body style="font-family:sans-serif;text-align:center;padding:60px 20px;">'
        . '<h1>Техникӣ хизматрасонӣ</h1><p>Система тавассути нигоҳдорӣ аст. Лутфан баъдтар аз нав кӯшиш кунед.</p>'
        . '</body></html>';
    exit;
}

// Session
// PHASE 13 hotfix: the super-admin panel has its OWN session cookie, so relaxing the CRM cookie for the Telegram
// Web iframe never relaxes the admin one.
$__isAdminContext = !$__isMiniAppContext;
session_name(($_ENV['SESSION_NAME'] ?? 'nakladna_session') . ($__isAdminContext ? '_admin' : ''));
$isProduction = ($_ENV['APP_ENV'] ?? 'production') === 'production';
$secureCookie = array_key_exists('SESSION_SECURE', $_ENV)
    ? filter_var($_ENV['SESSION_SECURE'], FILTER_VALIDATE_BOOLEAN)
    : $isProduction;
$httpOnly = array_key_exists('SESSION_HTTP_ONLY', $_ENV)
    ? filter_var($_ENV['SESSION_HTTP_ONLY'], FILTER_VALIDATE_BOOLEAN)
    : true;
// Telegram Web runs the Mini App in a cross-site iframe: the CRM cookie must be SameSite=None; Secure there.
// SESSION_SAME_SITE (production .env has Lax) now applies to the admin cookie only, which is never 'None'.
// Every state-changing CRM route verifies a CSRF token, which is what protects a SameSite=None cookie.
if ($__isAdminContext) {
    $sameSite = strcasecmp((string)($_ENV['SESSION_SAME_SITE'] ?? 'Lax'), 'Strict') === 0 ? 'Strict' : 'Lax';
} else {
    $sameSite = $secureCookie ? ($_ENV['SESSION_SAME_SITE_APP'] ?? 'None') : 'Lax';
}
session_set_cookie_params([
    'lifetime' => (int)($_ENV['SESSION_LIFETIME'] ?? 86400),
    'path'     => '/',
    'secure'   => $secureCookie,
    'httponly' => $httpOnly,
    'samesite' => $sameSite,
]);
// session.use_strict_mode stays off on purpose: a late request still carrying the pre-login id would get a new
// cookie and log the user out (seen in Edge). Fixation is prevented by session_regenerate_id(true) at login.
session_start();

// Router
$router = new \App\Core\Router();
require ROOT_DIR . '/routes/web.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri    = $_SERVER['REQUEST_URI']    ?? '/';

\App\Services\SubscriptionGate::enforce($method, $uri);

$router->dispatch($method, $uri);
