<?php
/**
 * Negative tests for the fail-closed E2E guard. Each case launches a child
 * PHP process with a deliberately wrong env and asserts the guard refused
 * with exit code 2 and a message naming the specific invariant. No writes
 * are performed against nakladna_db.
 */

$guard  = __DIR__ . '/_e2e_guard.php';
$creds  = dirname(__DIR__) . '/.e2e-db-credentials';
if (!is_file($creds)) { fwrite(STDERR, "missing .e2e-db-credentials\n"); exit(3); }

$kv = [];
foreach (file($creds, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
    [$k, $v] = array_map('trim', explode('=', $l, 2));
    $kv[$k] = $v;
}
$goodUser = $kv['DB_USERNAME']; $goodPwd = $kv['DB_PASSWORD'];

function run_guard(array $env): array {
    global $guard;
    // Minimal child env; we do NOT inherit parent's DB_* so the child sees
    // exactly what we set (plus the .e2e-db-credentials auto-fill).
    $base = [
        'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows',
        'PATH'       => getenv('PATH') ?: '',
    ];
    $descriptors = [1 => ['pipe','w'], 2 => ['pipe','w']];
    // If a test case wants to simulate "no .e2e-db-credentials auto-fill",
    // it sets DB_USERNAME explicitly so the guard does not touch it.
    $proc = proc_open('php ' . escapeshellarg($guard), $descriptors, $pipes, null, $env + $base);
    $out  = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return ['code' => proc_close($proc), 'out' => $out];
}

$cases = [
    'A. correct creds (auto-fill from .e2e-db-credentials) → ALLOW (exit 0)' => [
        'env'         => [],
        'expect_code' => 0,
        'expect_text' => null,
    ],
    'B. DB_DATABASE=nakladna_db → REFUSE' => [
        'env'         => ['DB_USERNAME' => $goodUser, 'DB_PASSWORD' => $goodPwd, 'DB_DATABASE' => 'nakladna_db'],
        'expect_code' => 2,
        'expect_text' => 'DB_DATABASE must be "nakladna_e2e_scratch", got "nakladna_db"',
    ],
    'C. DB_DATABASE=nakladna_restore_test → REFUSE' => [
        'env'         => ['DB_USERNAME' => $goodUser, 'DB_PASSWORD' => $goodPwd, 'DB_DATABASE' => 'nakladna_restore_test'],
        'expect_code' => 2,
        'expect_text' => 'got "nakladna_restore_test"',
    ],
    'D. DB_USERNAME=root → REFUSE' => [
        'env'         => ['DB_USERNAME' => 'root', 'DB_PASSWORD' => ''],
        'expect_code' => 2,
        'expect_text' => 'DB_USERNAME must be a dedicated test user',
    ],
    'E. DB_HOST=10.0.0.99 → REFUSE' => [
        'env'         => ['DB_USERNAME' => $goodUser, 'DB_PASSWORD' => $goodPwd, 'DB_HOST' => '10.0.0.99'],
        'expect_code' => 2,
        'expect_text' => 'DB_HOST must be "127.0.0.1"',
    ],
    'F. DB_PORT=3306 → REFUSE' => [
        'env'         => ['DB_USERNAME' => $goodUser, 'DB_PASSWORD' => $goodPwd, 'DB_PORT' => '3306'],
        'expect_code' => 2,
        'expect_text' => 'DB_PORT must be "3308"',
    ],
    'G. wrong password for savfin_e2e → REFUSE (PDO connect)' => [
        'env'         => ['DB_USERNAME' => $goodUser, 'DB_PASSWORD' => 'wrong_pwd_xyz'],
        'expect_code' => 2,
        'expect_text' => 'PDO connect failed',
    ],
];

$allPass = true;
foreach ($cases as $name => $spec) {
    $r = run_guard($spec['env']);
    $codeOk = $r['code'] === $spec['expect_code'];
    $textOk = $spec['expect_text'] === null ? true : (strpos($r['out'], $spec['expect_text']) !== false);
    $pass   = $codeOk && $textOk;
    $allPass = $allPass && $pass;
    echo ($pass ? "PASS  " : "FAIL  ") . $name . " [exit={$r['code']}]\n";
    if (!$pass) {
        echo "  want exit={$spec['expect_code']} text=" . var_export($spec['expect_text'], true) . "\n";
        echo "  got stdout+err: " . trim(substr($r['out'], 0, 400)) . "\n";
    }
}

// Extra: savfin_e2e MariaDB user cannot read nakladna_db (read-only probe).
echo "\n--- MariaDB privilege test (read-only SELECT probe) ---\n";
$pdo = new PDO('mysql:host=127.0.0.1;port=3308;charset=utf8mb4', $goodUser, $goodPwd,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
try {
    $pdo->query('SELECT 1 FROM nakladna_db.invoices LIMIT 1');
    echo "FAIL  savfin_e2e read nakladna_db.invoices (should be denied)\n"; $allPass = false;
} catch (PDOException $e) {
    $m = $e->getMessage();
    if (strpos($m, 'denied') !== false || strpos($m, 'Access denied') !== false) {
        echo "PASS  nakladna_db SELECT denied for savfin_e2e: " . substr($m, 0, 120) . "\n";
    } else {
        echo "FAIL  unexpected error: $m\n"; $allPass = false;
    }
}
try {
    $pdo->query('SELECT 1 FROM nakladna_restore_test.invoices LIMIT 1');
    echo "FAIL  savfin_e2e read nakladna_restore_test (should be denied)\n"; $allPass = false;
} catch (PDOException $e) {
    $m = $e->getMessage();
    if (strpos($m, 'denied') !== false) {
        echo "PASS  nakladna_restore_test SELECT denied: " . substr($m, 0, 120) . "\n";
    } else {
        echo "FAIL  unexpected error: $m\n"; $allPass = false;
    }
}
$cnt = $pdo->query('SELECT COUNT(*) FROM nakladna_e2e_scratch.invoices')->fetchColumn();
echo "PASS  savfin_e2e CAN read scratch.invoices (count=$cnt)\n";

echo ($allPass ? "\nALL FAIL-CLOSED TESTS PASS\n" : "\nFAIL-CLOSED TESTS HAD FAILURES\n");
exit($allPass ? 0 : 1);
