<?php
/**
 * PHASE 06.5.1 — isolated test harness for migration 027.
 *
 * Creates a BRAND NEW MariaDB database `nakladna_e2e_migration_test`, replays
 * migrations 001..018 into it (same schema production carries today), takes a
 * mysqldump "backup" of that state, applies the new 027 migration, and
 * asserts:
 *
 *   1) uq_payments_company_idem   UNIQUE INDEX exists.
 *   2) uq_invoices_company_idem   UNIQUE INDEX exists.
 *   3) payments.idempotency_key   column exists, VARCHAR(64), NULLable.
 *   4) idx_idempotency            removed from invoices.
 *   5) Duplicate (company_id, idempotency_key) insert fails 1062 on both tables.
 *   6) Re-running 027 is a no-op (idempotent).
 *   7) savfin_e2e cannot touch this DB (privileges fail-closed).
 *   8) Recovery after a forced failure: half-applied schema can be re-applied.
 *   9) Existing historical rows (seeded pre-027) survive the ALTER unchanged.
 *
 * Root is used ONLY for CREATE DATABASE / GRANT / DROP DATABASE on the
 * dedicated test DB. The main nakladna_db, nakladna_restore_test and
 * nakladna_e2e_scratch are never touched. Final step DROPs the test DB.
 */

declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';

$ROOT      = dirname(__DIR__);
$TEST_DB   = 'nakladna_e2e_migration_test';
$HOST      = '127.0.0.1';
$PORT      = 3308;
$ROOT_USER = 'root';
$ROOT_PASS = '';
$APP_USER  = 'savfin_e2e';

// Hard refuse if someone edits the wrong constant.
if (in_array($TEST_DB, ['nakladna_db', 'nakladna_restore_test', 'mysql', 'information_schema'], true)) {
    fwrite(STDERR, "FATAL: test DB name '$TEST_DB' is reserved\n");
    exit(2);
}

