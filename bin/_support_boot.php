<?php
/**
 * Shared start of the support-bot scripts. `--scratch` runs against the isolated test database
 * (same fail-closed guard as the test suite); without it the database from .env is used.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('ROOT_DIR', dirname(__DIR__));
if (in_array('--scratch', $argv, true)) {
    foreach (['APP_TEST_MODE' => '1', 'DB_DATABASE' => 'nakladna_e2e_scratch', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3308', 'APP_ENV' => 'e2e', 'APP_URL' => 'http://localhost:8005'] as $k => $v) {
        $_ENV[$k] = $v;
        putenv("$k=$v");
    }
    require ROOT_DIR . '/bin/_e2e_guard.php';
}
require ROOT_DIR . '/vendor/autoload.php';
foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $k) { if (getenv($k) !== false) { $_ENV[$k] = getenv($k); } }
Dotenv\Dotenv::createImmutable(ROOT_DIR)->safeLoad();
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Asia/Dushanbe');
if (App\Services\SupportTelegram::token() === '') { fwrite(STDERR, "SUPPORT_BOT_TOKEN is empty or malformed in .env\n"); exit(1); }
