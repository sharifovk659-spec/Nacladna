<?php

namespace App\Services;

class TelegramAuth
{
    private string $botToken;

    public function __construct(string $botToken)
    {
        $this->botToken = $botToken;
    }

    /**
     * Parse and verify Telegram WebApp initData.
     * Returns user data array or throws on failure.
     */
    public function verify(string $initData): array
    {
        if (empty($initData)) {
            throw new \InvalidArgumentException('initData is empty');
        }

        parse_str($initData, $params);

        $hash = $params['hash'] ?? '';
        if (empty($hash)) {
            throw new \InvalidArgumentException('Hash missing in initData');
        }
        unset($params['hash']);

        // Build data-check-string
        ksort($params);
        $checkString = implode("\n", array_map(
            fn($k, $v) => "{$k}={$v}",
            array_keys($params),
            array_values($params)
        ));

        $secretKey = hash_hmac('sha256', $this->botToken, 'WebAppData', true);
        $expected  = hash_hmac('sha256', $checkString, $secretKey);

        if (!hash_equals($expected, $hash)) {
            throw new \RuntimeException('Invalid Telegram signature');
        }

        // Check freshness (10 minutes)
        $authDate = (int)($params['auth_date'] ?? 0);
        $maxAge   = (int)($_ENV['TELEGRAM_INITDATA_MAX_AGE'] ?? 600);
        if ($authDate < time() - $maxAge) {
            throw new \RuntimeException('initData expired');
        }

        // Replay-prevention: the (hash, auth_date) pair can be presented
        // only once per $maxAge window. Honest clients regenerate initData
        // on each session. A stolen payload cannot be reused.
        if (!$this->markNonce($hash, $maxAge)) {
            throw new \RuntimeException('initData replay');
        }

        $user = json_decode($params['user'] ?? '{}', true);
        if (empty($user['id'])) {
            throw new \RuntimeException('User data missing');
        }

        return $user;
    }

    /**
     * TEST-ONLY: clear the nonce store so a deterministic initData can be
     * verified twice. Honoured only when APP_TEST_MODE=1.
     */
    public static function resetNoncesForTests(): void
    {
        if (($_ENV['APP_TEST_MODE'] ?? '') !== '1') return;
        $dir = dirname(__DIR__, 2) . '/storage/cache/tg_nonces';
        if (!is_dir($dir)) return;
        foreach (glob($dir . '/*.log') ?: [] as $f) { @unlink($f); }
    }

    /**
     * Record the initData hash as used. Returns false if the hash was
     * recorded within the retention window (replay).
     */
    private function markNonce(string $hash, int $retention): bool
    {
        $dir  = dirname(__DIR__, 2) . '/storage/cache/tg_nonces';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $file = $dir . '/' . substr(hash('sha256', $hash), 0, 2) . '.log';
        $fh   = fopen($file, 'c+');
        if (!$fh) return true; // cannot store → allow to avoid self-DoS
        if (!flock($fh, LOCK_EX)) { fclose($fh); return true; }
        try {
            $now  = time();
            $seen = [];
            rewind($fh);
            while (($line = fgets($fh)) !== false) {
                $p = explode(':', trim($line), 2);
                if (count($p) !== 2) continue;
                $ts = (int)$p[1];
                if ($ts < $now - $retention) continue;
                $seen[$p[0]] = $ts;
            }
            if (isset($seen[$hash])) return false;
            $seen[$hash] = $now;
            ftruncate($fh, 0);
            rewind($fh);
            foreach ($seen as $h => $ts) { fwrite($fh, $h . ':' . $ts . "\n"); }
            fflush($fh);
            return true;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
}
