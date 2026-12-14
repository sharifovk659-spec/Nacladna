<?php
/**
 * Migration runner.
 *
 * Contract (Phase 06.5.2):
 *   - Scans `database/migrations/*.sql` ONLY. Subdirectories (e.g.
 *     `scratch_only/`) are deliberately excluded so test-only DDL never
 *     reaches commercial environments.
 *   - Records each applied file in the `migrations` table.
 *   - Refuses to run a migration when a LOWER-numbered migration is still
 *     unapplied (i.e. out of order), unless `--allow-out-of-order` is
 *     passed. This prevents 027 from silently skipping future 019..026.
 *   - When a companion `NNN_*.pre.php` file exists alongside the `.sql`,
 *     the runner require()s it first; the script may throw a RuntimeException
 *     to abort. This is the hook `027` uses to refuse application when
 *     pre-existing `(company_id, idempotency_key)` duplicates would make the
 *     UNIQUE constraint fail.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

// CLI's default variables_order often excludes 'E' so $_ENV is empty of
// process env. Pre-populate from getenv() so an operator can override
// DB_* via the shell without editing .env — then Dotenv::safeLoad respects
// those values (createImmutable never overrides an existing $_ENV key).
foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_CHARSET', 'APP_ENV', 'APP_TIMEZONE'] as $k) {
    $v = getenv($k);
    if ($v !== false && !isset($_ENV[$k])) { $_ENV[$k] = $v; }
}

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Asia/Dushanbe');

$cfg = require dirname(__DIR__) . '/config/database.php';
$dsn = "mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['database']};charset={$cfg['charset']}";

$allowOutOfOrder = in_array('--allow-out-of-order', $argv ?? [], true);

try {
    $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $pdo->exec("CREATE TABLE IF NOT EXISTS `migrations` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `migration` VARCHAR(255) NOT NULL,
        `executed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uq_migration` (`migration`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $migDir = dirname(__DIR__) . '/database/migrations';
    // Only top-level *.sql — subdirectories (scratch_only/) are excluded.
    $files  = glob($migDir . '/*.sql') ?: [];
    sort($files);

    $executed = $pdo->query("SELECT migration FROM migrations")->fetchAll(PDO::FETCH_COLUMN);
    $executedSet = array_flip($executed);

    // --- Out-of-order safety check ---
    // For every unapplied file, assert no applied file has a HIGHER prefix.
    $appliedMax = 0;
    foreach ($executed as $e) {
        $n = (int)substr(basename($e), 0, 3);
        if ($n > $appliedMax) $appliedMax = $n;
    }
    foreach ($files as $file) {
        $name = basename($file);
        if (isset($executedSet[$name])) continue;
        $num = (int)substr($name, 0, 3);
        if ($num > 0 && $num < $appliedMax && !$allowOutOfOrder) {
            fwrite(STDERR,
                "REFUSE: out-of-order migration detected.\n" .
                "  highest-applied = {$appliedMax}, this file = {$num} ({$name}).\n" .
                "  Add missing lower-numbered migrations first, or pass --allow-out-of-order\n" .
                "  explicitly if you have reviewed the dependency chain.\n"
            );
            exit(3);
        }
    }

    foreach ($files as $file) {
        $name = basename($file);
        if (isset($executedSet[$name])) {
            echo "  SKIP  {$name}\n";
            continue;
        }

        // Optional pre-check hook: NNN_*.pre.php next to the SQL file.
        $pre = preg_replace('/\.sql$/', '.pre.php', $file);
        if ($pre && is_file($pre)) {
            // The pre-script receives $pdo in scope; it throws to abort.
            (static function (PDO $pdo, string $name) use ($pre) {
                require $pre;
            })($pdo, $name);
            echo "  PRE   {$name}\n";
        }

        $sql = file_get_contents($file);
        $pdo->exec($sql);
        $st = $pdo->prepare("INSERT INTO migrations (migration) VALUES (?)");
        $st->execute([$name]);
        echo "  OK    {$name}\n";
    }

    echo "\nMigrations complete.\n";
} catch (RuntimeException $e) {
    // Pre-check failure — clean, non-stack error.
    fwrite(STDERR, "MIGRATION PRE-CHECK FAILED: " . $e->getMessage() . "\n");
    exit(2);
} catch (PDOException $e) {
    fwrite(STDERR, "ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
