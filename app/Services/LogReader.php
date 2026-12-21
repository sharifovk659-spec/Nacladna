<?php

namespace App\Services;

/** PHASE 13 (SA20) — sanitized view of application errors: no tokens, passwords, cookies or long secrets leave the file. */
class LogReader
{
    public static function sanitize(string $line): string
    {
        $patterns = [
            '/\b\d{6,12}:[A-Za-z0-9_-]{25,}/' => '[bot-token]',
            '/((?:password|passwd|secret|token|hash|cookie|authorization|initData)["\']?\s*[:=]\s*["\']?)[^"\'\s,}&]+/i' => '$1[hidden]',
            '/\b[A-Fa-f0-9]{32,}\b/' => '[hex]',
            '/[A-Z]:\\\\[^"\s]*?\\\\(app|views|public|vendor|bin)\\\\/i' => '$1/',
            '#/home/[^"\s]*?/(app|views|public|vendor|bin)/#' => '$1/',
        ];
        return preg_replace(array_keys($patterns), array_values($patterns), $line);
    }

    /** @return list<string> newest first, ERROR and WARN only */
    public static function recent(string $q = '', int $limit = 100): array
    {
        $files = glob(dirname(__DIR__, 2) . '/storage/logs/app-*.log') ?: [];
        rsort($files);
        $out = [];
        foreach (array_slice($files, 0, 7) as $file) {
            $size = filesize($file);
            $raw = (string)file_get_contents($file, false, null, max(0, $size - 300000));
            foreach (array_reverse(explode("\n", $raw)) as $line) {
                if (!str_contains($line, '[ERROR]') && !str_contains($line, '[WARN]')) { continue; }
                $line = mb_substr(self::sanitize(mb_scrub(rtrim($line))), 0, 400);
                if ($q !== '' && mb_stripos($line, $q) === false) { continue; }
                $out[] = $line;
                if (count($out) >= $limit) { return $out; }
            }
        }
        return $out;
    }
}
