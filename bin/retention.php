<?php
/**
 * PHASE 15 — data retention (run daily by cron): website leads older than 12 months are erased,
 * as promised on /site privacy page. Financial records are never touched.
 *
 * Usage: php bin/retention.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('ROOT_DIR', dirname(__DIR__));
require ROOT_DIR . '/vendor/autoload.php';
// Shell variables win over .env (CLI often has an empty $_ENV), so a run can be pointed at another database.
foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $k) { if (getenv($k) !== false) { $_ENV[$k] = getenv($k); } }
Dotenv\Dotenv::createImmutable(ROOT_DIR)->safeLoad();

echo 'leads erased: ' . App\Services\LeadService::purgeExpired() . "\n";
