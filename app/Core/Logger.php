<?php

namespace App\Core;

class Logger
{
    private static string $logDir = '';

    private static function getLogDir(): string
    {
        if (self::$logDir === '') {
            self::$logDir = dirname(__DIR__, 2) . '/storage/logs';
            if (!is_dir(self::$logDir)) {
                mkdir(self::$logDir, 0755, true);
            }
        }
        return self::$logDir;
    }

    public static function write(string $level, string $message, array $context = []): void
    {
        $date    = date('Y-m-d');
        $time    = date('Y-m-d H:i:s');
        $file    = self::getLogDir() . "/app-{$date}.log";
        $ctx     = $context ? ' ' . json_encode($context, JSON_UNESCAPED_UNICODE) : '';
        $line    = self::redact("[{$time}] [{$level}] {$message}{$ctx}") . PHP_EOL;
        file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }

    /** Last line of defence: secrets never reach the log file, whatever a caller passes in. */
    public static function redact(string $line): string
    {
        $line = preg_replace('/(?<!\d)\d{6,}:[A-Za-z0-9_-]{30,}/', '[bot-token]', $line);
        $line = preg_replace('/("(?:[\w-]*(?:password|passwd|token|secret|init_?data|authorization|cookie|csrf)[\w-]*)"\s*:\s*)"(?:[^"\x5c]|\x5c.)*"/i', '$1"[hidden]"', $line);
        $line = preg_replace('/\b(password|passwd|token|secret|hash)=([^&\s"\']+)/i', '$1=[hidden]', $line);
        return $line;
    }

    public static function info(string $msg, array $ctx = []): void  { self::write('INFO',  $msg, $ctx); }
    public static function error(string $msg, array $ctx = []): void { self::write('ERROR', $msg, $ctx); }
    public static function warn(string $msg, array $ctx = []): void  { self::write('WARN',  $msg, $ctx); }
    public static function debug(string $msg, array $ctx = []): void { self::write('DEBUG', $msg, $ctx); }
}
