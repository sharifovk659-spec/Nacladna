<?php

namespace Tests;

use PHPUnit\Framework\TestCase;

/**
 * Auth HTTP smoke tests. Each test spawns its OWN isolated PHP built-in
 * server rooted at the scratch router (or a negative router) so neither the
 * presence nor configuration of localhost:8000 affects the outcome. Uses
 * synthetic Telegram credentials via the scratch router.
 */
class AuthFlowTest extends TestCase
{
    private const SCRATCH_PORT = 8201;
    private const PROD_PORT    = 8202;
    private static $scratchProc = null;
    private static $prodProc    = null;

    public static function setUpBeforeClass(): void
    {
        self::$scratchProc = self::startServer(self::SCRATCH_PORT, 'tools/browser/scratch-router.php');
        self::$prodProc    = self::startServer(self::PROD_PORT,    'tools/browser/_neg_force_prod.php');
    }

    public static function tearDownAfterClass(): void
    {
        foreach ([self::$scratchProc, self::$prodProc] as $p) {
            if (is_resource($p)) {
                @proc_terminate($p, 9);
                @proc_close($p);
            }
        }
    }

    private static function startServer(int $port, string $router)
    {
        $root = dirname(__DIR__);
        $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open(
            ['php', '-S', 'localhost:' . $port, $router],
            $desc,
            $pipes,
            $root
        );
        $deadline = microtime(true) + 6;
        while (microtime(true) < $deadline) {
            $fp = @stream_socket_client("tcp://localhost:$port", $errno, $errstr, 0.2);
            if ($fp) { fclose($fp); return $proc; }
            usleep(100000);
        }
        return $proc;
    }

    private function base(int $port): string { return 'http://localhost:' . $port; }

    public function testMockLoginDisabledInProduction(): void
    {
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content'       => '',
                'ignore_errors' => true,
                'timeout'       => 5,
            ],
        ]);
        $body = @file_get_contents($this->base(self::PROD_PORT) . '/auth/mock-login', false, $ctx);
        $this->assertNotFalse($body, 'prod-mode isolated server unreachable');
        $code = (int)explode(' ', $http_response_header[0])[1];
        $data = json_decode((string)$body, true);

        $this->assertSame(403, $code);
        $this->assertIsArray($data);
        $this->assertSame('Mock login disabled', $data['error'] ?? null);
    }

    public function testInvalidInitDataRejected(): void
    {
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json\r\n",
                'content'       => 'initData=invalid',
                'ignore_errors' => true,
                'timeout'       => 5,
            ],
        ]);
        $body = @file_get_contents($this->base(self::SCRATCH_PORT) . '/api/auth/telegram', false, $ctx);
        $this->assertNotFalse($body, 'scratch server unreachable');
        $code = (int)explode(' ', $http_response_header[0])[1];
        $data = json_decode((string)$body, true);

        $this->assertSame(401, $code);
        $this->assertIsArray($data);
        $this->assertArrayHasKey('error', $data);
    }

    public function testAuthStatusUnauthenticated(): void
    {
        $body = @file_get_contents($this->base(self::SCRATCH_PORT) . '/auth/status');
        $this->assertNotFalse($body);
        $data = json_decode((string)$body, true);
        $this->assertIsArray($data);
        $this->assertFalse($data['authenticated'] ?? true);
    }

    public function testMiniAppPageLoads(): void
    {
        $body = @file_get_contents($this->base(self::SCRATCH_PORT) . '/mini-app');
        $this->assertNotFalse($body);
        $this->assertStringContainsString('Nakladna Cloud', $body);
        $this->assertStringContainsString('/api/auth/telegram', $body);
        $this->assertStringContainsString('Авторизация', $body);
    }

    public function testDashboardRequiresAuth(): void
    {
        $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 5]]);
        @file_get_contents($this->base(self::SCRATCH_PORT) . '/dashboard', false, $ctx);
        $code = (int)explode(' ', $http_response_header[0])[1];
        $this->assertContains($code, [302, 303, 401]);
    }
}
