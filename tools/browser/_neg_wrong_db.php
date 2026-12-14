<?php
// Negative-test router: APP_ENV=e2e + APP_TEST_MODE=1 + correct user, but
// MOCK_LOGIN_ALLOWED_DB deliberately set to a name that does NOT match the
// actual DB_DATABASE (nakladna_e2e_scratch).
$credsFile = __DIR__ . '/../../.e2e-db-credentials';
if (is_file($credsFile)) {
    foreach (file($credsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (strpos($line, '=') === false) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        if (!isset($_ENV[$k]) || $_ENV[$k] === '') { $_ENV[$k] = $v; putenv("$k=$v"); }
    }
}
$_ENV['DB_HOST']='127.0.0.1'; $_ENV['DB_PORT']='3308';
$_ENV['DB_DATABASE']='nakladna_e2e_scratch';
$_ENV['SESSION_NAME']='savfin_neg_sess';
$_ENV['APP_ENV']='e2e';
$_ENV['APP_TEST_MODE']='1';
$_ENV['MOCK_LOGIN_ENABLED']='true';
$_ENV['MOCK_LOGIN_ALLOWED_DB']='some_other_name';   // ← mismatch
$_ENV['MOCK_LOGIN_ALLOWED_USER']='savfin_e2e';
foreach (['DB_HOST','DB_PORT','DB_DATABASE','SESSION_NAME','APP_ENV','APP_TEST_MODE','MOCK_LOGIN_ENABLED','MOCK_LOGIN_ALLOWED_DB','MOCK_LOGIN_ALLOWED_USER'] as $k) {
    putenv("$k=".$_ENV[$k]);
}
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($uri === '/health') { header('Content-Type: application/json'); echo '{"ok":true}'; return true; }
require dirname(__DIR__, 2) . '/public/index.php';
