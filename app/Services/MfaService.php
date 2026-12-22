<?php

namespace App\Services;

use App\Core\Database;

/**
 * PHASE 15 — TOTP (RFC 6238) second factor for platform admins. Secrets are AES-256-GCM encrypted;
 * a used time step is never accepted again. Lost device: bin/admin_mfa_reset.php (server access required).
 */
class MfaService
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Mandatory unless the server operator sets ADMIN_MFA_REQUIRED=false (break-glass). */
    public static function required(): bool
    {
        return filter_var($_ENV['ADMIN_MFA_REQUIRED'] ?? 'true', FILTER_VALIDATE_BOOLEAN);
    }

    public static function generateSecret(): string
    {
        $out = '';
        for ($i = 0; $i < 32; $i++) { $out .= self::ALPHABET[random_int(0, 31)]; }
        return $out;
    }

    private static function decode(string $b32): string
    {
        $bits = '';
        foreach (str_split(strtoupper($b32)) as $c) { $bits .= str_pad(decbin((int)strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT); }
        $out = '';
        foreach (str_split($bits, 8) as $byte) { if (strlen($byte) === 8) { $out .= chr(bindec($byte)); } }
        return $out;
    }

    public static function code(string $secret, int $step): string
    {
        $h = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $o = ord($h[19]) & 0x0f;
        $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
        return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** @return int|null the matching time step (±30 s) newer than $lastStep */
    public static function match(string $secret, string $code, int $lastStep = 0, ?int $now = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code);
        if (!preg_match('/^\d{6}$/', (string)$code)) { return null; }
        $current = intdiv($now ?? time(), 30);
        foreach ([0, -1, 1, -2, 2] as $d) {
            if ($current + $d > $lastStep && hash_equals(self::code($secret, $current + $d), $code)) { return $current + $d; }
        }
        return null;
    }

    private static function key(): string
    {
        $env = (string)($_ENV['APP_KEY'] ?? '');
        if ($env !== '') { return hash('sha256', $env, true); }
        $file = dirname(__DIR__, 2) . '/storage/.mfa_key';
        if (!is_file($file)) {
            $fh = @fopen($file, 'x'); // exclusive: two first-time requests cannot create two keys
            if ($fh) { fwrite($fh, bin2hex(random_bytes(32))); fclose($fh); @chmod($file, 0600); }
        }
        $raw = trim((string)@file_get_contents($file));
        if (strlen($raw) < 32) { throw new \RuntimeException('Ключ MFA недоступен.'); }
        return hash('sha256', $raw, true);
    }

    public static function find(string $username): ?array
    {
        $st = Database::getInstance()->prepare('SELECT * FROM platform_admin_mfa WHERE username = ?');
        $st->execute([$username]);
        return $st->fetch() ?: null;
    }

    public static function enable(string $username, string $secret, int $step): void
    {
        $iv = random_bytes(12);
        $tag = '';
        $enc = openssl_encrypt($secret, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        Database::getInstance()->prepare('INSERT INTO platform_admin_mfa (username, secret_enc, last_step) VALUES (?,?,?)')
            ->execute([$username, base64_encode($iv . $tag . $enc), $step]);
    }

    /** Verify a login code and burn its time step (atomic, so a replayed or concurrent code fails). */
    public static function verify(string $username, string $code): bool
    {
        $row = self::find($username);
        if (!$row) { return false; }
        $raw = base64_decode((string)$row['secret_enc'], true);
        $secret = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        if ($secret === false) { return false; }
        $step = self::match($secret, $code, (int)$row['last_step']);
        if ($step === null) { return false; }
        $st = Database::getInstance()->prepare('UPDATE platform_admin_mfa SET last_step = ? WHERE username = ? AND last_step < ?');
        $st->execute([$step, $username, $step]);
        return $st->rowCount() === 1;
    }

    public static function reset(string $username): bool
    {
        $st = Database::getInstance()->prepare('DELETE FROM platform_admin_mfa WHERE username = ?');
        $st->execute([$username]);
        return $st->rowCount() === 1;
    }

    public static function otpauthUri(string $username, string $secret): string
    {
        return 'otpauth://totp/' . rawurlencode('SAVFIN Admin:' . $username) . '?secret=' . $secret . '&issuer=' . rawurlencode('SAVFIN Admin');
    }
}
