<?php
/**
 * PHASE 06.5.2 — migration SAFETY tests. Windows + Linux compatible.
 * Each scenario runs on its own throw-away DB.
 */

declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';

$ROOT      = dirname(__DIR__);
$HOST      = '127.0.0.1';
$PORT      = 3308;
$ROOT_USER = 'root';
$ROOT_PASS = '';

function out(string $t, string $m): void { echo str_pad($t, 6) . $m . "\n"; }

$pass = 0; $fail = 0;
function check(string $n, bool $ok, string $d = ''): void {
    global $pass, $fail;
    if ($ok) { $pass++; out('PASS', $n . ($d ? ' :: ' . $d : '')); }
    else     { $fail++; out('FAIL', $n . ($d ? ' :: ' . $d : '')); }
}

function pdoRoot(?string $db, string $host, int $port, string $u, string $p): PDO {
    $dsn = "mysql:host=$host;port=$port" . ($db ? ";dbname=$db" : '') . ';charset=utf8mb4';
    return new PDO($dsn, $u, $p, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

/**
 * Cross-platform migrate.php invocation using proc_open so env vars can be
 * passed reliably on Windows too. Returns [exitCode, mergedOutput].
 */
function runMigrate(string $root, string $db, string $extraArg = ''): array
{
    global $HOST, $PORT, $ROOT_USER, $ROOT_PASS;
    $env = array_merge($_ENV, getenv(), [
        'DB_HOST'     => $HOST,
        'DB_PORT'     => (string)$PORT,
        'DB_DATABASE' => $db,
        'DB_USERNAME' => $ROOT_USER,
        'DB_PASSWORD' => $ROOT_PASS,
        'SystemRoot'  => getenv('SystemRoot') ?: 'C:\\Windows',
    ]);
    $cmd = [PHP_BINARY, $root . '/bin/migrate.php'];
    if ($extraArg) $cmd[] = $extraArg;
    $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $desc, $pipes, $root, $env);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[0]); fclose($pipes[1]); fclose($pipes[2]);
    $rc = proc_close($proc);
    return [$rc, $stdout . $stderr];
}

