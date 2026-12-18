<?php

namespace Tests;

use App\Core\Database;
use App\Services\AdvanceException;
use App\Services\AdvanceService;
use App\Services\CashRefundException;
use App\Services\CashRefundService;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\ReturnService;
use PHPUnit\Framework\TestCase;

/**
 * Phase 07.4 — Advances & Cash Refunds. Scenarios A, B, C against scratch DB.
 */
class AdvanceServiceIntegrationTest extends TestCase
{
    private static int $companyId = 0;
    private static int $clientId  = 0;
    private static int $userId    = 0;
    private static int $userId2   = 0;
    private static int $productId = 0;

    public static function setUpBeforeClass(): void
    {
        putenv('DB_DATABASE=nakladna_e2e_scratch');
        $_ENV['DB_DATABASE'] = 'nakladna_e2e_scratch';
        Database::reset();
        try { $db = Database::getInstance(); }
        catch (\Throwable $e) { (new self(''))->markTestSkipped('DB unavailable: ' . $e->getMessage()); }

        $dbName = (string)$db->query('SELECT DATABASE()')->fetchColumn();
        if (!preg_match('/scratch|test/', $dbName)) {
            self::fail('REFUSING: active DB is ' . $dbName);
        }

        $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('AdvSvcCo', 'A', 'active')");
        self::$companyId = (int)$db->lastInsertId();

        $db->prepare("INSERT INTO clients (company_id, name) VALUES (?, 'Adv Client')")->execute([self::$companyId]);
        self::$clientId = (int)$db->lastInsertId();

        // Two users for confirm flow.
        $users = $db->query("SELECT id FROM users ORDER BY id LIMIT 2")->fetchAll(\PDO::FETCH_COLUMN);
        self::$userId  = (int)($users[0] ?? 0);
        self::$userId2 = (int)($users[1] ?? self::$userId + 1);
        if (self::$userId2 === self::$userId) {
            $db->exec("INSERT INTO users (telegram_id, name, role) VALUES (999999001, 'Adv Confirmer', 'admin')");
            self::$userId2 = (int)$db->lastInsertId();
        }

        $db->prepare(
            "INSERT INTO products (company_id, name, sale_price, purchase_price, stock_quantity, unit, status)
             VALUES (?, 'Pump', 1000.00, 600.00, 100.000, 'шт', 'active')"
        )->execute([self::$companyId]);
        self::$productId = (int)$db->lastInsertId();
    }

    private function sell(float $qty, float $paid = 0.0, string $tag = 't'): int
    {
        $r = InvoiceService::create(self::$companyId, self::$userId, [
            'client_id' => self::$clientId,
            'items' => [['product_id' => self::$productId, 'quantity' => $qty, 'unit_price' => 1000, 'discount' => 0]],
            'discount' => 0, 'paid_amount' => $paid, 'payment_method' => 'cash', 'status' => 'unpaid',
            'invoice_date' => date('Y-m-d'),
            'idempotency_key' => 'adv-' . $tag . '-' . microtime(true),
        ]);
        return (int)$r['id'];
    }

    private function itemId(int $invoiceId): int
    {
        return (int)Database::getInstance()->query("SELECT id FROM invoice_items WHERE invoice_id={$invoiceId} LIMIT 1")->fetchColumn();
    }

    public function testDepositAndBalance(): void
    {
        $before = AdvanceService::balanceForClient(self::$companyId, self::$clientId);
        $r = AdvanceService::deposit(self::$companyId, self::$clientId, '1500', 'cash', self::$userId, 'walk-in', 'dep-' . microtime(true));
        $this->assertSame('1500.00', $r['remaining']);
        $this->assertFalse($r['duplicate']);
        $after = AdvanceService::balanceForClient(self::$companyId, self::$clientId);
        $this->assertSame(bcadd($before, '1500', 2), $after);
    }

    public function testDepositIdempotency(): void
    {
        $key = 'dep-idem-' . microtime(true);
        $r1 = AdvanceService::deposit(self::$companyId, self::$clientId, '500', 'cash', self::$userId, null, $key);
        $r2 = AdvanceService::deposit(self::$companyId, self::$clientId, '500', 'cash', self::$userId, null, $key);
        $this->assertSame($r1['id'], $r2['id']);
        $this->assertTrue($r2['duplicate']);
    }

    public function testAllocatePartial(): void
    {
        $adv = AdvanceService::deposit(self::$companyId, self::$clientId, '2000', 'cash', self::$userId, null, 'alloc-' . microtime(true));
        $inv = $this->sell(1, 0.0, 'alloc-partial');  // debt = 1000

        $a = AdvanceService::allocate(self::$companyId, $adv['id'], $inv, '700', self::$userId);
        $this->assertSame('700.00', $a['amount']);
        $this->assertSame('1300.00', $a['new_remaining']);
        $this->assertSame('active', $a['advance_status']);
        $this->assertSame('300.00', $a['invoice_debt']);
    }

