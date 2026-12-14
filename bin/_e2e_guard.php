<?php
/**
 * Fail-closed E2E environment guard.
 *
 * Every test entrypoint (scratch-router, concurrency binary, PHPUnit via
 * phpunit.xml bootstrap, smoke script run with E2E_MODE=1) must require this
 * file *before* loading the application.
 *
 * It refuses to let the process continue unless:
 *   1. APP_TEST_MODE === '1'           (explicit opt-in)
 *   2. DB_DATABASE === 'nakladna_e2e_scratch'
 *   3. DB_HOST     === '127.0.0.1'
 *   4. DB_PORT     === '3308'
 *   5. DB_USERNAME !== 'root'           (dedicated test user only)
 *   6. After PDO connect, SELECT DATABASE() returns exactly 'nakladna_e2e_scratch'
 *
 * Failure at any step → PHP_INT_MAX-safe exit(2) with a visible message.
 */

const E2E_EXPECTED_DB      = 'nakladna_e2e_scratch';
const E2E_EXPECTED_HOST    = '127.0.0.1';
const E2E_EXPECTED_PORT    = '3308';
const E2E_FORBIDDEN_DB_RE  = '/^(nakladna_db|nakladna_restore_test|information_schema|mysql|performance_schema|sys)$/';
const E2E_FORBIDDEN_USER   = 'root';

/**
 * Hard refusal. Writes to STDERR when CLI, otherwise emits a 500 and logs.
 * Always exit(2) so a run cannot silently proceed.
 */
function e2e_refuse(string $reason): void {
    $line = "[E2E GUARD] REFUSING TO START :: $reason";
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $line . "\n");
    } else {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo $line;
    }
    exit(2);
}

// STEP 1: pull the shell env FIRST (Windows CLI often has an empty $_ENV
// when 'E' is not in variables_order). This must happen BEFORE the
// credentials file is read, so a hostile DB_USERNAME=root in the child's
// env cannot be silently overwritten by the credentials file.
foreach (['DB_DATABASE','DB_HOST','DB_PORT','DB_USERNAME','DB_PASSWORD','APP_TEST_MODE'] as $k) {
    $v = getenv($k);
    if ($v !== false && $v !== '') { $_ENV[$k] = $v; }
}

// STEP 2: only fill from .e2e-db-credentials what the shell did NOT set.
$credsFile = dirname(__DIR__) . '/.e2e-db-credentials';
if (is_file($credsFile)) {
    foreach (file($credsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (strpos($line, '=') === false) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        if ($k === '' || $v === '') continue;
        if (!isset($_ENV[$k]) || $_ENV[$k] === '') {
            $_ENV[$k] = $v;
            putenv("$k=$v");
        }
    }
}

// Reject any wrong value before normalising.
if (isset($_ENV['DB_DATABASE']) && $_ENV['DB_DATABASE'] !== '' && $_ENV['DB_DATABASE'] !== E2E_EXPECTED_DB) {
    e2e_refuse('DB_DATABASE must be "' . E2E_EXPECTED_DB . '", got "' . $_ENV['DB_DATABASE'] . '"');
}
if (isset($_ENV['DB_HOST']) && $_ENV['DB_HOST'] !== '' && $_ENV['DB_HOST'] !== E2E_EXPECTED_HOST) {
    e2e_refuse('DB_HOST must be "' . E2E_EXPECTED_HOST . '", got "' . $_ENV['DB_HOST'] . '"');
}
if (isset($_ENV['DB_PORT']) && (string)$_ENV['DB_PORT'] !== '' && (string)$_ENV['DB_PORT'] !== E2E_EXPECTED_PORT) {
    e2e_refuse('DB_PORT must be "' . E2E_EXPECTED_PORT . '", got "' . $_ENV['DB_PORT'] . '"');
}

// Fill safe defaults where unset.
$_ENV['APP_TEST_MODE'] = '1';
if (($_ENV['DB_DATABASE'] ?? '') === '') $_ENV['DB_DATABASE'] = E2E_EXPECTED_DB;
if (($_ENV['DB_HOST']     ?? '') === '') $_ENV['DB_HOST']     = E2E_EXPECTED_HOST;
if (((string)($_ENV['DB_PORT'] ?? '')) === '') $_ENV['DB_PORT'] = E2E_EXPECTED_PORT;
putenv('APP_TEST_MODE=1');
putenv('DB_DATABASE=' . $_ENV['DB_DATABASE']);
putenv('DB_HOST='    . $_ENV['DB_HOST']);
putenv('DB_PORT='    . $_ENV['DB_PORT']);

// 1-5: pre-connect sanity checks (post-normalisation; wrong values were
// already rejected above).
if (($_ENV['APP_TEST_MODE'] ?? '') !== '1') {
    e2e_refuse('APP_TEST_MODE must be "1"');
}
if (($_ENV['DB_DATABASE'] ?? '') !== E2E_EXPECTED_DB) {
    e2e_refuse('DB_DATABASE must be "' . E2E_EXPECTED_DB . '", got "' . ($_ENV['DB_DATABASE'] ?? '') . '"');
}
if (preg_match(E2E_FORBIDDEN_DB_RE, (string)($_ENV['DB_DATABASE'] ?? ''))) {
    e2e_refuse('DB_DATABASE is a forbidden database name');
}
if (($_ENV['DB_HOST'] ?? '') !== E2E_EXPECTED_HOST) {
    e2e_refuse('DB_HOST must be "' . E2E_EXPECTED_HOST . '"');
}
if (((string)($_ENV['DB_PORT'] ?? '')) !== E2E_EXPECTED_PORT) {
    e2e_refuse('DB_PORT must be "' . E2E_EXPECTED_PORT . '"');
}
if (($_ENV['DB_USERNAME'] ?? '') === E2E_FORBIDDEN_USER
    || ($_ENV['DB_USERNAME'] ?? '') === '') {
    e2e_refuse('DB_USERNAME must be a dedicated test user, not "' . E2E_FORBIDDEN_USER . '" or empty');
}

// 6: post-connect verification. Open a bare PDO and ask MariaDB who we are.
try {
    $probe = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $_ENV['DB_HOST'], $_ENV['DB_PORT'], $_ENV['DB_DATABASE']),
        $_ENV['DB_USERNAME'] ?? '',
        $_ENV['DB_PASSWORD'] ?? '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (\Throwable $e) {
    e2e_refuse('PDO connect failed: ' . $e->getMessage());
}
$actualDb   = (string)$probe->query('SELECT DATABASE()')->fetchColumn();
$actualUser = (string)$probe->query('SELECT CURRENT_USER()')->fetchColumn();
if ($actualDb !== E2E_EXPECTED_DB) {
    e2e_refuse("post-connect SELECT DATABASE()='$actualDb', expected '" . E2E_EXPECTED_DB . "'");
}
if (strpos($actualUser, 'savfin_e2e@') !== 0) {
    e2e_refuse("post-connect CURRENT_USER()='$actualUser', must start with 'savfin_e2e@'");
}

