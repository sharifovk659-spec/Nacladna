<?php
/**
 * PHPUnit bootstrap for SAVFIN tests.
 *
 * Fail-closed: refuses to start if the environment is not the dedicated
 * scratch DB running as the dedicated test user. See bin/_e2e_guard.php
 * for the invariants.
 */

require __DIR__ . '/../bin/_e2e_guard.php';
require __DIR__ . '/../vendor/autoload.php';

// Ensure every test runs against the already-verified scratch connection.
\App\Core\Database::reset();
$pdo = \App\Core\Database::getInstance();
e2e_assert_app_conn($pdo);

// Fixture for an empty database (CI): several integration tests attribute documents to "the first user".
if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
    $pdo->exec("INSERT INTO users (telegram_id, first_name) VALUES (100000001, 'CI Fixture')");
}
