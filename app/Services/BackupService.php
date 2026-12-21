<?php

namespace App\Services;

/**
 * PHASE 13/15 — read side of backups. Creating and restoring is done by bin/backup.php and bin/restore_drill.php
 * (runbook, not a web button): the web process only lists metadata and verifies checksums.
 */
class BackupService
{
    public static function dir(): string
    {
        $dir = (string)($_ENV['BACKUP_DIR'] ?? '') ?: dirname(__DIR__, 2) . '/backups/auto';
        return rtrim($dir, "/\\");
    }

    /** @return list<array{name:string,created_at:string,size:int,verified:bool,tables:int}> newest first */
    public static function list(int $limit = 30): array
    {
        $files = glob(self::dir() . '/db-*.json') ?: [];
        rsort($files);
        $out = [];
        foreach (array_slice($files, 0, $limit) as $manifest) {
            $m = json_decode((string)file_get_contents($manifest), true);
            $dump = self::dir() . '/' . basename((string)($m['file'] ?? ''));
            if (!$m || !is_file($dump)) { continue; }
            $out[] = [
                'name' => basename($dump),
                'created_at' => (string)$m['created_at'],
                'size' => (int)filesize($dump),
                'verified' => hash_equals((string)$m['sha256'], hash_file('sha256', $dump)),
                'tables' => count($m['rows'] ?? []),
            ];
        }
        return $out;
    }

    public static function lastDrill(): ?array
    {
        $file = self::dir() . '/last-drill.json';
        if (!is_file($file)) { return null; }
        return json_decode((string)file_get_contents($file), true) ?: null;
    }
}
