<?php
// Negative-test router: APP_ENV=production, DB still scratch.
$_SERVER['_NEG_MODE'] = 'force_prod';
putenv('E2E_FORCE_PROD=1');
$_ENV['E2E_FORCE_PROD'] = '1';
require __DIR__ . '/_negative_router.php';
