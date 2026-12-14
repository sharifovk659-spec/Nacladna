<?php
// Scratch-only helper: seed/overwrite a company_users row for an existing user.
// Usage: php tools/browser/_seed_member.php <user_id> <company_id> <role>
require __DIR__ . '/../../bin/_e2e_guard.php';

$userId    = (int)($argv[1] ?? 0);
$companyId = (int)($argv[2] ?? 0);
$role      = (string)($argv[3] ?? 'cashier');
if ($userId <= 0 || $companyId <= 0) {
    fwrite(STDERR, "usage: _seed_member.php <user_id> <company_id> <role>\n");
    exit(2);
}

$pwd = trim(explode('=', file(__DIR__ . '/../../.e2e-db-credentials')[1])[1]);
$db  = new PDO('mysql:host=127.0.0.1;port=3308;dbname=nakladna_e2e_scratch', 'savfin_e2e', $pwd,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$db->prepare("UPDATE company_users SET status='disabled' WHERE user_id=? AND company_id<>?")
   ->execute([$userId, $companyId]);

$exists = $db->prepare("SELECT id FROM company_users WHERE company_id=? AND user_id=?");
$exists->execute([$companyId, $userId]);
$row = $exists->fetch();
if ($row) {
    $db->prepare("UPDATE company_users SET role=?, status='active' WHERE id=?")
       ->execute([$role, (int)$row['id']]);
} else {
    $db->prepare("INSERT INTO company_users (company_id, user_id, role, status, created_at) VALUES (?,?,?, 'active', NOW())")
       ->execute([$companyId, $userId, $role]);
}
echo "seeded user=$userId company=$companyId role=$role\n";
