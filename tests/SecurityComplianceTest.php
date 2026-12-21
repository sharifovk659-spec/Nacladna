<?php

namespace Tests;

use App\Core\Database;
use App\Models\Subscription;
use App\Services\BillingService as B;
use App\Services\LeadService;
use App\Services\MfaService;
use App\Services\PlatformInviteService;
use App\Services\SupportService;
use PHPUnit\Framework\TestCase;

/** PHASE 13–15 — MFA, promo limits, support access isolation, leads/retention, invites, CSRF coverage. Scratch DB only. */
class SecurityComplianceTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        putenv('DB_DATABASE=nakladna_e2e_scratch');
        $_ENV['DB_DATABASE'] = 'nakladna_e2e_scratch';
        Database::reset();
        if (!preg_match('/scratch|test/', (string)Database::getInstance()->query('SELECT DATABASE()')->fetchColumn())) { self::fail('REFUSING'); }
    }

    private function company(): array
    {
        $db = Database::getInstance();
        $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('Sec " . bin2hex(random_bytes(4)) . "', 'O', 'active')");
        $co = (int)$db->lastInsertId();
        Subscription::createTrial($co);
        $db->prepare("INSERT INTO users (telegram_id, first_name) VALUES (?, 'Sec')")->execute([random_int(700000000, 799999999)]);
        $user = (int)$db->lastInsertId();
        return [$co, $user];
    }

    public function testTotpMatchesRfc6238Vector(): void
    {
        // RFC 6238 appendix B, SHA-1 seed "12345678901234567890", T=59 → 94287082 (last 6 digits).
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', MfaService::code($secret, 1));
        $this->assertSame(1, MfaService::match($secret, '287 082', 0, 59));
        $this->assertNull(MfaService::match($secret, '287082', 1, 59), 'a used step is never accepted again');
        $this->assertNull(MfaService::match($secret, 'abcdef', 0, 59));
    }

    public function testMfaSecretIsEncryptedAndCodeSingleUse(): void
    {
        $name = 'mfa' . bin2hex(random_bytes(4));
        $secret = MfaService::generateSecret();
        MfaService::enable($name, $secret, 1);
        $this->assertStringNotContainsString($secret, (string)MfaService::find($name)['secret_enc']);
        $code = MfaService::code($secret, intdiv(time(), 30));
        $this->assertTrue(MfaService::verify($name, $code));
        $this->assertFalse(MfaService::verify($name, $code), 'replay');
        $this->assertTrue(MfaService::reset($name));
        $this->assertFalse(MfaService::verify($name, $code));
    }

    public function testPromoLimitAndOncePerCompany(): void
    {
        $code = 'T' . strtoupper(bin2hex(random_bytes(4)));
        B::createPromo(['code' => $code, 'percent' => '25', 'max_uses' => '1', 'valid_until' => date('Y-m-d', time() + 86400)], 'tester');
        [$a] = $this->company();
        [$b] = $this->company();
        $p = B::requestPayment($a, 1, null, bin2hex(random_bytes(16)), null, $code);
        $this->assertSame('75.00', $p['amount']);
        $this->assertSame('25.00', $p['discount']);
        foreach ([[$a, 3], [$b, 1]] as [$co, $months]) {
            try {
                B::requestPayment($co, $months, null, bin2hex(random_bytes(16)), null, $code);
                $this->fail('promo must be refused');
            } catch (\RuntimeException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        $this->assertFalse(Database::getInstance()->inTransaction());
    }

    public function testSupportAccessNeedsOwnerApprovalIsScopedAndExpires(): void
    {
        [$a, $ua] = $this->company();
        [$b, $ub] = $this->company();
        $t = SupportService::create($a, $ua, 'A', 'Тема', 'Текст обращения');
        $this->assertNull(SupportService::find($t, $b), 'another tenant cannot open the ticket');
        $this->assertNotNull(SupportService::find($t, $a));
        SupportService::requestAccess($t, 'helper', 'нужна диагностика', 15);
        $this->assertNull(SupportService::diagnostics($t, 'helper'), 'nothing before approval');
        $req = (int)SupportService::accessRequests($a, $t)[0]['id'];
        try {
            SupportService::decide($req, $b, $ub, 'approve');
            $this->fail('foreign owner approved');
        } catch (\RuntimeException) {
        }
        SupportService::decide($req, $a, $ua, 'approve');
        $this->assertNotNull(SupportService::diagnostics($t, 'helper'));
        $this->assertNull(SupportService::diagnostics($t, 'other-admin'), 'grant is personal');
        Database::getInstance()->prepare('UPDATE support_access_requests SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE id = ?')->execute([$req]);
        $this->assertNull(SupportService::diagnostics($t, 'helper'), 'expired');
    }

    public function testLeadValidationDedupeAndRetention(): void
    {
        $in = ['name' => 'Лид', 'contact' => 'lead' . bin2hex(random_bytes(4)) . '@example.test', 'consent' => '1'];
        foreach ([['consent' => ''], ['contact' => 'nope'], ['name' => 'x']] as $bad) {
            try {
                LeadService::create('pilot', $bad + $in);
                $this->fail('accepted ' . json_encode($bad));
            } catch (\RuntimeException) {
            }
        }
        $id = LeadService::create('pilot', $in);
        $this->assertSame($id, LeadService::create('pilot', $in), 'double submit');
        Database::getInstance()->prepare('UPDATE platform_leads SET created_at = NOW() - INTERVAL 13 MONTH WHERE id = ?')->execute([$id]);
        $this->assertGreaterThanOrEqual(1, LeadService::purgeExpired());
        $st = Database::getInstance()->prepare('SELECT COUNT(*) FROM platform_leads WHERE id = ?');
        $st->execute([$id]);
        $this->assertSame(0, (int)$st->fetchColumn());
    }

    public function testInviteIsOneTimeAndStoredHashed(): void
    {
        [$co] = $this->company();
        $token = PlatformInviteService::create('Invite Co', '', 'tester');
        $this->assertNotNull(PlatformInviteService::findPending($token));
        $st = Database::getInstance()->prepare('SELECT COUNT(*) FROM platform_invites WHERE token_hash = ?');
        $st->execute([$token]);
        $this->assertSame(0, (int)$st->fetchColumn());
        PlatformInviteService::consume($token, $co);
        $this->assertNull(PlatformInviteService::findPending($token));
    }

    public function testSecretsAreRedactedFromLogLines(): void
    {
        $bot = '123456789:' . str_repeat('A', 35);
        $line = \App\Core\Logger::redact('call https://api.telegram.org/bot' . $bot . ' ' . json_encode(['password' => 'p@ss"word', 'csrf_token' => 'abc', 'user' => 'ok']) . ' ?hash=deadbeef');
        foreach ([$bot, 'p@ss', 'abc', 'deadbeef'] as $secret) { $this->assertStringNotContainsString($secret, $line); }
        $this->assertStringContainsString('"user":"ok"', $line);
    }

    public function testExpiryReminderIsSentOncePerPeriodAndRetriedOnFailure(): void
    {
        [$co, $user] = $this->company();
        $db = Database::getInstance();
        $db->prepare("INSERT INTO company_users (company_id, user_id, role, status) VALUES (?,?, 'owner', 'active')")->execute([$co, $user]);
        $db->prepare('UPDATE subscriptions SET ends_at = NOW() + INTERVAL 2 DAY WHERE company_id = ?')->execute([$co]);
        B::saveSetting('notify_days', '3');
        $sent = [];
        $ok = function (int $chat, string $text) use (&$sent): bool { $sent[] = $text; return true; };
        $this->assertSame(1, \App\Services\ExpiryNotifier::run(static fn() => false, $co)['failed']);
        $this->assertSame(1, \App\Services\ExpiryNotifier::run($ok, $co)['sent']);
        $this->assertSame(1, \App\Services\ExpiryNotifier::run($ok, $co)['skipped']);
        $db->prepare('UPDATE subscriptions SET ends_at = NOW() - INTERVAL 1 HOUR WHERE company_id = ?')->execute([$co]);
        $this->assertSame(1, \App\Services\ExpiryNotifier::run($ok, $co)['sent'], 'the expired notice is separate');
        $this->assertCount(2, $sent);
    }

    /** Every state-changing route must verify a CSRF token; the Telegram webhook is authenticated by its secret header. */
    public function testEveryStateChangingRouteVerifiesCsrf(): void
    {
        $root = dirname(__DIR__);
        $routes = (string)file_get_contents($root . '/routes/web.php');
        preg_match_all('/use (App\\\\Controllers\\\\[\w\\\\]+);/', $routes, $u);
        $uses = [];
        foreach ($u[1] as $class) { $uses[basename(str_replace('\\', '/', $class))] = $class; }
        preg_match_all('/\$router->(?:post|put|delete)\(\'([^\']+)\',\s*\[(\w+)::class,\s*\'(\w+)\'\]/', $routes, $m, PREG_SET_ORDER);
        $this->assertGreaterThan(100, count($m));
        $missing = [];
        foreach ($m as [, $path, $short, $method]) {
            if ($path !== '/bot/webhook' && !$this->checksCsrf(new \ReflectionClass($uses[$short]), $method)) { $missing[] = $path; }
        }
        $this->assertSame([], $missing);
    }

    private function checksCsrf(\ReflectionClass $class, string $method, int $depth = 0): bool
    {
        if (!$class->hasMethod($method)) { return false; }
        $r = $class->getMethod($method);
        $body = implode('', array_slice(file($r->getFileName()), $r->getStartLine() - 1, $r->getEndLine() - $r->getStartLine() + 1));
        if (stripos($body, 'csrf') !== false) { return true; }
        preg_match_all('/(?:\$this->|self::)(\w+)\(/', $body, $calls);
        foreach (array_unique($calls[1]) as $c) {
            if ($c !== $method && $depth < 3 && $this->checksCsrf($class, $c, $depth + 1)) { return true; }
        }
        return false;
    }
}
