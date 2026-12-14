<?php
// Scratch-only helper for Phase 07.5 E2E: ensures a SECOND active employee
// exists in the given company so the cash-refund confirmer dropdown is
// non-empty. Creates a synthetic user if none is free to reuse.
// Usage: php tools/browser/_seed_second_employee.php <companyId>
// Prints the second user's id on success.
require __DIR__ . '/../../bin/_e2e_guard.php';

$companyId = (int)($argv[1] ?? 0);
if ($companyId <= 0) { fwrite(STDERR, "usage: _seed_second_employee.php <companyId>\n"); exit(2); }

$pwd = trim(explode('=', file(__DIR__ . '/../../.e2e-db-credentials')[1])[1]);
$db  = new PDO('mysql:host=127.0.0.1;port=3308;dbname=nakladna_e2e_scratch', 'savfin_e2e', $pwd,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$mockUserId = (int)$db->query("SELECT id FROM users WHERE telegram_id = 100000001 LIMIT 1")->fetchColumn();

// Reuse any existing user other than the mock session user.
$candidate = (int)$db->query("SELECT id FROM users WHERE id <> {$mockUserId} ORDER BY id LIMIT 1")->fetchColumn();
if ($candidate <= 0) {
    $tg = 900000000 + random_int(1, 90000000);
    $db->prepare("INSERT INTO users (telegram_id, first_name, status, created_at, updated_at) VALUES (?, 'Confirmer-E2E', 'active', NOW(), NOW())")
       ->execute([$tg]);
    $candidate = (int)$db->lastInsertId();
}

$exists = $db->prepare("SELECT id FROM company_users WHERE company_id=? AND user_id=?");
$exists->execute([$companyId, $candidate]);
$row = $exists->fetch();
if ($row) {
    $db->prepare("UPDATE company_users SET role='admin', status='active' WHERE id=?")->execute([(int)$row['id']]);
} else {
    $db->prepare("INSERT INTO company_users (company_id, user_id, role, status, created_at) VALUES (?,?,'admin','active',NOW())")
       ->execute([$companyId, $candidate]);
}
echo $candidate;