    public function testAllocateExhaustsAdvance(): void
    {
        $adv = AdvanceService::deposit(self::$companyId, self::$clientId, '1000', 'cash', self::$userId, null, 'exh-' . microtime(true));
        $inv = $this->sell(1, 0.0, 'alloc-full'); // debt 1000
        $a = AdvanceService::allocate(self::$companyId, $adv['id'], $inv, '1000', self::$userId);
        $this->assertSame('0.00', $a['new_remaining']);
        $this->assertSame('exhausted', $a['advance_status']);
        $this->assertSame('paid', $a['invoice_status']);
    }

    public function testAllocateInsufficientRefused(): void
    {
        $adv = AdvanceService::deposit(self::$companyId, self::$clientId, '100', 'cash', self::$userId, null, 'low-' . microtime(true));
        $inv = $this->sell(1, 0.0, 'low-inv'); // debt 1000
        $this->expectException(AdvanceException::class);
        AdvanceService::allocate(self::$companyId, $adv['id'], $inv, '500', self::$userId);
    }

    public function testAllocateOverpaymentRefused(): void
    {
        $adv = AdvanceService::deposit(self::$companyId, self::$clientId, '5000', 'cash', self::$userId, null, 'over-' . microtime(true));
        $inv = $this->sell(1, 900.0, 'small-debt'); // debt 100
        $this->expectException(AdvanceException::class);
        AdvanceService::allocate(self::$companyId, $adv['id'], $inv, '500', self::$userId);
    }

    public function testAllocateIdempotency(): void
    {
        $adv = AdvanceService::deposit(self::$companyId, self::$clientId, '3000', 'cash', self::$userId, null, 'allocidem-' . microtime(true));
        $inv = $this->sell(2, 0.0, 'allocidem');  // debt 2000
        $key = 'alloc-idem-' . microtime(true);
        $a1 = AdvanceService::allocate(self::$companyId, $adv['id'], $inv, '1000', self::$userId, $key);
        $a2 = AdvanceService::allocate(self::$companyId, $adv['id'], $inv, '1000', self::$userId, $key);
        $this->assertSame($a1['allocation_id'], $a2['allocation_id']);
        $this->assertTrue($a2['duplicate']);
    }

    /** Scenario A — return overflow routed into a new advance. */
    public function testScenarioA_ReturnOverflowToAdvance(): void
    {
        $inv = $this->sell(2, 2000.0, 'scenA'); // debt=0, paid in cash
        // At this point debt=0. Returning 1 unit (1000) with strategy='advance' should create a 1000 advance.
        $itemId = $this->itemId($inv);
        $before = AdvanceService::balanceForClient(self::$companyId, self::$clientId);

        $r = ReturnService::create(self::$companyId, self::$userId, [
            'source_invoice_id' => $inv,
            'items' => [['source_invoice_item_id' => $itemId, 'quantity' => 1, 'condition' => 'intact']],
            'overflow_strategy' => 'advance',
            'idempotency_key' => 'scenA-' . microtime(true),
        ]);
        $this->assertSame('advance', $r['overflow_strategy']);
        $this->assertSame('1000.00', $r['overflow_amount']);
        $this->assertGreaterThan(0, (int)$r['advance_id']);
        $after = AdvanceService::balanceForClient(self::$companyId, self::$clientId);
        $this->assertSame(bcadd($before, '1000', 2), $after);
    }

    /** Scenario B — return overflow becomes an explicit cash refund document. */
    public function testScenarioB_ReturnOverflowToCashRefund(): void
    {
        $inv = $this->sell(2, 2000.0, 'scenB');
        $itemId = $this->itemId($inv);

        $r = ReturnService::create(self::$companyId, self::$userId, [
            'source_invoice_id' => $inv,
            'items' => [['source_invoice_item_id' => $itemId, 'quantity' => 1, 'condition' => 'intact']],
            'overflow_strategy'  => 'cash_refund',
            'refund_confirmed_by'=> self::$userId2,
            'refund_reason'      => 'Клиент попросил возврат наличными',
            'refund_method'      => 'bank',
            'idempotency_key'    => 'scenB-' . microtime(true),
        ]);
        $this->assertSame('cash_refund', $r['overflow_strategy']);
        $this->assertSame('1000.00', $r['overflow_amount']);
        $this->assertNotNull($r['cash_refund_id']);
        $this->assertStringStartsWith('REF-', (string)$r['refund_number']);

        // Cash refund row should have a negative-amount payment linked.
        $db = Database::getInstance();
        $pay = $db->prepare("SELECT amount, source FROM payments WHERE cash_refund_id = ?");
        $pay->execute([$r['cash_refund_id']]);
        $row = $pay->fetch();
        $this->assertSame('cash_refund', $row['source']);
        $this->assertSame(-1, bccomp($row['amount'], '0', 2));
    }

    /** Scenario B.1 — cash refund rejected when confirmer missing. */
    public function testCashRefundSelfConfirmRefused(): void
    {
        $inv = $this->sell(1, 1000.0, 'cr-self');
        $itemId = $this->itemId($inv);

        $this->expectException(\App\Services\ReturnException::class);
        ReturnService::create(self::$companyId, self::$userId, [
            'source_invoice_id' => $inv,
            'items' => [['source_invoice_item_id' => $itemId, 'quantity' => 1, 'condition' => 'intact']],
            'overflow_strategy'  => 'cash_refund',
            // paid_amount == total so applied_credit = debt = 0, overflow = 1000
            // but confirmer is omitted → ERR_REFUND_CONFIRMER
            'refund_reason'      => 'test',
            'refund_method'      => 'bank',
            'idempotency_key'    => 'cr-self-' . microtime(true),
        ]);
    }

