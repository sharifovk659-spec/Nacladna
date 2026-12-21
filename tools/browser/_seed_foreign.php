<?php
// Scratch-only: ids that belong to a company OTHER than the one named in argv[1] (for the tenant-isolation sweep).
require __DIR__ . '/../../bin/_e2e_guard.php';
require __DIR__ . '/../../vendor/autoload.php';
foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $k) { $_ENV[$k] = getenv($k) ?: ($_ENV[$k] ?? ''); }
$db = App\Core\Database::getInstance();
if (!preg_match('/scratch|test/', (string)$db->query('SELECT DATABASE()')->fetchColumn())) { fwrite(STDERR, "REFUSING\n"); exit(2); }
$st = $db->prepare('SELECT id FROM companies WHERE name = ? ORDER BY id DESC LIMIT 1');
$st->execute([$argv[1]]);
$mine = (int)$st->fetchColumn();
$out = [];
foreach (['clients', 'products', 'categories', 'warehouses', 'suppliers', 'purchases', 'inventory_sessions', 'invoices', 'expenses', 'sales_agents', 'agent_routes', 'agent_visits', 'agent_orders', 'returns', 'support_tickets', 'company_users'] as $table) {
    try {
        $q = $db->prepare("SELECT * FROM {$table} WHERE company_id <> ? ORDER BY id DESC LIMIT 1");
        $q->execute([$mine]);
        $out[$table] = $q->fetch() ?: null;
    } catch (\PDOException $e) {
        $out[$table] = null;
    }
}
echo json_encode($out, JSON_UNESCAPED_UNICODE), "\n";
