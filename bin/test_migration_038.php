<?php
/**
 * PHASE 08.6 — isolated-copy migration test for 038_inventory.sql.
 *
 * Creates a brand new throwaway DB, applies migrations 001..037 (the schema
 * an existing production-like DB would already have), seeds representative
 * historical rows across every Phase 08 module (company, warehouse, product,
 * product_stocks, supplier, purchase+items, invoice+items, stock_movements),
 * snapshots their counts/values, then applies 038 and asserts:
 *   1) 038 applies cleanly on top of real pre-existing data.
 *   2) Every pre-existing row/value is byte-identical after the ALTER/CREATE
 *      (no data loss).
 *   3) The new tables/columns/enum values exist and are usable.
 *   4) Re-applying 038 is a no-op (idempotent CREATE TABLE IF NOT EXISTS /
 *      conditional ADD COLUMN / ALTER MODIFY with identical enum).
 * Root is used only for CREATE/DROP DATABASE on this dedicated throwaway DB.
 * nakladna_db, nakladna_e2e_scratch are never touched here.
 */

declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';

$ROOT    = dirname(__DIR__);
$TEST_DB = 'nakladna_migration_test038';
$HOST = '127.0.0.1'; $PORT = 3308; $USER = 'root'; $PASS = '';

if (in_array($TEST_DB, ['nakladna_db', 'nakladna_e2e_scratch', 'mysql', 'information_schema'], true)) {
    fwrite(STDERR, "FATAL: reserved DB name\n"); exit(2);
}

