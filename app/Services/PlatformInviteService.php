<?php

namespace App\Services;

use App\Core\Database;

/** PHASE 13 (SA05) — one-time company registration invite. Only the token hash is stored; no password is ever set. */
class PlatformInviteService
{
    public static function create(string $company, string $contact, string $admin): string
    {
        $company = trim($company);
        if (mb_strlen($company) < 2 || mb_strlen($company) > 200) { throw new \RuntimeException('Укажите название компании.'); }
        $token = bin2hex(random_bytes(16));
        Database::getInstance()->prepare('INSERT INTO platform_invites (token_hash, company_name, contact, created_by, expires_at) VALUES (?,?,?,?, NOW() + INTERVAL 7 DAY)')
            ->execute([hash('sha256', $token), $company, mb_substr(trim($contact), 0, 150), $admin]);
        return $token;
    }

    public static function findPending(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) { return null; }
        $st = Database::getInstance()->prepare('SELECT * FROM platform_invites WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()');
        $st->execute([hash('sha256', $token)]);
        return $st->fetch() ?: null;
    }

    public static function consume(string $token, int $companyId): void
    {
        Database::getInstance()->prepare('UPDATE platform_invites SET used_at = NOW(), company_id = ? WHERE token_hash = ? AND used_at IS NULL')
            ->execute([$companyId, hash('sha256', $token)]);
    }

    public static function recent(): array
    {
        return Database::getInstance()->query('SELECT i.*, (i.used_at IS NULL AND i.expires_at > NOW()) AS pending FROM platform_invites i ORDER BY id DESC LIMIT 30')->fetchAll();
    }
}
