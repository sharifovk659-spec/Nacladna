<?php
/**
 * Dev-server router for NEGATIVE mock-login tests only. Points DB to scratch
 * (so no real data is touched) but deliberately violates ONE of the layers
 * in AuthController::mockLogin's gate, controlled by env flags.
 *
 * - E2E_NO_TESTMODE=1 : DOES NOT set APP_TEST_MODE=1 (keeps everything else).
 * - E2E_FORCE_PROD=1  : sets APP_ENV=production (keeps APP_TEST_MODE unset too).
 *
 * The purpose is to prove that mock-login fails closed on any such instance.
 */

// Load dedicated scratch creds, but NEVER root.
$credsFile = __DIR__ . '/../../.e2e-db-credentials';
if (is_file($credsFile)) {
    foreach (file($credsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (strpos($line, '=') === false) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        if (!isset($_ENV[$k]) || $_ENV[$k] === '') {
            $_ENV[$k] = $v;
            putenv("$k=$v");
        }
    }
}
$_ENV['DB_HOST']     = '127.0.0.1';
$_ENV['DB_PORT']     = '3308';
$_ENV['DB_DATABASE'] = 'nakladna_e2e_scratch';
$_ENV['SESSION_NAME'] = 'savfin_neg_sess';
$_ENV['MOCK_LOGIN_ENABLED'] = 'true';

if (getenv('E2E_FORCE_PROD') === '1') {
    $_ENV['APP_ENV'] = 'production';
    putenv('APP_ENV=production');
    // Keep APP_TEST_MODE unset so prod + test_mode missing combine.
}
if (getenv('E2E_NO_TESTMODE') === '1') {
    // Leave APP_ENV=local but APP_TEST_MODE unset.
    $_ENV['APP_ENV'] = 'local';
    putenv('APP_ENV=local');
    unset($_ENV['APP_TEST_MODE']);
    putenv('APP_TEST_MODE');
}
putenv('DB_DATABASE=' . $_ENV['DB_DATABASE']);
putenv('SESSION_NAME=' . $_ENV['SESSION_NAME']);
putenv('MOCK_LOGIN_ENABLED=true');

$root = dirname(__DIR__, 2);
$uri  = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($uri === '/health') {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'mode' => 'negative-router']);
    return true;
}
if ($uri && $uri !== '/' && is_file($root . '/public' . $uri)) return false;
require $root . '/public/index.php';
