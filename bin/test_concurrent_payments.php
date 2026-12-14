<?php
/**
 * Deterministic concurrent-payment test for PaymentService (Phase 06.3 completion).
 *
 * Writes to scratch DB only. The script uses explicit env overrides and a
 * file-based barrier so both workers release at the same instant, giving a
 * reliable OVERPAYMENT outcome for the loser.
 *
 * Modes:
 *   seed             -> seed invoice 5000, print JSON fixture
 *   worker <args>    -> wait on barrier, then call PaymentService
 *   verify <id>      -> print final invoice state + ledger sum
 *   full             -> run the whole cycle and print PASS/FAIL
 */

require __DIR__ . '/../vendor/autoload.php';

// Fail-closed guard: forbids running against anything other than the
// dedicated scratch DB + dedicated user. Loads creds from .e2e-db-credentials.
require __DIR__ . '/_e2e_guard.php';
$dbName = $GLOBALS['E2E_GUARD_DB_NAME'];
$_ENV['DB_CHARSET'] = 'utf8mb4';

use App\Core\Database;
use App\Services\PaymentException;
use App\Services\PaymentService;

$db     = Database::getInstance();
$active = (string)$db->query('SELECT DATABASE()')->fetchColumn();
if ($active !== $dbName) {
    fwrite(STDERR, "REFUSING: active DB is $active, not $dbName.\n");
    exit(2);
}

$mode = $argv[1] ?? 'full';

if ($mode === 'seed') {
    [$cid, $invId, $uid] = seed($db);
    echo json_encode(['company_id' => $cid, 'invoice_id' => $invId, 'user_id' => $uid]) . "\n";
    exit(0);
}

if ($mode === 'worker') {
    $cid        = (int)$argv[2];
    $invId      = (int)$argv[3];
    $uid        = (int)$argv[4];
    $tag        = (string)($argv[5] ?? 'X');
    $barrier    = (string)($argv[6] ?? '');
    $idemKey    = (string)($argv[7] ?? '');
    if ($barrier !== '') {
        // Wait until the barrier file exists (busy wait with short sleep).
        $t0 = microtime(true);
        while (!file_exists($barrier) && microtime(true) - $t0 < 20) {
            usleep(10000); // 10 ms
        }
    }
    try {
        $r = PaymentService::recordPayment(
            $cid, $invId, '3000', 'cash', $uid,
            $idemKey !== '' ? $idemKey : null
        );
        echo "$tag OK new_debt={$r['new_debt']} payment_id={$r['payment_id']} replay=" . ($r['idempotent_replay'] ? '1' : '0') . "\n";
        exit(0);
    } catch (PaymentException $e) {
        echo "$tag REJECT {$e->getTag()} :: {$e->getMessage()}\n";
        exit(10);
    } catch (\Throwable $e) {
        echo "$tag CRASH " . $e->getMessage() . "\n";
        exit(20);
    }
}

if ($mode === 'verify') {
    $invId = (int)$argv[2];
    $row   = $db->query("SELECT paid_amount, debt_amount, status FROM invoices WHERE id=$invId")->fetch();
    $sum   = $db->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=$invId")->fetchColumn();
    echo json_encode(['invoice' => $row, 'ledger_sum' => $sum]) . "\n";
    exit(0);
}

