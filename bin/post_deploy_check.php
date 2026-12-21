<?php
/**
 * Production-safe, READ-ONLY release check (run by the deploy after migrations). It writes no data and prints no
 * secrets. Exit 0 = pass, 1 = fail. The smoke_*.php scripts are scratch-only and must never run on production.
 *
 * Usage: php bin/post_deploy_check.php [base_url]
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('ROOT_DIR', dirname(__DIR__));
require ROOT_DIR . '/vendor/autoload.php';
// Shell variables win over .env (CLI often has an empty $_ENV), so a run can be pointed at another database.
foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $k) { if (getenv($k) !== false) { $_ENV[$k] = getenv($k); } }
Dotenv\Dotenv::createImmutable(ROOT_DIR)->safeLoad();

$failed = 0;
$check = static function (string $name, bool $ok, string $note = '') use (&$failed): void {
    if (!$ok) { $failed++; }
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($note !== '' && !$ok ? " :: {$note}" : '') . "\n";
};

foreach (['pdo_mysql', 'mbstring', 'gd', 'curl', 'openssl', 'bcmath', 'fileinfo'] as $ext) { $check("extension {$ext}", extension_loaded($ext)); }
foreach (['DB_DATABASE', 'DB_USERNAME', 'TELEGRAM_BOT_TOKEN', 'TELEGRAM_WEBHOOK_SECRET', 'APP_URL'] as $key) { $check(".env {$key} is set", (string)($_ENV[$key] ?? '') !== ''); }
$check('APP_DEBUG is off', !filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN));
$check('mock login is off', ($_ENV['MOCK_LOGIN_ENABLED'] ?? 'false') !== 'true');
foreach (['storage/logs', 'storage/cache', 'storage/uploads'] as $dir) { $check("{$dir} is writable", is_writable(ROOT_DIR . '/' . $dir)); }

try {
    $db = App\Core\Database::getInstance();
    $applied = $db->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
    $pending = array_diff(array_map('basename', glob(ROOT_DIR . '/database/migrations/*.sql') ?: []), $applied);
    $check('no pending migrations', !$pending, implode(', ', $pending));
    foreach (['companies', 'invoices', 'subscriptions', 'platform_admin_mfa', 'subscription_notices'] as $table) {
        $db->query("SELECT 1 FROM `{$table}` LIMIT 1");
    }
    $check('core tables readable', true);
} catch (Throwable $e) {
    $check('database', false, 'connection or query failed');
}

$base = rtrim((string)($argv[1] ?? ''), '/');
if ($base !== '') {
    $status = static function (string $url): int {
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
        curl_exec($curl);
        $code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        return $code;
    };
    foreach (['/health', '/pricing', '/admin', '/mini-app'] as $path) { $code = $status($base . $path); $check("GET {$path} = 200", $code === 200, (string)$code); }
    foreach (['/.env', '/composer.json', '/storage/.mfa_key'] as $path) { $code = $status($base . $path); $check("{$path} is not served", $code !== 200, (string)$code); }
}

echo $failed ? "\n{$failed} check(s) FAILED\n" : "\nAll checks passed\n";
exit($failed ? 1 : 0);
