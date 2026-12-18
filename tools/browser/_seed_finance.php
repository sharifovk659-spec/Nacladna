<?php
// Scratch-only helper for the Phase 10 E2E.
//   php _seed_finance.php supplier <owner_tg> <total>        -> creates supplier + confirmed credit purchase, prints supplier_id
//   php _seed_finance.php role <owner_tg> <new_tg> <role>    -> adds a member with that role to the owner's company
//   php _seed_finance.php db <owner_tg>                      -> prints ledger truth straight from the DB as JSON
require __DIR__ . '/../../bin/_e2e_guard.php';

$mode = $argv[1] ?? '';
$ownerTg = (int)($argv[2] ?? 0);
$pwd = trim(explode('=', file(__DIR__ . '/../../.e2e-db-credentials')[1])[1]);
$db = new PDO('mysql:host=127.0.0.1;port=3308;dbname=nakladna_e2e_scratch', 'savfin_e2e', $pwd,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$st = $db->prepare("SELECT u.id AS user_id, cu.company_id FROM users u JOIN company_users cu ON cu.user_id = u.id AND cu.status='active' WHERE u.telegram_id = ? ORDER BY cu.id DESC LIMIT 1");
$st->execute([$ownerTg]);
$o = $st->fetch();
if (!$o) { fwrite(STDERR, "owner not found\n"); exit(2); }
$companyId = (int)$o['company_id'];

if ($mode === 'supplier' || $mode === 'supplier2') {
    $total = (string)($argv[3] ?? '1000');
    $db->prepare("INSERT INTO suppliers (company_id, name) VALUES (?, 'Поставщик Финанс')")->execute([$companyId]);
    $sid = (int)$db->lastInsertId();
    $wh = $db->prepare("SELECT id FROM warehouses WHERE company_id = ? ORDER BY is_default DESC, id LIMIT 1");
    $wh->execute([$companyId]);
    $whId = (int)$wh->fetchColumn();
    if ($whId === 0) {
        $db->prepare("INSERT INTO warehouses (company_id, name, is_default, status) VALUES (?, 'Основной', 1, 'active')")->execute([$companyId]);
        $whId = (int)$db->lastInsertId();
    }
    $db->prepare("INSERT INTO purchases (company_id, supplier_id, warehouse_id, purchase_number, status, payment_terms, subtotal, total_amount, created_by)
                  VALUES (?, ?, ?, ?, 'confirmed', 'credit', ?, ?, ?)")
       ->execute([$companyId, $sid, $whId, 'PU-E2E-' . $sid, $total, $total, $o['user_id']]);
    $pid = (int)$db->lastInsertId();
    echo $mode === 'supplier2' ? "$sid $pid" : $sid, "\n";
} elseif ($mode === 'role') {
    $newTg = (int)$argv[3]; $role = (string)$argv[4];
    $db->prepare("INSERT IGNORE INTO users (telegram_id, first_name) VALUES (?, ?)")->execute([$newTg, 'E2E ' . $role]);
    $uid = $db->prepare("SELECT id FROM users WHERE telegram_id = ?");
    $uid->execute([$newTg]);
    $uid = (int)$uid->fetchColumn();
    $db->prepare("UPDATE company_users SET status='disabled' WHERE user_id=?")->execute([$uid]);
    $db->prepare("INSERT INTO company_users (company_id, user_id, role, status, created_at) VALUES (?,?,?, 'active', NOW())")
       ->execute([$companyId, $uid, $role]);
    echo $uid, "\n";
} elseif ($mode === 'db') {
    $acct = $db->prepare("SELECT id, opening_balance FROM cash_accounts WHERE company_id=? AND owner_type='company' AND is_default=1");
    $acct->execute([$companyId]);
    $a = $acct->fetch();
    $q = fn($sql, $p = []) => (function () use ($db, $sql, $p) { $s = $db->prepare($sql); $s->execute($p); return $s->fetchColumn(); })();
    $in  = $q("SELECT COALESCE(SUM(amount_in),0) FROM cash_movements WHERE company_id=? AND cash_account_id=?", [$companyId, $a['id']]);
    $out = $q("SELECT COALESCE(SUM(amount_out),0) FROM cash_movements WHERE company_id=? AND cash_account_id=?", [$companyId, $a['id']]);
    echo json_encode([
        'accounts'       => (int)$q("SELECT COUNT(*) FROM cash_accounts WHERE company_id=?", [$companyId]),
        'balance'        => number_format((float)$a['opening_balance'] + (float)$in - (float)$out, 2, '.', ''),
        'movements'      => (int)$q("SELECT COUNT(*) FROM cash_movements WHERE company_id=?", [$companyId]),
        'expenses_net'   => number_format((float)$q("SELECT COALESCE(SUM(CASE WHEN adjustment_of IS NULL THEN amount ELSE -amount END),0) FROM expenses WHERE company_id=?", [$companyId]), 2, '.', ''),
        'expense_rows'   => (int)$q("SELECT COUNT(*) FROM expenses WHERE company_id=?", [$companyId]),
        'supplier_paid'  => number_format((float)$q("SELECT COALESCE(SUM(CASE WHEN adjustment_of IS NULL THEN amount ELSE -amount END),0) FROM supplier_payments WHERE company_id=?", [$companyId]), 2, '.', ''),
        'supplier_rows'  => (int)$q("SELECT COUNT(*) FROM supplier_payments WHERE company_id=?", [$companyId]),
        'payment_in_rows'=> (int)$q("SELECT COUNT(*) FROM cash_movements WHERE company_id=? AND role='payment_in'", [$companyId]),
        'handover_rows'  => (int)$q("SELECT COUNT(*) FROM cash_movements WHERE company_id=? AND role='handover_in'", [$companyId]),
        'bad_rows'       => (int)$q("SELECT COUNT(*) FROM cash_movements WHERE company_id=? AND NOT ((amount_in>0 AND amount_out=0) OR (amount_out>0 AND amount_in=0))", [$companyId]),
    ]), "\n";
} else {
    fwrite(STDERR, "unknown mode\n"); exit(2);
}