function pdoConn(?string $db, string $host, int $port, string $u, string $p): PDO {
    $dsn = "mysql:host=$host;port=$port" . ($db ? ";dbname=$db" : '') . ';charset=utf8mb4';
    return new PDO($dsn, $u, $p, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
function out(string $tag, string $msg): void { echo str_pad($tag, 6) . $msg . "\n"; }

$root = pdoConn(null, $HOST, $PORT, $USER, $PASS);
$exists = (bool)$root->query("SELECT 1 FROM information_schema.schemata WHERE schema_name = " . $root->quote($TEST_DB))->fetchColumn();
if ($exists) { $root->exec("DROP DATABASE `$TEST_DB`"); out('WARN', "dropped stale $TEST_DB"); }
$root->exec("CREATE DATABASE `$TEST_DB` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
out('OK', "CREATE DATABASE $TEST_DB");

$db = pdoConn($TEST_DB, $HOST, $PORT, $USER, $PASS);
$files = glob($ROOT . '/database/migrations/*.sql');
natsort($files);
$applied037 = 0;
foreach ($files as $f) {
    $base = basename($f);
    $n = (int)substr($base, 0, 3);
    if ($n > 37) continue; // 038 applied separately below
    $db->exec(file_get_contents($f));
    $applied037++;
}
out('OK', "applied $applied037 migrations (001..037)");

// Seed representative historical data across every Phase 08 module.
$db->exec("INSERT INTO users (telegram_id, first_name) VALUES (222222, 'Hist038')");
$uid = (int)$db->lastInsertId();
$db->exec("INSERT INTO companies (owner_name, name, status, created_at) VALUES ('Hist038', 'HistCo038', 'active', NOW())");
$cid = (int)$db->lastInsertId();
$db->exec("INSERT INTO company_users (company_id, user_id, role, status, created_at) VALUES ($cid, $uid, 'owner', 'active', NOW())");
$db->exec("INSERT INTO warehouses (company_id, name, is_default, status) VALUES ($cid, 'Основной склад', 1, 'active')");
$whId = (int)$db->lastInsertId();
$db->exec("INSERT INTO products (company_id, name, unit, sale_price, purchase_price, stock_quantity) VALUES ($cid, 'HistProduct038', 'шт', 100, 55.50, 42)");
$pid = (int)$db->lastInsertId();
$db->exec("INSERT INTO product_stocks (product_id, warehouse_id, quantity) VALUES ($pid, $whId, 42)");
$db->exec("INSERT INTO suppliers (company_id, name, created_at) VALUES ($cid, 'HistSupplier038', NOW())");
$supId = (int)$db->lastInsertId();
$db->exec("INSERT INTO purchases (company_id, supplier_id, warehouse_id, purchase_number, status, payment_terms, subtotal, discount_amount, total_amount, created_by)
           VALUES ($cid, $supId, $whId, 'PO-HIST038', 'confirmed', 'credit', 2000, 0, 2000, $uid)");
$poId = (int)$db->lastInsertId();
$db->exec("INSERT INTO purchase_items (purchase_id, product_id, product_name, unit, quantity, unit_cost, line_total) VALUES ($poId, $pid, 'HistProduct038', 'шт', 40, 50, 2000)");
$db->exec("INSERT INTO clients (company_id, name, created_at) VALUES ($cid, 'HistClient038', NOW())");
$clientId = (int)$db->lastInsertId();
$db->exec("INSERT INTO invoices (company_id, client_id, created_by, invoice_number, invoice_date, subtotal, total, paid_amount, debt_amount, payment_status, status, created_at)
           VALUES ($cid, $clientId, $uid, 'HIST038-001', CURDATE(), 500, 500, 500, 0, 'paid', 'confirmed', NOW())");
$invId = (int)$db->lastInsertId();
$db->exec("INSERT INTO invoice_items (invoice_id, product_id, product_name, unit, quantity, unit_price, discount, line_total, cost_price) VALUES ($invId, $pid, 'HistProduct038', 'шт', 5, 100, 0, 500, 55.50)");
$db->exec("INSERT INTO stock_movements (company_id, warehouse_id, product_id, movement_type, condition_type, qty_signed, balance_after, created_by) VALUES ($cid, $whId, $pid, 'adjustment_in', 'intact', 2, 42, $uid)");

$snapshot = [
    'users'            => (int)$db->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    'companies'        => (int)$db->query("SELECT COUNT(*) FROM companies")->fetchColumn(),
    'products'         => (int)$db->query("SELECT COUNT(*) FROM products")->fetchColumn(),
    'product_price'    => (string)$db->query("SELECT purchase_price FROM products WHERE id=$pid")->fetchColumn(),
    'product_stock'    => (string)$db->query("SELECT quantity FROM product_stocks WHERE product_id=$pid")->fetchColumn(),
    'purchases'        => (int)$db->query("SELECT COUNT(*) FROM purchases")->fetchColumn(),
    'purchase_items'   => (int)$db->query("SELECT COUNT(*) FROM purchase_items")->fetchColumn(),
    'invoices'         => (int)$db->query("SELECT COUNT(*) FROM invoices")->fetchColumn(),
    'invoice_cost'     => (string)$db->query("SELECT cost_price FROM invoice_items WHERE invoice_id=$invId")->fetchColumn(),
    'stock_movements'  => (int)$db->query("SELECT COUNT(*) FROM stock_movements")->fetchColumn(),
];
out('OK', 'pre-038 snapshot: ' . json_encode($snapshot));

// --- Apply 038 ---
$mig038 = file_get_contents($ROOT . '/database/migrations/038_inventory.sql');
$db->exec($mig038);
out('OK', 'applied 038 (first run)');

$pass = 0; $fail = 0;
function check(string $name, bool $ok, string $detail = ''): void {
    global $pass, $fail;
    if ($ok) { $pass++; out('PASS', $name . ($detail ? " :: $detail" : '')); }
    else { $fail++; out('FAIL', $name . ($detail ? " :: $detail" : '')); }
}

$after = [
    'users'            => (int)$db->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    'companies'        => (int)$db->query("SELECT COUNT(*) FROM companies")->fetchColumn(),
    'products'         => (int)$db->query("SELECT COUNT(*) FROM products")->fetchColumn(),
    'product_price'    => (string)$db->query("SELECT purchase_price FROM products WHERE id=$pid")->fetchColumn(),
    'product_stock'    => (string)$db->query("SELECT quantity FROM product_stocks WHERE product_id=$pid")->fetchColumn(),
    'purchases'        => (int)$db->query("SELECT COUNT(*) FROM purchases")->fetchColumn(),
    'purchase_items'   => (int)$db->query("SELECT COUNT(*) FROM purchase_items")->fetchColumn(),
    'invoices'         => (int)$db->query("SELECT COUNT(*) FROM invoices")->fetchColumn(),
    'invoice_cost'     => (string)$db->query("SELECT cost_price FROM invoice_items WHERE invoice_id=$invId")->fetchColumn(),
    'stock_movements'  => (int)$db->query("SELECT COUNT(*) FROM stock_movements")->fetchColumn(),
];
check('no data loss: every pre-existing count/value unchanged', $snapshot === $after, json_encode($after));

$hasInvSessions = (bool)$db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='inventory_sessions'")->fetchColumn();
$hasInvItems    = (bool)$db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='inventory_items'")->fetchColumn();
check('inventory_sessions table created', $hasInvSessions);
check('inventory_items table created', $hasInvItems);

$hasNextInv = (bool)$db->query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='companies' AND column_name='next_inventory_number'")->fetchColumn();
check('companies.next_inventory_number column added', $hasNextInv);

$enumRow = $db->query("SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='stock_movements' AND column_name='movement_type'")->fetchColumn();
check('stock_movements.movement_type enum extended with inventory_surplus/shortfall', str_contains((string)$enumRow, 'inventory_surplus') && str_contains((string)$enumRow, 'inventory_shortfall'), (string)$enumRow);

$permCount = (int)$db->query("SELECT COUNT(*) FROM permissions WHERE slug LIKE 'inventory.%'")->fetchColumn();
check('4 inventory.* permissions seeded', $permCount === 4, "count=$permCount");

// Functional smoke: can we actually insert a session+item referencing the historical product/warehouse?
$db->exec("INSERT INTO inventory_sessions (company_id, warehouse_id, session_number, scope, status, created_by) VALUES ($cid, $whId, 'INV-TEST038', 'partial', 'draft', $uid)");
$sessId = (int)$db->lastInsertId();
$db->exec("INSERT INTO inventory_items (session_id, product_id, book_quantity) VALUES ($sessId, $pid, 42)");
$itemOk = (int)$db->query("SELECT COUNT(*) FROM inventory_items WHERE session_id=$sessId")->fetchColumn() === 1;
check('new tables are functional (session+item insert against historical product/warehouse)', $itemOk);

// --- Idempotency: re-apply 038, expect no error, no duplicate permissions ---
try {
    $db->exec($mig038);
    $permCount2 = (int)$db->query("SELECT COUNT(*) FROM permissions WHERE slug LIKE 'inventory.%'")->fetchColumn();
    check('re-applying 038 is a no-op (idempotent, no duplicate permissions)', $permCount2 === 4, "count=$permCount2");
} catch (\Throwable $e) {
    check('re-applying 038 is a no-op (idempotent, no duplicate permissions)', false, $e->getMessage());
}

echo "\n" . ($fail === 0 ? "ALL PASS ($pass/$pass)" : "FAIL: $fail failed, $pass passed") . "\n";

$root->exec("DROP DATABASE `$TEST_DB`");
out('OK', "DROP DATABASE $TEST_DB (cleanup)");

exit($fail === 0 ? 0 : 1);