    /** Scenario C — refuse strategy still blocks when credit > debt (backward compat). */
    public function testScenarioC_RefuseStrategyBlocksOverflow(): void
    {
        $inv = $this->sell(1, 1000.0, 'refuse'); // debt=0
        $itemId = $this->itemId($inv);

        $this->expectException(\App\Services\ReturnException::class);
        ReturnService::create(self::$companyId, self::$userId, [
            'source_invoice_id' => $inv,
            'items' => [['source_invoice_item_id' => $itemId, 'quantity' => 1, 'condition' => 'intact']],
            'overflow_strategy' => 'refuse',
            'idempotency_key' => 'refuse-' . microtime(true),
        ]);
    }

    public function testCashRefundServiceDirectIssue(): void
    {
        // Build a plain invoice to attach the refund to.
        $inv = $this->sell(1, 1000.0, 'direct-cr');
        $r = CashRefundService::issue(
            self::$companyId, self::$clientId, $inv, null,
            '200', 'bank', 'goodwill adjustment',
            self::$userId, self::$userId2, 'cr-direct-' . microtime(true)
        );
        $this->assertSame('200.00', $r['amount']);
        $this->assertStringStartsWith('REF-', $r['refund_number']);
    }

    /** PHASE 10.1 — R-075 lifted: cash refunds are checked against the real till ledger. */
    public function testCashRefundBlockedWhenTillHasLessCash(): void
    {
        $inv = $this->sell(1, 1000.0, 'cr-kassa');
        $acct = \App\Models\CashAccount::defaultForCompany(self::$companyId);
        $before = \App\Models\CashAccount::balance(self::$companyId, (int)$acct['id']);
        $tooMuch = bcadd($before, '500', 2);
        try {
            CashRefundService::issue(
                self::$companyId, self::$clientId, $inv, null,
                $tooMuch, 'cash', 'client wants cash back',
                self::$userId, self::$userId2, 'cr-kassa-' . microtime(true)
            );
            $this->fail('Expected CashRefundException KASSA_INSUFFICIENT');
        } catch (CashRefundException $e) {
            $this->assertSame(CashRefundService::ERR_KASSA_INSUFFICIENT, $e->getTag());
        }
        $this->assertSame($before, \App\Models\CashAccount::balance(self::$companyId, (int)$acct['id']), 'failed refund must not move the till');
    }

    public function testCashRefundFromTillDebitsTillExactlyOnce(): void
    {
        $inv = $this->sell(1, 1000.0, 'cr-kassa-ok');
        $acct = \App\Models\CashAccount::defaultForCompany(self::$companyId);
        $before = \App\Models\CashAccount::balance(self::$companyId, (int)$acct['id']);
        $key = 'cr-kassa-ok-' . microtime(true);
        $r = CashRefundService::issue(self::$companyId, self::$clientId, $inv, null, '100', 'cash', 'client wants cash back', self::$userId, self::$userId2, $key);
        $r2 = CashRefundService::issue(self::$companyId, self::$clientId, $inv, null, '100', 'cash', 'client wants cash back', self::$userId, self::$userId2, $key);
        $this->assertTrue($r2['duplicate']);
        $this->assertSame(bcsub($before, '100', 2), \App\Models\CashAccount::balance(self::$companyId, (int)$acct['id']));
    }

    /** Same till check inside ReturnService's cash_refund overflow strategy. */
    public function testReturnOverflowCashRefundDebitsTill(): void
    {
        $inv = $this->sell(2, 2000.0, 'ret-kassa');
        $itemId = $this->itemId($inv);
        $acct = \App\Models\CashAccount::defaultForCompany(self::$companyId);
        $before = \App\Models\CashAccount::balance(self::$companyId, (int)$acct['id']);
        $r = ReturnService::create(self::$companyId, self::$userId, [
            'source_invoice_id' => $inv,
            'items' => [['source_invoice_item_id' => $itemId, 'quantity' => 1, 'condition' => 'intact']],
            'overflow_strategy'   => 'cash_refund',
            'refund_confirmed_by' => self::$userId2,
            'refund_reason'       => 'client wants cash back',
            'refund_method'       => 'cash',
            'idempotency_key'     => 'ret-kassa-' . microtime(true),
        ]);
        $this->assertArrayHasKey('id', $r);
        $this->assertSame(bcsub($before, '1000', 2), \App\Models\CashAccount::balance(self::$companyId, (int)$acct['id']));
    }

    public function testCashRefundServiceRejectsShortReason(): void
    {
        $inv = $this->sell(1, 1000.0, 'cr-reason');
        $this->expectException(CashRefundException::class);
        CashRefundService::issue(
            self::$companyId, self::$clientId, $inv, null,
            '100', 'bank', 'x',
            self::$userId, self::$userId2
        );
    }
}
