<?php
// Negative-test router: APP_ENV=local but APP_TEST_MODE deliberately unset.
$_SERVER['_NEG_MODE'] = 'no_testmode';
putenv('E2E_NO_TESTMODE=1');
$_ENV['E2E_NO_TESTMODE'] = '1';
require __DIR__ . '/_negative_router.php';
