<?php
/**
 * Migration rehearsal on THROW-AWAY databases (local only):
 *   1. from zero: every migration applies in order;
 *   2. upgrade: schema 001–047 (what production has) + sample rows → 048+ keeps every row and money total.
 *
 * Usage: DRILL_DB_USERNAME=... DRILL_DB_PASSWORD=... php bin/test_migration_upgrade.php   (needs CREATE/DROP)
 */
if (PHP_SAPI !== 'cli') { exit(1); }
$root = dirname(__DIR__);
$host = '127.0.0.1';
$port = getenv('DB_PORT') ?: '3308';
$user = getenv('DRILL_DB_USERNAME') ?: 'root';
$pass = getenv('DRILL_DB_PASSWORD') ?: '';
$server = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$failed = 0;
$check = static function (string $name, bool $ok) use (&$failed): void { if (!$ok) { $failed++; } echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; };

$migrate = static function (string $db) use ($root, $host, $port, $user, $pass): array {
    $env = array_merge(getenv(), ['DB_HOST' => $host, 'DB_PORT' => $port, 'DB_DATABASE' => $db, 'DB_USERNAME' => $user, 'DB_PASSWORD' => $pass]);
    $proc = proc_open([PHP_BINARY, $root . '/bin/migrate.php'], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $root, $env);
    $out = stream_get_contents($pipes[1]);
    return [proc_close($proc), $out];
};
$files = glob($root . '/database/migrations/*.sql');
sort($files);
$old = array_filter($files, static fn($f) => (int)substr(basename($f), 0, 3) <= 47);

foreach (['mig_drill_zero', 'mig_drill_upgrade'] as $db) {
    $server->exec("DROP DATABASE IF EXISTS `{$db}`");
    $server->exec("CREATE DATABASE `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
}
try {
    [$code, $out] = $migrate('mig_drill_zero');
    $check('from zero: all ' . count($files) . ' migrations apply', $code === 0);
    if ($code !== 0) { echo $out; }
    [$code, $out] = $migrate('mig_drill_zero');
    $check('second run is a no-op', $code === 0 && !str_contains($out, '  OK '));

    $pdo = new PDO("mysql:host={$host};port={$port};dbname=mig_drill_upgrade;charset=utf8mb4", $user, $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]);
    $pdo->exec('CREATE TABLE migrations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(255) NOT NULL UNIQUE, executed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
    $mark = $pdo->prepare('INSERT INTO migrations (migration) VALUES (?)');
    foreach ($old as $file) {
        $st = $pdo->query(file_get_contents($file));
        while ($st->nextRowset()) { /* drain */ }
        $st->closeCursor();
        $mark->execute([basename($file)]);
    }
    $pdo->exec("INSERT INTO companies (id, name, owner_name, status) VALUES (1, 'Upgrade Co', 'O', 'active')");
    $pdo->exec("INSERT INTO clients (id, company_id, name, opening_debt) VALUES (1, 1, 'Client', 25.00)");
    // A fully returned sale exactly as the old code stored it: payment_status ''.
    $pdo->exec("SET SESSION sql_mode = ''");
    $pdo->exec("INSERT INTO users (id, telegram_id, first_name) VALUES (1, 1, 'O')");
    $pdo->exec("INSERT INTO invoices (company_id, client_id, created_by, invoice_number, invoice_date, subtotal, total, paid_amount, debt_amount, status, payment_status)
                VALUES (1, 1, 1, 'N-1', CURDATE(), 100, 100, 100, 0, 'returned', ''), (1, 1, 1, 'N-2', CURDATE(), 70.50, 70.50, 0, 70.50, 'unpaid', 'unpaid')");
    $snapshot = static fn() => $pdo->query('SELECT CONCAT_WS("|", COUNT(*), SUM(total), SUM(paid_amount), SUM(debt_amount), (SELECT COUNT(*) FROM clients)) FROM invoices')->fetchColumn();
    $before = $snapshot();
    [$code, $out] = $migrate('mig_drill_upgrade');
    $check('upgrade 047 → latest applies', $code === 0);
    if ($code !== 0) { echo $out; }
    $check('row counts and money totals unchanged', $snapshot() === $before);
    $check("returned invoice label repaired", $pdo->query("SELECT payment_status FROM invoices WHERE invoice_number = 'N-1'")->fetchColumn() === 'returned');
} finally {
    foreach (['mig_drill_zero', 'mig_drill_upgrade'] as $db) { $server->exec("DROP DATABASE IF EXISTS `{$db}`"); }
}
exit($failed ? 1 : 0);
