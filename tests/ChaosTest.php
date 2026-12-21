<?php

namespace Tests;

use PHPUnit\Framework\TestCase;

/** PHASE 16 chaos-lite: with the database down the app degrades cleanly and reveals nothing. */
class ChaosTest extends TestCase
{
    private static $server = null;
    private const PORT = 8203;

    public static function setUpBeforeClass(): void
    {
        self::$server = proc_open(['php', '-S', 'localhost:' . self::PORT, 'tools/browser/_chaos_db_down.php'],
            [0 => ['pipe', 'r'], 1 => ['file', sys_get_temp_dir() . '/savfin_chaos.log', 'w'], 2 => ['file', sys_get_temp_dir() . '/savfin_chaos.log', 'a']],
            $pipes, dirname(__DIR__));
        $until = microtime(true) + 6;
        while (microtime(true) < $until && !($fp = @stream_socket_client('tcp://localhost:' . self::PORT, $e, $s, 0.2))) { usleep(100000); }
        if (!empty($fp)) { fclose($fp); }
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) { proc_terminate(self::$server, 9); proc_close(self::$server); }
    }

    private function get(string $path): array
    {
        $body = (string)file_get_contents('http://localhost:' . self::PORT . $path, false,
            stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15]]));
        return [(int)explode(' ', $http_response_header[0])[1], $body];
    }

    public function testHealthReports503(): void
    {
        [$code, $body] = $this->get('/health');
        $this->assertSame(503, $code);
        $this->assertStringContainsString('degraded', $body);
    }

    public function testNoPageLeaksConnectionDetails(): void
    {
        foreach (['/health', '/pricing', '/admin', '/invoice/public/00000000-0000-0000-0000-000000000000'] as $path) {
            [$code, $body] = $this->get($path);
            foreach (['chaos-secret-value', 'SQLSTATE', 'PDOException', 'Stack trace', 'Fatal error', 'unreachable', 'htdocs'] as $leak) {
                $this->assertStringNotContainsString($leak, $body, "{$path} ({$code})");
            }
        }
    }
}
