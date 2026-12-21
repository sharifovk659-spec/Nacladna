<?php
// Scratch-only helpers for phase13_admin_verify.js
require __DIR__ . '/../../bin/_e2e_guard.php';
require __DIR__ . '/../../vendor/autoload.php';
foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $k) { $_ENV[$k] = getenv($k) ?: ($_ENV[$k] ?? ''); }
$db = App\Core\Database::getInstance();
if (!preg_match('/scratch|test/', (string)$db->query('SELECT DATABASE()')->fetchColumn())) { fwrite(STDERR, "REFUSING\n"); exit(2); }
[$_, $mode] = $argv;
if ($mode === 'admin') { // username role password
    $db->prepare('INSERT INTO platform_admins (username, password_hash, role) VALUES (?,?,?)')->execute([$argv[2], password_hash($argv[4], PASSWORD_DEFAULT), $argv[3]]);
} elseif ($mode === 'expire') { // company name
    $end = date('Y-m-d H:i:s', time() - 3600);
    $db->prepare('UPDATE subscriptions s JOIN companies c ON c.id=s.company_id SET s.ends_at=?, s.trial_end=IF(s.trial_end IS NULL,NULL,?) WHERE c.name=?')->execute([$end, $end, $argv[2]]);
} elseif ($mode === 'company') {
    $st = $db->prepare("SELECT c.id, c.status, s.ends_at, s.status sub_status, (SELECT COUNT(*) FROM clients WHERE company_id=c.id) clients, (SELECT COUNT(*) FROM subscription_payments WHERE company_id=c.id AND status='confirmed') confirmed, (SELECT COUNT(*) FROM subscription_payments WHERE company_id=c.id) payments, DATEDIFF(s.ends_at, NOW()) days FROM companies c JOIN subscriptions s ON s.company_id=c.id WHERE c.name=? ORDER BY c.id DESC LIMIT 1");
    $st->execute([$argv[2]]); echo json_encode($st->fetch()), "\n";
} elseif ($mode === 'stats') {
    echo json_encode(['revenue' => number_format((float)$db->query("SELECT COALESCE(SUM(amount),0) FROM subscription_payments WHERE status='confirmed'")->fetchColumn(), 2, '.', ''), 'companies' => (int)$db->query('SELECT COUNT(*) FROM companies')->fetchColumn(), 'audit' => (int)$db->query('SELECT COUNT(*) FROM admin_audit_log')->fetchColumn()]), "\n";
} elseif ($mode === 'reset') {
    $db->exec("UPDATE platform_plans SET is_active=0 WHERE months NOT IN (1,3,6,12)"); $db->exec("UPDATE platform_plans SET price_som=ELT(FIELD(months,1,3,6,12),100,270,500,900) WHERE months IN (1,3,6,12)");
    $db->exec("REPLACE INTO platform_settings (skey,svalue) VALUES ('trial_days','3'),('grace_days','0'),('notify_days','3'),('payment_instructions','')");
}
