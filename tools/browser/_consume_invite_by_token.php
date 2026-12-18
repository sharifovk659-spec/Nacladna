<?php
// Scratch-only helper for Phase 09.1 E2E: consumes a real employee_invites
// row (created via the UI, e.g. /agents/create) for a brand-new synthetic
// user, exactly as App\Models\EmployeeInvite::consume() would on a real
// Telegram join — just without needing a signed Telegram initData payload.
// Usage: php tools/browser/_consume_invite_by_token.php <token>
// Prints the new user's telegram_id on success (for mock-login).
require __DIR__ . '/../../bin/_e2e_guard.php';

$token = (string)($argv[1] ?? '');
if ($token === '') { fwrite(STDERR, "usage: _consume_invite_by_token.php <token>\n"); exit(2); }

$pwd = trim(explode('=', file(__DIR__ . '/../../.e2e-db-credentials')[1])[1]);
$db  = new PDO('mysql:host=127.0.0.1;port=3308;dbname=nakladna_e2e_scratch', 'savfin_e2e', $pwd,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$hash = hash('sha256', $token);
$st = $db->prepare(
    "SELECT * FROM employee_invites WHERE token_hash = ? AND status = 'pending' AND expires_at > NOW() LIMIT 1"
);
$st->execute([$hash]);
$invite = $st->fetch(PDO::FETCH_ASSOC);
if (!$invite) { fwrite(STDERR, "invite not found/expired: {$token}\n"); exit(3); }

$tg = 700000000 + random_int(1, 90000000);
$db->prepare("INSERT INTO users (telegram_id, first_name, status, created_at, updated_at) VALUES (?, 'Agent-E2E', 'active', NOW(), NOW())")
   ->execute([$tg]);
$userId = (int)$db->lastInsertId();

$db->prepare("INSERT INTO company_users (company_id, user_id, display_name, role, status, created_at) VALUES (?,?,?,?,'active',NOW())")
   ->execute([(int)$invite['company_id'], $userId, $invite['display_name'], $invite['role']]);

$db->prepare("UPDATE employee_invites SET status = 'used', used_at = NOW(), used_by_user_id = ? WHERE id = ?")
   ->execute([$userId, (int)$invite['id']]);

echo $tg;
