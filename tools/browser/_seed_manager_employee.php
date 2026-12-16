<?php
// Scratch-only helper for Phase 08.4 E2E: ensures a MANAGER-role employee
// exists in the given company (manager lacks reports.profit.view per
// migration 037, used to verify the profit report is RBAC-gated).
// Usage: php tools/browser/_seed_manager_employee.php <companyNameExact>
// Prints the manager's telegram_id on success (for mock-login).
require __DIR__ . '/../../bin/_e2e_guard.php';

$companyName = (string)($argv[1] ?? '');
if ($companyName === '') { fwrite(STDERR, "usage: _seed_manager_employee.php <companyNameExact>\n"); exit(2); }

$pwd = trim(explode('=', file(__DIR__ . '/../../.e2e-db-credentials')[1])[1]);
$db  = new PDO('mysql:host=127.0.0.1;port=3308;dbname=nakladna_e2e_scratch', 'savfin_e2e', $pwd,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$st = $db->prepare('SELECT id FROM companies WHERE name = ? ORDER BY id DESC LIMIT 1');
$st->execute([$companyName]);
$companyId = (int)$st->fetchColumn();
if ($companyId <= 0) { fwrite(STDERR, "company not found: {$companyName}\n"); exit(3); }

$tg = 800000000 + random_int(1, 90000000);
$db->prepare("INSERT INTO users (telegram_id, first_name, status, created_at, updated_at) VALUES (?, 'Manager-E2E', 'active', NOW(), NOW())")
   ->execute([$tg]);
$userId = (int)$db->lastInsertId();

$db->prepare("INSERT INTO company_users (company_id, user_id, role, status, created_at) VALUES (?,?,'manager','active',NOW())")
   ->execute([$companyId, $userId]);

echo $tg;
