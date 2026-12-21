<?php
// Scratch-only query helper for the support E2E (fail-closed guard).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
foreach (['APP_TEST_MODE' => '1', 'DB_DATABASE' => 'nakladna_e2e_scratch', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3308'] as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $v; }
require __DIR__ . '/../../bin/_e2e_guard.php';
$pdo = new PDO('mysql:host=127.0.0.1;port=3308;dbname=nakladna_e2e_scratch;charset=utf8mb4', $_ENV['DB_USERNAME'], $_ENV['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$st = $pdo->query($argv[1]);
echo json_encode($st->columnCount() ? $st->fetchAll(PDO::FETCH_ASSOC) : ['rows' => $st->rowCount()], JSON_UNESCAPED_UNICODE);
