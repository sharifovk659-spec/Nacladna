<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/_e2e_guard.php';
$lines = file(__DIR__ . '/../.e2e-db-credentials', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$env = [];
foreach ($lines as $l) { if (strpos($l,'=')!==false) { [$k,$v]=explode('=',$l,2); $env[trim($k)]=trim($v); } }
$pdo = new PDO('mysql:host=127.0.0.1;port=3308;dbname=nakladna_e2e_scratch;charset=utf8mb4', $env['DB_USERNAME'] ?? 'savfin_e2e', $env['DB_PASSWORD'] ?? '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach (['invoices','invoice_items','payments','products','clients','activity_log'] as $t) {
    echo "=== $t ===\n";
    try {
        foreach ($pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            echo sprintf("%-28s %-28s null=%s default=%s key=%s\n",
                $c['Field'], $c['Type'], $c['Null'], (string)$c['Default'], $c['Key']);
        }
    } catch (Throwable $e) { echo "  (missing: {$e->getMessage()})\n"; }
}
echo "=== invoices indexes ===\n";
foreach ($pdo->query("SHOW INDEX FROM invoices")->fetchAll(PDO::FETCH_ASSOC) as $i) {
    echo "  {$i['Key_name']} / {$i['Column_name']} unique=" . ($i['Non_unique'] ? '0' : '1') . "\n";
}
