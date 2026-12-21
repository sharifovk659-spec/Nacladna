<?php
/**
 * DB + uploads backup with checksum and manifest. Cron: php bin/backup.php
 * Env: BACKUP_DIR (default backups/auto), BACKUP_KEEP (default 14). Keep a copy OFF the server (see docs/DR-RUNBOOK.md).
 */
require __DIR__ . '/_backup_lib.php';

$root = dirname(__DIR__);
$dir = App\Services\BackupService::dir();
if (!is_dir($dir) && !mkdir($dir, 0700, true)) { bk_fail("cannot create {$dir}"); }
if (!is_file("{$dir}/.htaccess")) { file_put_contents("{$dir}/.htaccess", "Require all denied\n"); }

$db = (string)($_ENV['DB_DATABASE'] ?? '');
$user = (string)($_ENV['DB_USERNAME'] ?? '');
$pass = (string)($_ENV['DB_PASSWORD'] ?? '');
if ($db === '') { bk_fail('DB_DATABASE is not set'); }

$pdo = bk_pdo($user, $pass, $db);
$before = bk_snapshot($pdo);

$stamp = date('Ymd_His');
$dump = "{$dir}/db-{$stamp}.sql.gz";
$cmd = [bk_binary('MYSQLDUMP_BIN', 'mysqldump'), '--defaults-extra-file=' . bk_option_file($user, $pass),
    '--single-transaction', '--hex-blob', '--triggers', '--no-tablespaces', '--default-character-set=utf8mb4', $db];
$errFile = tempnam(sys_get_temp_dir(), 'bke');
$proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['file', $errFile, 'w']], $pipes);
if (!is_resource($proc)) { bk_fail('mysqldump could not start'); }
$gz = gzopen($dump, 'wb6');
while (!feof($pipes[1])) { $chunk = fread($pipes[1], 1 << 16); if ($chunk !== false && $chunk !== '') { gzwrite($gz, $chunk); } }
fclose($pipes[1]);
gzclose($gz);
$code = proc_close($proc);
$err = trim((string)file_get_contents($errFile));
@unlink($errFile);
if ($code !== 0) { @unlink($dump); bk_fail("mysqldump exit {$code}: {$err}"); }
chmod($dump, 0600);

$after = bk_snapshot($pdo);

// Uploaded files (logos) — the only user data outside the database.
$files = null;
$sources = array_filter(["{$root}/storage/uploads", "{$root}/public/uploads"], 'is_dir');
if ($sources) {
    $tar = "{$dir}/files-{$stamp}.tar";
    $phar = new PharData($tar);
    $added = 0;
    foreach ($sources as $src) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile()) { $phar->addFile($f->getPathname(), str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1))); $added++; }
        }
    }
    if ($added) { $files = ['file' => basename($tar), 'count' => $added, 'sha256' => hash_file('sha256', $tar)]; chmod($tar, 0600); }
}

file_put_contents("{$dir}/db-{$stamp}.json", json_encode([
    'created_at' => date('Y-m-d H:i:s'), 'file' => basename($dump), 'sha256' => hash_file('sha256', $dump),
    'rows' => $before['rows'], 'rows_after' => $after['rows'], 'money' => $before['money'], 'money_after' => $after['money'], 'files' => $files,
], JSON_PRETTY_PRINT));

// Retention: keep the newest N sets.
$keep = max(1, (int)($_ENV['BACKUP_KEEP'] ?? 14));
$manifests = glob("{$dir}/db-*.json");
rsort($manifests);
foreach (array_slice($manifests, $keep) as $old) {
    $s = substr(basename($old, '.json'), 3);
    foreach ([$old, "{$dir}/db-{$s}.sql.gz", "{$dir}/files-{$s}.tar"] as $f) { if (is_file($f)) { unlink($f); } }
}
echo 'OK ' . basename($dump) . ' (' . filesize($dump) . ' bytes, ' . count($before['rows']) . " tables)\n";
