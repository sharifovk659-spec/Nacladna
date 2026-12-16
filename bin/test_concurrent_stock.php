<?php
/**
 * PHASE 08.6 — concurrency stress test for StockService::move().
 *
 * MASTER-PLAN.md Phase 08 go/no-go: "Stress test 100 concurrent invoices
 * without stock negative." This drives 100 real OS-process workers, barrier-
 * synced to fire at the same instant, each attempting to deduct 1 unit from
 * a product with exactly 60 units in stock. Expected: exactly 60 succeed,
 * 40 are refused with INSUFFICIENT_STOCK, final stock is exactly 0 — never
 * negative, and `stock_movements` has exactly 60 new rows (no lost/duplicate
 * writes from the row lock in `StockService::move()`).
 *
 * Scratch DB only (fail-closed guard below).
 *
 * Modes:
 *   worker <companyId> <warehouseId> <productId> <userId> <tag> <barrierFile>
 *   full   -> seed, spawn 100 workers, verify, print PASS/FAIL
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/_e2e_guard.php';
$dbName = $GLOBALS['E2E_GUARD_DB_NAME'];
$_ENV['DB_CHARSET'] = 'utf8mb4';

use App\Core\Database;
use App\Services\StockException;
use App\Services\StockService;

$db     = Database::getInstance();
$active = (string)$db->query('SELECT DATABASE()')->fetchColumn();
if ($active !== $dbName) {
    fwrite(STDERR, "REFUSING: active DB is $active, not $dbName.\n");
    exit(2);
}

$mode = $argv[1] ?? 'full';
const INITIAL_STOCK = 60;
const WORKERS = 100;

if ($mode === 'worker') {
    [$self, , $cid, $whId, $pid, $uid, $tag, $barrier] = $argv;
    $t0 = microtime(true);
    while (!file_exists($barrier) && microtime(true) - $t0 < 20) {
        usleep(5000);
    }
    try {
        $new = StockService::move((int)$cid, (int)$whId, (int)$pid, '-1', 'sale', 'intact', (int)$uid, 'invoice', 900000 + (int)$tag);
        echo "$tag OK balance=$new\n";
        exit(0);
    } catch (StockException $e) {
        echo "$tag REJECT {$e->getTag()}\n";
        exit(10);
    } catch (\Throwable $e) {
        echo "$tag CRASH " . $e->getMessage() . "\n";
        exit(20);
    }
}

if ($mode === 'full') {
    $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('ConcStockCo', 'C', 'active')");
    $cid = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO warehouses (company_id, name, is_default, status) VALUES (?, 'Основной склад', 1, 'active')")->execute([$cid]);
    $whId = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO products (company_id, name, unit, sale_price, stock_quantity) VALUES (?, 'ConcProd', 'шт', 10, ?)")
       ->execute([$cid, INITIAL_STOCK]);
    $pid = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO product_stocks (product_id, warehouse_id, quantity) VALUES (?, ?, ?)")->execute([$pid, $whId, INITIAL_STOCK]);
    $uid = (int)$db->query("SELECT id FROM users ORDER BY id LIMIT 1")->fetchColumn();

    $barrier = sys_get_temp_dir() . "/savfin_barrier_stock_$pid";
    @unlink($barrier);

    $procs = [];
    $pipes = [];
    for ($i = 1; $i <= WORKERS; $i++) {
        $cmd = sprintf(
            'php %s worker %d %d %d %d %d %s',
            escapeshellarg(__FILE__), $cid, $whId, $pid, $uid, $i, escapeshellarg($barrier)
        );
        $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
    }
    usleep(700000); // let all 100 workers start and reach the barrier
    file_put_contents($barrier, "GO\n");

    $outputs = [];
    $exits = [];
    foreach ($procs as $i => $p) {
        $outputs[$i] = stream_get_contents($pipes[$i][1]) . stream_get_contents($pipes[$i][2]);
        fclose($pipes[$i][1]);
        fclose($pipes[$i][2]);
        $exits[$i] = proc_close($p);
    }
    @unlink($barrier);

    $ok = 0; $rejected = 0; $crashed = 0;
    foreach ($outputs as $o) {
        if (str_contains($o, ' OK ')) { $ok++; }
        elseif (str_contains($o, 'REJECT')) { $rejected++; }
        else { $crashed++; }
    }

    $finalStock = (string)$db->query("SELECT quantity FROM product_stocks WHERE product_id = $pid AND warehouse_id = $whId")->fetchColumn();
    $movementCount = (int)$db->query("SELECT COUNT(*) FROM stock_movements WHERE product_id = $pid AND warehouse_id = $whId")->fetchColumn();
    $negativeEverSeen = (int)$db->query("SELECT COUNT(*) FROM stock_movements WHERE product_id = $pid AND warehouse_id = $whId AND balance_after < 0")->fetchColumn();

    echo "workers=" . WORKERS . " ok=$ok rejected=$rejected crashed=$crashed\n";
    echo "final_stock=$finalStock movements=$movementCount negative_balance_rows=$negativeEverSeen\n";

    $pass = ($crashed === 0)
        && ($ok === INITIAL_STOCK)
        && ($rejected === WORKERS - INITIAL_STOCK)
        && ((float)$finalStock === 0.0)
        && ($movementCount === INITIAL_STOCK)
        && ($negativeEverSeen === 0);

    echo "RESULT: " . ($pass ? 'PASS' : 'FAIL') . "\n";
    exit($pass ? 0 : 1);
}

fwrite(STDERR, "unknown mode: $mode\n");
exit(1);
