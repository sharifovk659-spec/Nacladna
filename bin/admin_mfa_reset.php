<?php
/** Break-glass for a lost authenticator: php bin/admin_mfa_reset.php <username>. Audited; the admin re-enrols at next login. */
require dirname(__DIR__) . '/vendor/autoload.php';
// Shell variables win over .env (CLI often has an empty $_ENV), so a run can be pointed at another database.
foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $k) { if (getenv($k) !== false) { $_ENV[$k] = getenv($k); } }
foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $k) { $v = getenv($k); if ($v !== false) { $_ENV[$k] = $v; } }
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$username = $argv[1] ?? '';
if ($username === '') { fwrite(STDERR, "usage: php bin/admin_mfa_reset.php <username>\n"); exit(1); }
if (!App\Services\MfaService::reset($username)) { fwrite(STDERR, "No MFA configured for this admin.\n"); exit(1); }
App\Core\Database::getInstance()->prepare("INSERT INTO admin_audit_log (admin_username, admin_role, action, details) VALUES ('server-cli', 'superadmin', 'mfa_reset', ?)")
    ->execute([json_encode(['username' => $username])]);
echo "MFA reset for {$username}.\n";
