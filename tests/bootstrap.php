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