function freshDb(PDO $root, string $name): PDO
{
    global $HOST, $PORT, $ROOT_USER, $ROOT_PASS, $ROOT;
    $root->exec("DROP DATABASE IF EXISTS `$name`");
    $root->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo = pdoRoot($name, $HOST, $PORT, $ROOT_USER, $ROOT_PASS);
    $pdo->exec("CREATE TABLE IF NOT EXISTS `migrations` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `migration` VARCHAR(255) NOT NULL,
        `executed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uq_migration` (`migration`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    foreach (glob("$ROOT/database/migrations/0[01][0-9]_*.sql") as $f) {
        $n = (int)substr(basename($f), 0, 3);
        if ($n > 18) continue;
        $pdo->exec(file_get_contents($f));
        $st = $pdo->prepare("INSERT IGNORE INTO migrations (migration) VALUES (?)");
        $st->execute([basename($f)]);
    }
    return $pdo;
}

$root = pdoRoot(null, $HOST, $PORT, $ROOT_USER, $ROOT_PASS);

// --- 1. scratch_only/*.sql excluded from bin/migrate.php glob ---
$files = glob($ROOT . '/database/migrations/*.sql');
$scratchFiles = glob($ROOT . '/database/migrations/scratch_only/*.sql');
$leaked = array_filter($scratchFiles, fn($f) => in_array($f, $files, true));
check('bin/migrate.php glob excludes scratch_only/*.sql',
    count($scratchFiles) > 0 && count($leaked) === 0,
    'top-level=' . count($files) . ' scratch-only=' . count($scratchFiles));

// --- 2, 3, 8. Order safety on an isolated test DB ---
$DBA = 'nakladna_safety_a';
$root->exec("DROP DATABASE IF EXISTS `$DBA`");
$root->exec("CREATE DATABASE `$DBA` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

[$rc, $out1] = runMigrate($ROOT, $DBA);
check('bin/migrate.php runs cleanly on fresh DB', $rc === 0, 'exit=' . $rc);
check('027 is applied by the first run', str_contains($out1, '  OK    027_'));

$futureFile = $ROOT . '/database/migrations/019_test_catalog_dummy.sql';
file_put_contents($futureFile, "CREATE TABLE IF NOT EXISTS _safety_dummy_019 (id INT);\n");
try {
    [$rc2, $out2] = runMigrate($ROOT, $DBA);
    check('runner REFUSES out-of-order (019 after 027 applied)',
        $rc2 === 3 && str_contains($out2, 'out-of-order'),
        'exit=' . $rc2);

    [$rc3, $out3] = runMigrate($ROOT, $DBA, '--allow-out-of-order');
    check('runner APPLIES out-of-order with explicit flag',
        $rc3 === 0 && str_contains($out3, '  OK    019_test_catalog_dummy.sql'),
        'exit=' . $rc3);
} finally {
    @unlink($futureFile);
    $pdoA = pdoRoot($DBA, $HOST, $PORT, $ROOT_USER, $ROOT_PASS);
    try { $pdoA->exec("DROP TABLE _safety_dummy_019"); } catch (\Throwable $e) {}
}
$root->exec("DROP DATABASE `$DBA`");

// --- 4 + 5. 027 pre-check refuses when duplicates exist ---
$DBD = 'nakladna_safety_dup';
$pdoD = freshDb($root, $DBD);

$pdoD->exec("INSERT INTO users (telegram_id, first_name) VALUES (301, 'D')");
$uid = (int)$pdoD->lastInsertId();
$pdoD->exec("INSERT INTO companies (owner_name, name, status, created_at) VALUES ('D', 'DupCo', 'active', NOW())");
$cid = (int)$pdoD->lastInsertId();
$pdoD->exec("INSERT INTO clients (company_id, name, created_at) VALUES ($cid, 'C', NOW())");
$clid = (int)$pdoD->lastInsertId();
$pdoD->exec("INSERT INTO invoices (company_id, client_id, created_by, invoice_number, invoice_date, subtotal, total, paid_amount, debt_amount, payment_status, status, idempotency_key, created_at)
             VALUES ($cid, $clid, $uid, 'DUP-A', CURDATE(), 10, 10, 0, 10, 'debt', 'active', 'collide-key', NOW())");
$pdoD->exec("INSERT INTO invoices (company_id, client_id, created_by, invoice_number, invoice_date, subtotal, total, paid_amount, debt_amount, payment_status, status, idempotency_key, created_at)
             VALUES ($cid, $clid, $uid, 'DUP-B', CURDATE(), 20, 20, 0, 20, 'debt', 'active', 'collide-key', NOW())");

[$rcD, $outD] = runMigrate($ROOT, $DBD);
check('pre-check REFUSES 027 when duplicate idempotency_key rows exist',
    $rcD === 2 && str_contains($outD, 'MIGRATION PRE-CHECK FAILED'),
    'exit=' . $rcD);

$rows = (int)$pdoD->query("SELECT COUNT(*) FROM invoices WHERE idempotency_key='collide-key'")->fetchColumn();
check('historical duplicates preserved (no auto-delete)', $rows === 2, 'rows=' . $rows);
$applied = (int)$pdoD->query(
    "SELECT COUNT(*) FROM migrations WHERE migration='027_payments_invoices_idempotency.sql'"
)->fetchColumn();
check('027 NOT recorded in migrations when pre-check refuses', $applied === 0);

// Manual reconcile — differentiate one of the colliding keys.
$pdoD->exec("UPDATE invoices SET idempotency_key = CONCAT(idempotency_key, '-reconciled-', id)
               WHERE invoice_number = 'DUP-B'");
[$rcD2, $outD2] = runMigrate($ROOT, $DBD);
check('after manual reconcile, 027 applies cleanly', $rcD2 === 0,
    'exit=' . $rcD2);
$applied2 = (int)$pdoD->query(
    "SELECT COUNT(*) FROM migrations WHERE migration='027_payments_invoices_idempotency.sql'"
)->fetchColumn();
check('027 recorded in migrations after clean apply', $applied2 === 1);
$root->exec("DROP DATABASE `$DBD`");

// --- 6. Recovery after forced partial DDL ---
$DBR = 'nakladna_safety_recovery';
$pdoR = freshDb($root, $DBR);
[$rcR, $_outR] = runMigrate($ROOT, $DBR);
check('clean first run OK (recovery path)', $rcR === 0);
$pdoR->exec("DROP INDEX uq_payments_company_idem ON payments");
$pdoR->exec("DELETE FROM migrations WHERE migration='027_payments_invoices_idempotency.sql'");
[$rcRefused] = runMigrate($ROOT, $DBR);
check('recovery: a gap below later migrations is refused without the flag', $rcRefused === 3, 'exit=' . $rcRefused);
[$rcR2, $_outR2] = runMigrate($ROOT, $DBR, '--allow-out-of-order'); // the documented recovery command
$still = (bool)$pdoR->query(
    "SELECT 1 FROM information_schema.statistics
      WHERE table_schema=DATABASE() AND table_name='payments'
        AND index_name='uq_payments_company_idem' AND non_unique=0 LIMIT 1"
)->fetchColumn();
check('recovery: re-apply after forced partial DDL restores invariant',
    $rcR2 === 0 && $still,
    'exit=' . $rcR2);
$root->exec("DROP DATABASE `$DBR`");

// --- 7. FinancialSchemaGuard throws in production AND staging ---
$ref = new ReflectionClass(App\Services\FinancialSchemaGuard::class);
foreach (['production', 'staging'] as $env) {
    $okP = $ref->getProperty('ok'); $okP->setAccessible(true); $okP->setValue(null, false);
    $rsP = $ref->getProperty('reason'); $rsP->setAccessible(true); $rsP->setValue(null, 'synthetic');
    $prev = $_ENV['APP_ENV'] ?? null;
    $_ENV['APP_ENV'] = $env;
    $threw = false;
    try { App\Services\FinancialSchemaGuard::assertReady(); } catch (\RuntimeException $e) { $threw = true; }
    $_ENV['APP_ENV'] = $prev ?? 'e2e';
    App\Services\FinancialSchemaGuard::reset();
    check("FinancialSchemaGuard throws in APP_ENV=$env when invariants missing", $threw);
}

echo "\n----- MIGRATION SAFETY SUMMARY -----\n";
echo "PASS: $pass  FAIL: $fail\n";
exit($fail === 0 ? 0 : 1);