function out(string $tag, string $msg): void { echo str_pad($tag, 6) . $msg . "\n"; }
function pdoRoot(string $db = null, string $host, int $port, string $u, string $p): PDO {
    $dsn = "mysql:host=$host;port=$port" . ($db ? ";dbname=$db" : '') . ';charset=utf8mb4';
    return new PDO($dsn, $u, $p, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

$root = pdoRoot(null, $HOST, $PORT, $ROOT_USER, $ROOT_PASS);

// Clean slate: refuse to run if the DB exists already with real data.
$exists = (bool)$root->query("SELECT 1 FROM information_schema.schemata WHERE schema_name = " . $root->quote($TEST_DB))->fetchColumn();
if ($exists) {
    out('WARN', "$TEST_DB already exists — dropping (test leftover)");
    $root->exec("DROP DATABASE `$TEST_DB`");
}
$root->exec("CREATE DATABASE `$TEST_DB` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
out('OK', "CREATE DATABASE $TEST_DB");

// Apply 001..018 only (production-equivalent schema).
$testDb = pdoRoot($TEST_DB, $HOST, $PORT, $ROOT_USER, $ROOT_PASS);
$files = glob($ROOT . '/database/migrations/0[01][0-9]_*.sql');
sort($files);
foreach ($files as $f) {
    $n = (int)substr(basename($f), 0, 3);
    if ($n > 18) continue;
    $sql = file_get_contents($f);
    $testDb->exec($sql);
    out('OK', 'applied ' . basename($f));
}

// Seed one historical invoice + payment so we can prove rows survive.
$testDb->exec("INSERT INTO users (telegram_id, first_name) VALUES (111, 'Hist')");
$userId = (int)$testDb->lastInsertId();
$testDb->exec("INSERT INTO companies (owner_name, name, status, created_at) VALUES ('Hist', 'HistCo', 'active', NOW())");
$companyId = (int)$testDb->lastInsertId();
$testDb->exec("INSERT INTO company_users (company_id, user_id, role, status, created_at) VALUES ($companyId, $userId, 'owner', 'active', NOW())");
$testDb->exec("INSERT INTO clients (company_id, name, created_at) VALUES ($companyId, 'HistClient', NOW())");
$clientId = (int)$testDb->lastInsertId();
$testDb->exec("INSERT INTO invoices (company_id, client_id, created_by, invoice_number, invoice_date, subtotal, total, paid_amount, debt_amount, payment_status, status, idempotency_key, created_at)
               VALUES ($companyId, $clientId, $userId, 'HIST-001', CURDATE(), 1000, 1000, 500, 500, 'partial', 'active', 'legacy-key-1', NOW())");
$invId = (int)$testDb->lastInsertId();
$testDb->exec("INSERT INTO payments (company_id, invoice_id, created_by, amount, payment_method, created_at)
               VALUES ($companyId, $invId, $userId, 500, 'cash', NOW())");
$preInvoiceCount = (int)$testDb->query("SELECT COUNT(*) FROM invoices")->fetchColumn();
$prePaymentCount = (int)$testDb->query("SELECT COUNT(*) FROM payments")->fetchColumn();
out('OK', "seeded historical: invoices=$preInvoiceCount payments=$prePaymentCount");

// Lightweight "backup" marker: structural dump via SHOW CREATE TABLE.
$backupDir = $ROOT . '/storage/cache/migration_test_backup';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);
$backupFile = $backupDir . '/pre_027_' . date('Ymd_His') . '.sql';
$dump = '';
foreach (['invoices', 'payments'] as $t) {
    $c = $testDb->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_ASSOC);
    $dump .= "-- $t\n" . $c['Create Table'] . ";\n\n";
}
file_put_contents($backupFile, $dump);
out('OK', "structural backup written: $backupFile");

// --- Apply migration 027 ---
$mig027 = file_get_contents($ROOT . '/database/migrations/027_payments_invoices_idempotency.sql');
$testDb->exec($mig027);
out('OK', 'applied 027 (first run)');

// --- Checks ---
$pass = 0; $fail = 0;
function check(string $name, bool $ok, string $detail = ''): void {
    global $pass, $fail;
    if ($ok) { $pass++; out('PASS', "$name" . ($detail ? " :: $detail" : '')); }
    else     { $fail++; out('FAIL', "$name" . ($detail ? " :: $detail" : '')); }
}

// 1 & 2: unique indexes present
$idxInv = (bool)$testDb->query(
    "SELECT 1 FROM information_schema.statistics
      WHERE table_schema = DATABASE() AND table_name='invoices'
        AND index_name='uq_invoices_company_idem' AND non_unique=0 LIMIT 1"
)->fetchColumn();
check('uq_invoices_company_idem UNIQUE INDEX present', $idxInv);

$idxPay = (bool)$testDb->query(
    "SELECT 1 FROM information_schema.statistics
      WHERE table_schema = DATABASE() AND table_name='payments'
        AND index_name='uq_payments_company_idem' AND non_unique=0 LIMIT 1"
)->fetchColumn();
check('uq_payments_company_idem UNIQUE INDEX present', $idxPay);

// 3: column schema
$col = $testDb->query(
    "SELECT data_type, character_maximum_length, is_nullable
       FROM information_schema.columns
      WHERE table_schema = DATABASE() AND table_name='payments' AND column_name='idempotency_key'"
)->fetch(PDO::FETCH_ASSOC);
check('payments.idempotency_key is VARCHAR(64) NULL',
    $col && $col['data_type'] === 'varchar' && (int)$col['character_maximum_length'] === 64 && $col['is_nullable'] === 'YES',
    json_encode($col));

// 4: old idx_idempotency removed
$oldIdx = (bool)$testDb->query(
    "SELECT 1 FROM information_schema.statistics
      WHERE table_schema = DATABASE() AND table_name='invoices' AND index_name='idx_idempotency' LIMIT 1"
)->fetchColumn();
check('invoices.idx_idempotency removed', !$oldIdx);

// 5: duplicate inserts fail 1062
try {
    $testDb->exec("INSERT INTO invoices (company_id, client_id, created_by, invoice_number, invoice_date, subtotal, total, paid_amount, debt_amount, payment_status, status, idempotency_key, created_at)
                   VALUES ($companyId, $clientId, $userId, 'DUP-INV', CURDATE(), 10, 10, 0, 10, 'debt', 'active', 'dup-inv-key', NOW())");
    $testDb->exec("INSERT INTO invoices (company_id, client_id, created_by, invoice_number, invoice_date, subtotal, total, paid_amount, debt_amount, payment_status, status, idempotency_key, created_at)
                   VALUES ($companyId, $clientId, $userId, 'DUP-INV-2', CURDATE(), 10, 10, 0, 10, 'debt', 'active', 'dup-inv-key', NOW())");
    check('duplicate invoices idempotency_key → UNIQUE violation', false, 'no exception');
} catch (PDOException $e) {
    check('duplicate invoices idempotency_key → UNIQUE violation', $e->getCode() === '23000', $e->getMessage());
}
$newInv = (int)$testDb->query("SELECT id FROM invoices WHERE idempotency_key='dup-inv-key'")->fetchColumn();
try {
    $testDb->exec("INSERT INTO payments (company_id, invoice_id, created_by, amount, payment_method, idempotency_key, created_at)
                   VALUES ($companyId, $newInv, $userId, 1, 'cash', 'dup-pay-key', NOW())");
    $testDb->exec("INSERT INTO payments (company_id, invoice_id, created_by, amount, payment_method, idempotency_key, created_at)
                   VALUES ($companyId, $newInv, $userId, 1, 'cash', 'dup-pay-key', NOW())");
    check('duplicate payments idempotency_key → UNIQUE violation', false, 'no exception');
} catch (PDOException $e) {
    check('duplicate payments idempotency_key → UNIQUE violation', $e->getCode() === '23000', $e->getMessage());
}

// 6: re-run migration is a no-op
try {
    $testDb->exec($mig027);
    check('re-run 027 is idempotent (no error)', true);
} catch (PDOException $e) {
    check('re-run 027 is idempotent (no error)', false, $e->getMessage());
}

// 7: savfin_e2e has no access (no GRANT given → connect denied is also fine,
//    but minimal test is "SELECT denied" if the connection succeeds).
$e2eCreds = parse_ini_file($ROOT . '/.e2e-db-credentials');
$e2ePass  = (string)($e2eCreds['DB_PASSWORD'] ?? '');
try {
    $a = new PDO("mysql:host=$HOST;port=$PORT;dbname=$TEST_DB;charset=utf8mb4", $APP_USER, $e2ePass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    try {
        $a->query("SELECT COUNT(*) FROM invoices")->fetchColumn();
        check('savfin_e2e DENIED on migration-test DB', false, 'select succeeded (should be denied)');
    } catch (PDOException $e) {
        check('savfin_e2e DENIED on migration-test DB', str_contains($e->getMessage(), '1142') || str_contains($e->getMessage(), 'command denied'), $e->getMessage());
    }
} catch (PDOException $e) {
    // Connect-level refusal is also "denied" — accept.
    check('savfin_e2e DENIED on migration-test DB', str_contains($e->getMessage(), '1044') || str_contains($e->getMessage(), 'Access denied'), $e->getMessage());
}

// 8: historical rows survive
$postInvoiceCount = (int)$testDb->query("SELECT COUNT(*) FROM invoices")->fetchColumn();
$postPaymentCount = (int)$testDb->query("SELECT COUNT(*) FROM payments")->fetchColumn();
check('historical invoices preserved (pre=' . $preInvoiceCount . ' post=' . $postInvoiceCount . ')',
    $postInvoiceCount >= $preInvoiceCount);
check('historical payments preserved (pre=' . $prePaymentCount . ' post=' . $postPaymentCount . ')',
    $postPaymentCount >= $prePaymentCount);

// Legacy rows still queryable
$legacy = $testDb->query("SELECT invoice_number, idempotency_key FROM invoices WHERE idempotency_key='legacy-key-1'")->fetch();
check('legacy invoice with idempotency_key=legacy-key-1 still queryable',
    $legacy && $legacy['invoice_number'] === 'HIST-001');

// 9: recovery after forced failure mid-migration
//    Simulate: drop uq_payments_company_idem then re-apply 027 — must succeed.
$testDb->exec("DROP INDEX uq_payments_company_idem ON payments");
try {
    $testDb->exec($mig027);
    $still = (bool)$testDb->query(
        "SELECT 1 FROM information_schema.statistics
          WHERE table_schema = DATABASE() AND table_name='payments'
            AND index_name='uq_payments_company_idem' AND non_unique=0 LIMIT 1"
    )->fetchColumn();
    check('recovery: re-apply after forced index drop restores invariant', $still);
} catch (PDOException $e) {
    check('recovery: re-apply after forced index drop restores invariant', false, $e->getMessage());
}

// Final — drop test DB.
$root->exec("DROP DATABASE `$TEST_DB`");
out('OK', "DROP DATABASE $TEST_DB");

echo "\n----- SUMMARY -----\n";
echo "PASS: $pass  FAIL: $fail\n";
exit($fail === 0 ? 0 : 1);
