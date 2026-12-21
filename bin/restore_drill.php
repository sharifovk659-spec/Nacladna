<?php
/**
 * Proves the newest backup restores: verifies the checksum, loads it into a throw-away database, compares row counts and
 * money totals with the manifest, drops the database. The source database is never touched.
 * Env: DRILL_DB_USERNAME / DRILL_DB_PASSWORD (needs CREATE/DROP on DRILL_DB), DRILL_DB (default nakladna_dr_drill).
 */
require __DIR__ . '/_backup_lib.php';

$started = microtime(true);
$dir = App\Services\BackupService::dir();
$manifests = glob("{$dir}/db-*.json");
if (!$manifests) { bk_fail('no backups found'); }
rsort($manifests);
$m = json_decode((string)file_get_contents($manifests[0]), true);
$dump = "{$dir}/" . basename($m['file']);

$target = (string)($_ENV['DRILL_DB'] ?? 'nakladna_dr_drill');
if (!preg_match('/^[a-z0-9_]*drill[a-z0-9_]*$/', $target) || $target === ($_ENV['DB_DATABASE'] ?? '')) { bk_fail('DRILL_DB must be a separate database with "drill" in its name'); }
$user = (string)($_ENV['DRILL_DB_USERNAME'] ?? $_ENV['DB_USERNAME'] ?? '');
$pass = (string)($_ENV['DRILL_DB_PASSWORD'] ?? $_ENV['DB_PASSWORD'] ?? '');

$problems = [];
$tables = 0;
if (!is_file($dump) || !hash_equals($m['sha256'], hash_file('sha256', $dump))) {
    $problems[] = 'checksum mismatch';
} else {
    $server = bk_pdo($user, $pass);
    $server->exec("DROP DATABASE IF EXISTS `{$target}`");
    $server->exec("CREATE DATABASE `{$target}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    try {
        $sql = tempnam(sys_get_temp_dir(), 'drill');
        $in = gzopen($dump, 'rb');
        $out = fopen($sql, 'wb');
        while (!gzeof($in)) { fwrite($out, gzread($in, 1 << 16)); }
        gzclose($in);
        fclose($out);
        $errFile = tempnam(sys_get_temp_dir(), 'drle');
        $proc = proc_open([bk_binary('MYSQL_BIN', 'mysql'), '--defaults-extra-file=' . bk_option_file($user, $pass), '--default-character-set=utf8mb4', $target],
            [0 => ['file', $sql, 'r'], 2 => ['file', $errFile, 'w']], $pipes);
        $code = is_resource($proc) ? proc_close($proc) : 1;
        @unlink($sql);
        if ($code !== 0) { $problems[] = 'restore failed: ' . trim((string)file_get_contents($errFile)); }
        @unlink($errFile);
        if (!$problems) {
            $got = bk_snapshot(bk_pdo($user, $pass, $target));
            // Writes during the dump are allowed for: the restored value must lie between the before/after snapshots.
            foreach (['rows' => $m['rows'], 'money' => $m['money']] as $key => $expected) {
                foreach ($expected as $name => $before) {
                    $after = $m["{$key}_after"][$name] ?? $before;
                    $value = $got[$key][$name] ?? null;
                    if ($value === null || (float)$value < min((float)$before, (float)$after) - 0.001 || (float)$value > max((float)$before, (float)$after) + 0.001) {
                        $problems[] = "{$name}: expected {$before}, restored " . var_export($value, true);
                    }
                }
            }
            $tables = count($got['rows']);
        }
    } finally {
        $server->exec("DROP DATABASE IF EXISTS `{$target}`");
    }
}

$result = ['ok' => !$problems, 'finished_at' => date('Y-m-d H:i:s'), 'file' => basename($dump), 'seconds' => round(microtime(true) - $started, 1),
    'tables' => $tables, 'problems' => $problems];
file_put_contents("{$dir}/last-drill.json", json_encode($result, JSON_PRETTY_PRINT));
echo json_encode($result), "\n";
exit($problems ? 1 : 0);
