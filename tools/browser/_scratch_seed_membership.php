<?php
// Scratch-only endpoint for the session_verify_final.js test runner:
// create a second (switchable) and a third (forbidden) company, membership
// only in the first two. Guarded by _e2e_guard.php (already loaded).
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405); echo '{"error":"method"}'; return;
}
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403); echo '{"error":"forbidden"}'; return;
}

$userId = (int)($_POST['user_id'] ?? 0);
if ($userId <= 0) { http_response_code(400); echo '{"error":"user_id"}'; return; }

$pwd = trim(explode('=', file(__DIR__ . '/../../.e2e-db-credentials')[1])[1]);
$pdo = new PDO('mysql:host=127.0.0.1;port=3308;dbname=nakladna_e2e_scratch;charset=utf8mb4',
    'savfin_e2e', $pwd, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$second = null;
$forbidden = null;

if (($_POST['create_second'] ?? '') === '1') {
    $pdo->prepare("INSERT INTO companies (name, status, created_at) VALUES (?, 'active', NOW())")
        ->execute(['Switch-Second ' . bin2hex(random_bytes(3))]);
    $second = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO company_users (company_id, user_id, role, status, created_at) VALUES (?,?,'owner','active',NOW())")
        ->execute([$second, $userId]);
}

if (($_POST['create_forbidden'] ?? '') === '1') {
    $pdo->prepare("INSERT INTO companies (name, status, created_at) VALUES (?, 'active', NOW())")
        ->execute(['Switch-Forbidden ' . bin2hex(random_bytes(3))]);
    $forbidden = (int)$pdo->lastInsertId();
    // Deliberately NO company_users row for this user.
}

header('Content-Type: application/json');
echo json_encode([
    'ok' => true,
    'user_id' => $userId,
    'second_company_id' => $second,
    'forbidden_company_id' => $forbidden,
]);
