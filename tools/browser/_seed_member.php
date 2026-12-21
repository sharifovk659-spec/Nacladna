<?php
// Scratch-only: helpers for phase16_full_verify.js — add a member with a role, or read money facts of a company.
require __DIR__ . '/../../bin/_e2e_guard.php';
require __DIR__ . '/../../vendor/autoload.php';
foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $k) { $_ENV[$k] = getenv($k) ?: ($_ENV[$k] ?? ''); }
$db = App\Core\Database::getInstance();
if (!preg_match('/scratch|test/', (string)$db->query('SELECT DATABASE()')->fetchColumn())) { fwrite(STDERR, "REFUSING\n"); exit(2); }
$st = $db->prepare('SELECT id FROM companies WHERE name = ? ORDER BY id DESC LIMIT 1');
$st->execute([$argv[2]]);
$co = (int)$st->fetchColumn();
if ($argv[1] === 'member') { // company tg_id role
    $u = $db->prepare('SELECT id FROM users WHERE telegram_id = ?');
    $u->execute([$argv[3]]);
    $uid = (int)$u->fetchColumn();
    $db->prepare("INSERT INTO company_users (company_id, user_id, role, status) VALUES (?,?,?,'active')")->execute([$co, $uid, $argv[4]]);
    App\Models\Permission::syncSession($uid, $co);
    echo "ok\n";
} elseif ($argv[1] === 'money') { // company
    $one = static function (string $sql) use ($db, $co) { $q = $db->prepare($sql); $q->execute([$co]); return $q->fetch(PDO::FETCH_ASSOC); };
    echo json_encode([
        'invoices' => $one('SELECT COUNT(*) n, COALESCE(SUM(total),0) total, COALESCE(SUM(paid_amount),0) paid, COALESCE(SUM(debt_amount),0) debt FROM invoices WHERE company_id = ? AND deleted_at IS NULL'),
        'payments' => $one('SELECT COUNT(*) n, COALESCE(SUM(amount),0) amount FROM payments WHERE company_id = ?'),
        'expenses' => $one('SELECT COUNT(*) n, COALESCE(SUM(amount),0) amount FROM expenses WHERE company_id = ?'),
        'stock' => $one('SELECT COALESCE(SUM(stock_quantity),0) qty FROM products WHERE company_id = ?'),
    ]), "\n";
}
