<?php
require __DIR__ . '/../../bin/_e2e_guard.php';
require __DIR__ . '/../../vendor/autoload.php';
$db = App\Core\Database::getInstance();
if (!preg_match('/scratch|test/', (string)$db->query('SELECT DATABASE()')->fetchColumn())) { fwrite(STDERR, "REFUSING\n"); exit(2); }
$db->prepare('INSERT INTO platform_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)')->execute(['support_widget_variant', $argv[1]]);
echo "set to {$argv[1]}\n";
