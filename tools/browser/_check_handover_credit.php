<?php
// Scratch-only: after the Phase 09.5/09.6 E2E, every handover confirmed since migration 045 must have
// credited company cash exactly once, and agent-collected payments must never appear as company payment_in.
require __DIR__ . '/../../bin/_e2e_guard.php';
$pwd = trim(explode('=', file(__DIR__ . '/../../.e2e-db-credentials')[1])[1]);
$db = new PDO('mysql:host=127.0.0.1;port=3308;dbname=nakladna_e2e_scratch', 'savfin_e2e', $pwd,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$since = $db->query("SELECT executed_at FROM migrations WHERE migration = '045_finance_cash_accounts.sql'")->fetchColumn();
$h = $db->prepare("SELECT id, company_id, amount FROM agent_cash_handovers WHERE status='confirmed' AND confirmed_at >= ?");
$h->execute([$since]);
$rows = $h->fetchAll();
$bad = 0;
foreach ($rows as $r) {
    $m = $db->prepare("SELECT COUNT(*) c, COALESCE(SUM(amount_in),0) s FROM cash_movements WHERE company_id=? AND role='handover_in' AND ref_type='agent_cash_handover' AND ref_id=?");
    $m->execute([$r['company_id'], $r['id']]);
    $x = $m->fetch();
    if ((int)$x['c'] !== 1 || abs((float)$x['s'] - (float)$r['amount']) > 0.001) { $bad++; echo "MISMATCH handover {$r['id']}: movements={$x['c']} sum={$x['s']} amount={$r['amount']}\n"; }
}
$pending = (int)$db->query("SELECT COUNT(*) FROM cash_movements cm JOIN agent_cash_handovers h ON h.id = cm.ref_id AND cm.ref_type='agent_cash_handover' WHERE h.status <> 'confirmed'")->fetchColumn();
// Companies whose ONLY cash intake was agent collection (no office payment flow) must show no payment_in at all.
$leak = (int)$db->query(
    "SELECT COUNT(DISTINCT acm.company_id) FROM agent_cash_movements acm
     WHERE acm.movement_type = 'collected_in' AND acm.created_at >= '" . $since . "'
       AND EXISTS (SELECT 1 FROM cash_movements cm WHERE cm.company_id = acm.company_id AND cm.role = 'payment_in')
       AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.company_id = acm.company_id AND p.batch_id IS NULL AND p.amount > 0 AND p.source = 'cash')"
)->fetchColumn();
echo json_encode(['confirmed_handovers_since_045' => count($rows), 'mismatches' => $bad, 'credits_for_unconfirmed' => $pending, 'agent_collection_leaks_into_company_cash' => $leak]), "\n";
exit(($bad || $pending || $leak || count($rows) === 0) ? 1 : 0);
