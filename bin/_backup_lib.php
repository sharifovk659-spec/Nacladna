<?php
/** Shared by backup.php and restore_drill.php. */
require dirname(__DIR__) . '/vendor/autoload.php';

foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'BACKUP_DIR', 'BACKUP_KEEP', 'MYSQLDUMP_BIN', 'MYSQL_BIN', 'DRILL_DB', 'DRILL_DB_USERNAME', 'DRILL_DB_PASSWORD'] as $k) {
    $v = getenv($k);
    if ($v !== false) { $_ENV[$k] = $v; }
}
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Asia/Dushanbe');

function bk_fail(string $msg): never { fwrite(STDERR, "FAIL: {$msg}\n"); exit(1); }

function bk_pdo(string $user, string $pass, ?string $db = null): PDO
{
    $dsn = 'mysql:host=' . ($_ENV['DB_HOST'] ?? '127.0.0.1') . ';port=' . ($_ENV['DB_PORT'] ?? '3306') . ';charset=utf8mb4' . ($db ? ";dbname={$db}" : '');
    return new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

/** Row count of every table plus the money totals that must survive a restore. */
function bk_snapshot(PDO $pdo): array
{
    $rows = [];
    foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as [$t]) {
        $rows[$t] = (int)$pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
    }
    $money = [];
    foreach (['invoices' => 'total', 'payments' => 'amount', 'cash_movements' => 'amount_in', 'subscription_payments' => 'amount'] as $t => $col) {
        if (!isset($rows[$t])) { continue; }
        try { $money["{$t}.{$col}"] = (string)$pdo->query("SELECT COALESCE(SUM(`{$col}`),0) FROM `{$t}`")->fetchColumn(); } catch (PDOException) {}
    }
    return ['rows' => $rows, 'money' => $money];
}

/** Credentials go through a private option file, never through the process list. */
function bk_option_file(string $user, string $pass): string
{
    $f = tempnam(sys_get_temp_dir(), 'bk');
    chmod($f, 0600);
    file_put_contents($f, "[client]\nuser=\"{$user}\"\npassword=\"" . addcslashes($pass, "\"\\") . "\"\nhost=" . ($_ENV['DB_HOST'] ?? '127.0.0.1') . "\nport=" . ($_ENV['DB_PORT'] ?? '3306') . "\n");
    register_shutdown_function(static fn() => @unlink($f));
    return $f;
}

function bk_binary(string $env, string $name): string
{
    if (!empty($_ENV[$env])) { return $_ENV[$env]; }
    return PHP_OS_FAMILY === 'Windows' && is_file("C:/xampp/mysql/bin/{$name}.exe") ? "C:/xampp/mysql/bin/{$name}.exe" : $name;
}