if ($mode === 'full') {
    $allPass = true;

    // Scenario 1: two 3000 payments; one wins, one must be OVERPAYMENT.
    [$cid, $invId] = seed($db);
    $uid     = (int)$db->query("SELECT id FROM users ORDER BY id LIMIT 1")->fetchColumn();
    $barrier = sys_get_temp_dir() . "/savfin_barrier_" . $invId;
    @unlink($barrier);

    $cmdA = sprintf('php %s worker %d %d %d A %s', escapeshellarg(__FILE__), $cid, $invId, $uid, escapeshellarg($barrier));
    $cmdB = sprintf('php %s worker %d %d %d B %s', escapeshellarg(__FILE__), $cid, $invId, $uid, escapeshellarg($barrier));

    $procs = [];
    $pipes = [];
    foreach (['A' => $cmdA, 'B' => $cmdB] as $tag => $cmd) {
        $procs[$tag] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$tag]);
    }
    usleep(500000); // give both workers 500 ms to start and reach the barrier

    // Release both at once.
    file_put_contents($barrier, "GO\n");

    $outputs = [];
    $exits   = [];
    foreach ($procs as $tag => $p) {
        $outputs[$tag] = stream_get_contents($pipes[$tag][1]) . stream_get_contents($pipes[$tag][2]);
        fclose($pipes[$tag][1]);
        fclose($pipes[$tag][2]);
        $exits[$tag] = proc_close($p);
    }
    @unlink($barrier);

    echo "--- Scenario 1: 2 × 3000 TJS against 5000 TJS invoice ---\n";
    foreach ($outputs as $t => $o) { echo "[$t exit={$exits[$t]}] $o"; }

    // Final state.
    $row = $db->query("SELECT paid_amount, debt_amount, status FROM invoices WHERE id=$invId")->fetch();
    $cnt = (int)$db->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$invId")->fetchColumn();
    $sum = $db->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=$invId")->fetchColumn();
    echo "final: paid={$row['paid_amount']} debt={$row['debt_amount']} status={$row['status']} payments=$cnt ledger=$sum\n";

    $successes = 0; $overpays = 0; $others = 0;
    foreach ($outputs as $o) {
        if (str_contains($o, 'OK new_debt=')) $successes++;
        elseif (str_contains($o, 'OVERPAYMENT')) $overpays++;
        else $others++;
    }
    $scen1 = ($successes === 1 && $overpays === 1 && $cnt === 1 && (string)$row['debt_amount'] === '2000.00');
    echo "Scenario 1: " . ($scen1 ? 'PASS' : 'FAIL') . " (ok=$successes overpay=$overpays other=$others)\n";
    $allPass = $allPass && $scen1;

    // Scenario 2: two workers, same idempotency key → both see the same payment, only one row.
    [$cid2, $invId2] = seed($db);
    $barrier2 = sys_get_temp_dir() . "/savfin_barrier_idem_" . $invId2;
    @unlink($barrier2);
    $key = 'conc-idem-' . bin2hex(random_bytes(6));

    $cmdA2 = sprintf('php %s worker %d %d %d A %s %s', escapeshellarg(__FILE__), $cid2, $invId2, $uid, escapeshellarg($barrier2), escapeshellarg($key));
    $cmdB2 = sprintf('php %s worker %d %d %d B %s %s', escapeshellarg(__FILE__), $cid2, $invId2, $uid, escapeshellarg($barrier2), escapeshellarg($key));

    $procs2 = []; $pipes2 = [];
    foreach (['A' => $cmdA2, 'B' => $cmdB2] as $tag => $cmd) {
        $procs2[$tag] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2[$tag]);
    }
    usleep(500000);
    file_put_contents($barrier2, "GO\n");
    $out2 = []; $ex2 = [];
    foreach ($procs2 as $tag => $p) {
        $out2[$tag] = stream_get_contents($pipes2[$tag][1]) . stream_get_contents($pipes2[$tag][2]);
        fclose($pipes2[$tag][1]);
        fclose($pipes2[$tag][2]);
        $ex2[$tag] = proc_close($p);
    }
    @unlink($barrier2);

    echo "--- Scenario 2: 2 × 3000 TJS with same idempotency key against 5000 TJS invoice ---\n";
    foreach ($out2 as $t => $o) { echo "[$t exit={$ex2[$t]}] $o"; }
    $cnt2 = (int)$db->query("SELECT COUNT(*) FROM payments WHERE invoice_id=$invId2")->fetchColumn();
    $row2 = $db->query("SELECT paid_amount, debt_amount FROM invoices WHERE id=$invId2")->fetch();
    echo "final: paid={$row2['paid_amount']} debt={$row2['debt_amount']} payments=$cnt2\n";
    // Required: both workers see the same operation. Permanent idempotency
    // guarantees exactly one payment row and both tags return OK (one with
    // replay=1), not OVERPAYMENT on the loser.
    $ok = 0; $replay = 0; $overpay = 0;
    foreach ($out2 as $o) {
        if (preg_match('/OK new_debt=2000.00 payment_id=(\d+) replay=(\d)/', $o, $m)) {
            $ok++;
            if ($m[2] === '1') $replay++;
        }
        if (str_contains($o, 'OVERPAYMENT')) $overpay++;
    }
    // Extract the two payment_ids from both OK lines to confirm they match.
    preg_match_all('/payment_id=(\d+)/', implode("\n", $out2), $ids);
    $sameId = (count($ids[1]) === 2 && $ids[1][0] === $ids[1][1]);
    $scen2 = ($cnt2 === 1
        && (string)$row2['debt_amount'] === '2000.00'
        && $ok === 2
        && $replay === 1
        && $overpay === 0
        && $sameId);
    echo "Scenario 2: " . ($scen2 ? 'PASS' : 'FAIL')
        . " (ok=$ok replay=$replay overpay=$overpay same_payment_id=" . ($sameId ? '1' : '0') . " payments=$cnt2)\n";
    $allPass = $allPass && $scen2;

    exit($allPass ? 0 : 1);
}

fwrite(STDERR, "unknown mode: $mode\n");
exit(1);

function seed(PDO $db): array
{
    $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('ConcCo', 'C', 'active')");
    $cid = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO clients (company_id, name) VALUES (?, 'C')")->execute([$cid]);
    $clientId = (int)$db->lastInsertId();
    $uid = (int)$db->query("SELECT id FROM users ORDER BY id LIMIT 1")->fetchColumn();
    $db->prepare(
        "INSERT INTO invoices (company_id, client_id, invoice_number, invoice_date, subtotal, discount, total, paid_amount, debt_amount, status, payment_status, created_by)
         VALUES (?, ?, CONCAT('CT-', FLOOR(RAND()*1e9)), CURDATE(), 5000, 0, 5000, 0, 5000, 'unpaid', 'unpaid', ?)"
    )->execute([$cid, $clientId, $uid]);
    $invId = (int)$db->lastInsertId();
    return [$cid, $invId, $uid];
}