// Put credentials into the process env so Dotenv::safeLoad() in
// public/index.php cannot overwrite them from .env (safeLoad respects
// existing shell env + putenv values). Without this the app's own PDO
// could connect as root even though the guard's probe PDO used savfin_e2e.
putenv('DB_USERNAME=' . ($_ENV['DB_USERNAME'] ?? ''));
putenv('DB_PASSWORD=' . ($_ENV['DB_PASSWORD'] ?? ''));

// Default the HTTP base URL to the isolated 8001 server unless a smoke
// script's caller explicitly set APP_URL (e.g. to the scratch-router port).
if (($_ENV['APP_URL'] ?? '') === '') {
    $_ENV['APP_URL'] = 'http://localhost:8001';
    putenv('APP_URL=http://localhost:8001');
}
// Hard refusal: if APP_URL was supplied and points to anything other than
// a local address, the smoke run would hit a non-test environment.
if (!preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?/?$#', rtrim($_ENV['APP_URL'], '/') . '/')) {
    e2e_refuse('APP_URL must be a localhost/127.0.0.1 URL in test mode, got "' . $_ENV['APP_URL'] . '"');
}

// Expose for downstream code.
$GLOBALS['E2E_GUARD_PASSED']     = true;
$GLOBALS['E2E_GUARD_DB_NAME']    = $actualDb;
$GLOBALS['E2E_GUARD_DB_USER']    = $actualUser;
$GLOBALS['E2E_GUARD_VERIFIED_AT'] = date('c');

/**
 * Post-boot assertion. A test entrypoint calls this AFTER booting the app
 * (i.e. after Database::getInstance() has opened its own PDO). It asserts
 * that *the application's* connection — not just the guard's probe — went
 * to scratch as savfin_e2e. Exit(2) with a visible message on mismatch.
 */
function e2e_assert_app_conn(\PDO $pdo): void
{
    $db   = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $user = (string)$pdo->query('SELECT CURRENT_USER()')->fetchColumn();
    if ($db !== E2E_EXPECTED_DB) {
        e2e_refuse("app PDO SELECT DATABASE()='$db', expected '" . E2E_EXPECTED_DB . "'");
    }
    if (strpos($user, 'savfin_e2e@') !== 0) {
        e2e_refuse("app PDO CURRENT_USER()='$user', must start with 'savfin_e2e@'");
    }
    $GLOBALS['E2E_APP_CONN_VERIFIED'] = ['db' => $db, 'user' => $user];
}
