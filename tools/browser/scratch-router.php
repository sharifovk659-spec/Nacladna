<?php
/**
 * Dev-server router for E2E testing. Fail-closed: refuses to start unless
 * every isolation invariant holds (correct DB name, dedicated user, matching
 * post-connect SELECT DATABASE()). The guard runs BEFORE any app code loads.
 *
 * Usage: php -S localhost:8001 tools/browser/scratch-router.php
 *        (project root as CWD). The main server on 8000 is unaffected.
 */

$_ENV['SESSION_NAME'] = 'savfin_e2e_sess';
$_ENV['APP_URL']      = getenv('SUPPORT_LIVE') === '1' ? 'http://localhost:8005' : 'http://localhost:8001';
$_ENV['TELEGRAM_BOT_TOKEN'] = $_ENV['TELEGRAM_BOT_TOKEN'] ?? '999999:E2E_SYNTHETIC_BOT_TOKEN';
putenv('TELEGRAM_BOT_TOKEN=' . $_ENV['TELEGRAM_BOT_TOKEN']);
$_ENV['APP_ENV']      = 'e2e';
$_ENV['MOCK_LOGIN_ALLOWED_DB']   = 'nakladna_e2e_scratch';
$_ENV['MOCK_LOGIN_ALLOWED_USER'] = 'savfin_e2e';
putenv('SESSION_NAME=savfin_e2e_sess');
putenv('APP_URL=http://localhost:8001');
putenv('APP_ENV=e2e');
putenv('MOCK_LOGIN_ALLOWED_DB=nakladna_e2e_scratch');
putenv('MOCK_LOGIN_ALLOWED_USER=savfin_e2e');

// The support bot stays silent under automated tests. SUPPORT_LIVE=1 uses the real bot from .env (manual use),
// SUPPORT_FAKE_API points at the local fake Bot API used by the support E2E.
if (getenv('SUPPORT_FAKE_API')) {
    $_ENV['SUPPORT_TELEGRAM_API_BASE'] = getenv('SUPPORT_FAKE_API');
    $_ENV['SUPPORT_BOT_TOKEN'] = '999999:E2E_SYNTHETIC_SUPPORT_TOKEN';
    $_ENV['SUPPORT_BOT_USERNAME'] = 'savfin_fake_support_bot';
    $_ENV['SUPPORT_WEBHOOK_SECRET'] = 'e2e-support-secret';
    $_ENV['RATE_LIMIT_WEBHOOK'] = '1000';
} elseif (getenv('SUPPORT_LIVE') !== '1') {
    $_ENV['SUPPORT_BOT_TOKEN'] = '';
    $_ENV['SUPPORT_BOT_USERNAME'] = '';
}

// Propagate selected OS env vars (variables_order on CLI often excludes E).
foreach (['SESSION_IDLE_TIMEOUT', 'SESSION_ABSOLUTE_LIFETIME', 'SESSION_SECURE', 'SESSION_SAME_SITE'] as $k) {
    $v = getenv($k);
    if ($v !== false && $v !== '') { $_ENV[$k] = $v; putenv("$k=$v"); }
}
// Trust X-Forwarded-Proto from our HTTPS proxy so Secure cookie flag flips.
if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
    $_ENV['SESSION_SECURE'] = 'true';
    $_SERVER['HTTPS'] = 'on';
}

// Fail-closed guard. Sets APP_TEST_MODE, enforces DB name, user, host, port,
// and probes SELECT DATABASE()/CURRENT_USER() before returning.
require __DIR__ . '/../../bin/_e2e_guard.php';

$root = dirname(__DIR__, 2);
$uri  = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

// Scratch-only test helpers (NOT part of the app). Fail-closed via guard.
if ($uri === '/__scratch/seed_membership') {
    require __DIR__ . '/_scratch_seed_membership.php';
    return true;
}

// Serve static files from public/ directly. The built-in server's own
// static-file fallback uses its DOCROOT (project root here), not public/,
// so `return false` would 404 anything under public/. Serve them ourselves
// with the right MIME type.
if ($uri && $uri !== '/' && is_file($root . '/public' . $uri)) {
    $path = $root . '/public' . $uri;
    $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $mime = [
        'css'   => 'text/css',
        'js'    => 'application/javascript',
        'json'  => 'application/json',
        'svg'   => 'image/svg+xml',
        'png'   => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'gif'   => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon',
        'woff'  => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf',
        'map'   => 'application/json',
        'html'  => 'text/html',
        'txt'   => 'text/plain',
    ][$ext] ?? 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path));
    readfile($path);
    return true;
}

// Hand off to the real front controller.
require $root . '/public/index.php';
