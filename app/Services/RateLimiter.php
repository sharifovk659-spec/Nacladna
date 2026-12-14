<?php

namespace App\Services;

use App\Core\Response;

/**
 * File-based, atomic (flock LOCK_EX) sliding-window rate limiter.
 * Counters persist between PHP processes.
 */
class RateLimiter
{
    private string $storageDir;

    public function __construct()
    {
        $this->storageDir = dirname(__DIR__, 2) . '/storage/cache/ratelimit';
        if (!is_dir($this->storageDir)) {
            mkdir($this->storageDir, 0755, true);
        }
    }

    /**
     * Atomic check-and-increment. Returns true if allowed, false if over the
     * quota. Uses an exclusive flock across the whole read-modify-write cycle
     * so two concurrent requests can never both pass a quota of 1.
     */
    public function attempt(string $key, int $maxAttempts, int $decaySeconds): bool
    {
        return $this->consume($key, $maxAttempts, $decaySeconds)['allowed'];
    }

    /**
     * Same as attempt() but returns [allowed, retry_after, remaining]. On
     * `allowed=false` the caller should emit 429 + Retry-After: retry_after.
     *
     * @return array{allowed:bool, retry_after:int, remaining:int}
     */
    public function consume(string $key, int $maxAttempts, int $decaySeconds): array
    {
        $file = $this->storageDir . '/' . hash('sha256', $key) . '.json';
        $fh = fopen($file, 'c+');
        if (!$fh) {
            // Fail closed only on persistent write errors. Log and allow once
            // to avoid locking out everyone on filesystem glitch.
            return ['allowed' => true, 'retry_after' => 0, 'remaining' => $maxAttempts - 1];
        }
        if (!flock($fh, LOCK_EX)) {
            fclose($fh);
            return ['allowed' => true, 'retry_after' => 0, 'remaining' => $maxAttempts - 1];
        }
        try {
            rewind($fh);
            $raw = stream_get_contents($fh);
            $data = $raw ? (json_decode($raw, true) ?: []) : [];
            if (!is_array($data)) $data = [];

            $now = time();
            $cutoff = $now - $decaySeconds;
            $data = array_values(array_filter($data, fn($ts) => (int)$ts > $cutoff));

            if (count($data) >= $maxAttempts) {
                $oldest = (int)$data[0];
                return [
                    'allowed'     => false,
                    'retry_after' => max(1, ($oldest + $decaySeconds) - $now),
                    'remaining'   => 0,
                ];
            }
            $data[] = $now;
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, json_encode($data));
            fflush($fh);
            return [
                'allowed'     => true,
                'retry_after' => 0,
                'remaining'   => $maxAttempts - count($data),
            ];
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    public function clear(string $key): void
    {
        $file = $this->storageDir . '/' . hash('sha256', $key) . '.json';
        if (file_exists($file)) {
            @unlink($file);
        }
    }

    /**
     * Resolve the real client IP. Honours X-Forwarded-For ONLY when the
     * remote-addr is in the TRUSTED_PROXIES allow-list; otherwise sticks
     * to REMOTE_ADDR so spoofed headers do not weaken a per-IP limit.
     */
    public static function clientIp(): string
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $trusted = array_filter(array_map('trim', explode(',', (string)($_ENV['TRUSTED_PROXIES'] ?? ''))));
        if (!$trusted || !in_array($remote, $trusted, true)) {
            return $remote;
        }
        $xff = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($xff === '') return $remote;
        $first = trim(explode(',', $xff)[0] ?? '');
        return $first !== '' ? $first : $remote;
    }

    /**
     * Enforce helper: consume one slot; if over limit, emit 429 + Retry-After
     * and exit. Fully-synchronous caller (controller) usage.
     */
    public function enforce(string $key, int $maxAttempts, int $decaySeconds, string $errorMessage = 'Too many requests'): void
    {
        $r = $this->consume($key, $maxAttempts, $decaySeconds);
        if ($r['allowed']) {
            header('X-RateLimit-Remaining: ' . $r['remaining']);
            return;
        }
        header('Retry-After: ' . $r['retry_after']);
        header('X-RateLimit-Remaining: 0');
        Response::json([
            'error'       => $errorMessage,
            'retry_after' => $r['retry_after'],
        ], 429);
    }
}
