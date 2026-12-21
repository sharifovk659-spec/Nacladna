<?php

namespace Tests;

use App\Core\Database;
use App\Models\Subscription;
use App\Services\BillingService as B;
use App\Services\SubscriptionGate;
use PHPUnit\Framework\TestCase;

/** PHASE 13 — billing lifecycle, idempotency, revenue separation, limits, central write gate. Scratch DB only. */
class BillingIntegrationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        putenv('DB_DATABASE=nakladna_e2e_scratch');
        $_ENV['DB_DATABASE'] = 'nakladna_e2e_scratch';
        Database::reset();
        if (!preg_match('/scratch|test/', (string)Database::getInstance()->query('SELECT DATABASE()')->fetchColumn())) { self::fail('REFUSING'); }
        foreach (['trial_days' => '3', 'grace_days' => '0', 'notify_days' => '3'] as $k => $v) { B::saveSetting($k, $v); }
    }

    private function company(): int
    {
        $db = Database::getInstance();
        $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('Bill " . bin2hex(random_bytes(3)) . "', 'O', 'active')");
        $id = (int)$db->lastInsertId();
        Subscription::createTrial($id);
        return $id;
    }

    private function expire(int $co, int $secondsAgo = 60): void
    {
        $end = date('Y-m-d H:i:s', time() - $secondsAgo);
        Database::getInstance()->prepare('UPDATE subscriptions SET ends_at = ?, trial_end = IF(trial_end IS NULL, NULL, ?) WHERE company_id = ?')->execute([$end, $end, $co]);
    }

    private function key(): string { return bin2hex(random_bytes(16)); }

    public function testLifecycleTrialExpiredPaidRenewed(): void
    {
        $co = $this->company();
        $this->assertTrue(Subscription::isWritable(Subscription::findForCompany($co)));
        $this->assertNull(SubscriptionGate::blocks('POST', '/clients', $co));
        $this->expire($co);
        $this->assertSame('SUBSCRIPTION_EXPIRED', SubscriptionGate::blocks('POST', '/clients', $co));
        $this->assertSame('SUBSCRIPTION_EXPIRED', SubscriptionGate::blocks('DELETE', '/api/invoices/1', $co));
        $this->assertNull(SubscriptionGate::blocks('GET', '/clients', $co), 'reads stay open');
        $this->assertNull(SubscriptionGate::blocks('POST', '/subscription/request', $co), 'an expired company can still ask to pay');

        $p = B::requestPayment($co, 1, null, $this->key());
        $this->assertSame('100.00', $p['amount']);
        $this->assertSame('SUBSCRIPTION_EXPIRED', SubscriptionGate::blocks('POST', '/clients', $co), 'a request alone activates nothing');
        $r = B::confirmPayment((int)$p['id'], 'tester', 'bank', 'REF-1');
        $this->assertSame('confirmed', $r['status']);
        $this->assertNull(SubscriptionGate::blocks('POST', '/clients', $co));
        $end1 = strtotime(Subscription::findForCompany($co)['ends_at']);

        $p2 = B::requestPayment($co, 3, null, $this->key());
        B::confirmPayment((int)$p2['id'], 'tester');
        $end2 = strtotime(Subscription::findForCompany($co)['ends_at']);
        $this->assertSame(date('Y-m-d', strtotime('+3 months', $end1)), date('Y-m-d', $end2), 'mid-cycle renewal adds to the remaining time');
    }

    public function testRepeatPaymentIsIdempotent(): void
    {
        $co = $this->company();
        $k = $this->key();
        $a = B::requestPayment($co, 1, null, $k);
        $b = B::requestPayment($co, 1, null, $k);
        $c = B::requestPayment($co, 1, null, $this->key());
        $this->assertSame($a['id'], $b['id']);
        $this->assertSame($a['id'], $c['id'], 'an identical pending request is not duplicated');
        B::confirmPayment((int)$a['id'], 'tester');
        $end = Subscription::findForCompany($co)['ends_at'];
        $again = B::confirmPayment((int)$a['id'], 'tester');
        $this->assertTrue($again['duplicate']);
        $this->assertSame($end, Subscription::findForCompany($co)['ends_at'], 'second confirm does not extend again');
        $d = B::requestPayment($co, 1, null, $k);
        $this->assertSame($a['id'], $d['id'], 'replaying the original form key creates nothing new');
    }

    public function testRejectAndRevenueCountsOnlyConfirmed(): void
    {
        $before = B::revenue()['total'];
        $co = $this->company();
        $p = B::requestPayment($co, 6, null, $this->key());
        $this->assertSame($before, B::revenue()['total'], 'pending money is not revenue');
        B::rejectPayment((int)$p['id'], 'tester', 'нет поступления');
        $this->assertSame($before, B::revenue()['total']);
        try { B::confirmPayment((int)$p['id'], 'tester'); $this->fail('rejected cannot be confirmed'); } catch (\RuntimeException $e) { $this->assertStringContainsString('отклонена', $e->getMessage()); }
        $p2 = B::requestPayment($co, 1, null, $this->key());
        B::confirmPayment((int)$p2['id'], 'tester');
        $this->assertSame(bcadd($before, '100.00', 2), B::revenue()['total']);
        Database::getInstance()->prepare("INSERT INTO clients (company_id, name) VALUES (?, 'x')")->execute([$co]);
        $this->assertSame(bcadd($before, '100.00', 2), B::revenue()['total'], 'tenant activity never changes platform revenue');
    }

    public function testExpiryKeepsDataAndGraceAndSuspension(): void
    {
        $co = $this->company();
        $db = Database::getInstance();
        $db->prepare("INSERT INTO clients (company_id, name) VALUES (?, 'keep me')")->execute([$co]);
        $this->expire($co, 86400);
        B::saveSetting('grace_days', '2');
        $this->assertNull(SubscriptionGate::blocks('POST', '/clients', $co), 'within grace');
        B::saveSetting('grace_days', '0');
        $this->assertSame('SUBSCRIPTION_EXPIRED', SubscriptionGate::blocks('POST', '/clients', $co));
        $db->prepare("UPDATE companies SET status='suspended' WHERE id=?")->execute([$co]);
        $this->assertSame('COMPANY_SUSPENDED', SubscriptionGate::blocks('POST', '/clients', $co));
        $this->assertSame(1, (int)$db->query("SELECT COUNT(*) FROM clients WHERE company_id={$co}")->fetchColumn(), 'data preserved');
    }

    public function testPlansAreDataAndLimitsApply(): void
    {
        foreach (B::plans(false) as $pl) { if ((int)$pl['months'] === 24) { $old = (int)$pl['id']; } }
        $id = B::savePlan($old ?? null, ['name' => 'Тест 24', 'months' => 24, 'price_som' => '1500.50', 'max_products' => '1', 'is_active' => 1]);
        $this->assertSame('1500.50', Subscription::tariffs()[24]['plan_id'] === $id ? B::plan($id)['price_som'] : '');
        try { B::savePlan(null, ['name' => 'dup', 'months' => 24, 'price_som' => '1', 'is_active' => 1]); $this->fail('dup'); } catch (\RuntimeException $e) { $this->assertStringContainsString('уже есть', $e->getMessage()); }
        foreach (['-1', 'abc', '1.234'] as $bad) { try { B::savePlan(null, ['name' => 'n', 'months' => 5, 'price_som' => $bad]); $this->fail('price'); } catch (\RuntimeException $e) { $this->assertNotEmpty($e->getMessage()); } }
        $co = $this->company();
        B::confirmPayment((int)B::requestPayment($co, 24, null, $this->key())['id'], 'tester');
        B::assertWithinLimit($co, 'products');
        Database::getInstance()->prepare("INSERT INTO products (company_id, name, sale_price, stock_quantity, unit, status) VALUES (?, 'p', 1, 0, 'шт', 'active')")->execute([$co]);
        try { B::assertWithinLimit($co, 'products'); $this->fail('limit'); } catch (\RuntimeException $e) { $this->assertStringContainsString('Лимит', $e->getMessage()); }
        B::savePlan($id, ['name' => 'Тест 24', 'months' => 24, 'price_som' => '1500.50', 'is_active' => 0]);
        $this->assertArrayNotHasKey(24, Subscription::tariffs(), 'a disabled plan is no longer offered');
        $this->expectException(\RuntimeException::class);
        B::requestPayment($co, 24, null, $this->key());
    }

    public function testTrialLengthComesFromSettings(): void
    {
        B::saveSetting('trial_days', '10');
        $co = $this->company();
        $days = Subscription::daysRemaining(Subscription::findForCompany($co));
        B::saveSetting('trial_days', '3');
        $this->assertSame(10, $days);
    }

    public function testTenSimulatedTenantsReconcile(): void
    {
        $before = B::revenue()['total'];
        $sum = '0.00';
        $plans = [1, 3, 6, 12];
        for ($i = 0; $i < 10; $i++) {
            $co = $this->company();
            $this->expire($co, 86400 * ($i * 9 + 1));
            $m = $plans[$i % 4];
            $p = B::requestPayment($co, $m, null, $this->key());
            B::confirmPayment((int)$p['id'], 'sim');
            $sum = bcadd($sum, $p['amount'], 2);
            $end = strtotime(Subscription::findForCompany($co)['ends_at']);
            $this->assertSame(date('Y-m-d', strtotime("+{$m} months")), date('Y-m-d', $end));
        }
        $this->assertSame(bcadd($before, $sum, 2), B::revenue()['total']);
    }
}
