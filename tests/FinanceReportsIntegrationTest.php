<?php

namespace Tests;

use App\Core\Database;
use App\Models\CashAccount;
use App\Services\FinanceReportService;
use App\Services\FinanceService;
use App\Services\InvoiceService;
use PHPUnit\Framework\TestCase;

/** Phase 10.3/10.4 — reconciliation, financial result, aging, breakdown, purchase paid/debt. Scratch DB only. */
class FinanceReportsIntegrationTest extends TestCase
{
    private static int $co = 0;
    private static int $user = 0;
    private static int $client = 0;
    private static int $product = 0;

    public static function setUpBeforeClass(): void
    {
        putenv('DB_DATABASE=nakladna_e2e_scratch');
        $_ENV['DB_DATABASE'] = 'nakladna_e2e_scratch';
        Database::reset();
        $db = Database::getInstance();
        if (!preg_match('/scratch|test/', (string)$db->query('SELECT DATABASE()')->fetchColumn())) { self::fail('REFUSING'); }
        $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('FinRep', 'O', 'active')");
        self::$co = (int)$db->lastInsertId();
        $db->exec("INSERT IGNORE INTO users (telegram_id, first_name) VALUES (999100002, 'FinRep')");
        self::$user = (int)$db->query("SELECT id FROM users WHERE telegram_id = 999100002")->fetchColumn();
        $db->prepare("INSERT INTO clients (company_id, name) VALUES (?, 'Rep Client')")->execute([self::$co]);
        self::$client = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO products (company_id, name, sale_price, purchase_price, stock_quantity, unit, status) VALUES (?, 'RepPump', 1000, 600, 100, 'шт', 'active')")->execute([self::$co]);
        self::$product = (int)$db->lastInsertId();
    }

    private function till(): string { return CashAccount::balance(self::$co, (int)CashAccount::defaultForCompany(self::$co)['id']); }

    private function sell(int $qty, float $paid, ?string $date = null): int
    {
        $r = InvoiceService::create(self::$co, self::$user, [
            'client_id' => self::$client,
            'items' => [['product_id' => self::$product, 'quantity' => $qty, 'unit_price' => 1000, 'discount' => 0]],
            'discount' => 0, 'paid_amount' => $paid, 'payment_method' => 'cash', 'status' => 'unpaid',
            'invoice_date' => $date ?? FinanceReportService::today(), 'idempotency_key' => 'fr-' . microtime(true) . mt_rand(),
        ]);
        return (int)$r['id'];
    }

    public function test01ReconcileZeroSurplusShortage(): void
    {
        FinanceService::deposit(self::$co, '1000.00', null, self::$user);
        $z = FinanceService::reconcile(self::$co, '1000.00', null, self::$user, 'rc-0');
        $this->assertSame('0.00', $z['difference']);
        $this->assertSame('1000.00', $this->till());

        $s = FinanceService::reconcile(self::$co, '1050.00', 'нашли 50', self::$user);
        $this->assertSame('50.00', $s['difference']);
        $this->assertSame('1050.00', $this->till());

        $sh = FinanceService::reconcile(self::$co, '900.00', 'недостача', self::$user);
        $this->assertSame('-150.00', $sh['difference']);
        $this->assertSame('900.00', $this->till());
    }

    public function test02ReconcileNeedsReasonAndValidAmountAndIsIdempotent(): void
    {
        $b = $this->till();
        try { FinanceService::reconcile(self::$co, bcadd($b, '5', 2), '  ', self::$user); $this->fail('reason'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('причин', $e->getMessage()); }
        foreach (['-1', 'abc', ''] as $bad) {
            try { FinanceService::reconcile(self::$co, $bad, 'x', self::$user); $this->fail('amount'); } catch (\RuntimeException $e) { $this->assertNotEmpty($e->getMessage()); }
        }
        $this->assertSame($b, $this->till(), 'rejected reconciliations leave the till alone');
        $a = FinanceService::reconcile(self::$co, bcadd($b, '10', 2), 'излишек', self::$user, 'rc-idem');
        $a2 = FinanceService::reconcile(self::$co, bcadd($b, '10', 2), 'излишек', self::$user, 'rc-idem');
        $this->assertTrue($a2['duplicate']);
        $this->assertSame(bcadd($b, '10', 2), $this->till(), 'replay posts the adjustment once');
    }

    public function test03ResultIsGrossMinusNetExpenses(): void
    {
        $today = FinanceReportService::today();
        $this->sell(3, 0);                                     // 3000 sales, cogs 1800 (WAC from purchase_price)
        $e = FinanceService::createExpense(self::$co, '200.00', 'Транспорт', null, $today, self::$user);
        $r = FinanceReportService::result(self::$co, $today, $today);
        $this->assertSame('3000.00', $r['net_sales']);
        $this->assertSame(bcsub($r['net_sales'], $r['net_cogs'], 2), $r['gross_profit']);
        $this->assertSame('200.00', $r['expenses']);
        $this->assertSame(bcsub($r['gross_profit'], '200.00', 2), $r['operating_profit']);
        FinanceService::reverseExpense(self::$co, $e['id'], self::$user);
        $r2 = FinanceReportService::result(self::$co, $today, $today);
        $this->assertSame('0.00', $r2['expenses'], 'storno removes the expense from the result');
        $this->assertSame($r['gross_profit'], $r2['operating_profit']);
    }

    public function test04AgingBucketsByInvoiceAge(): void
    {
        $this->sell(1, 0, date('Y-m-d', strtotime(FinanceReportService::today() . ' -45 days')));
        $this->sell(1, 0, date('Y-m-d', strtotime(FinanceReportService::today() . ' -100 days')));
        $a = FinanceReportService::aging(self::$co);
        $this->assertSame('1000.00', $a['buckets']['31-60']);
        $this->assertSame('1000.00', $a['buckets']['90+']);
        $this->assertSame('3000.00', $a['buckets']['0-30'], 'the 3000 invoice from test03 is today');
        $this->assertSame('5000.00', $a['total']);
        $sum = '0.00';
        foreach ($a['buckets'] as $v) { $sum = bcadd($sum, $v, 2); }
        $this->assertSame($a['total'], $sum, 'buckets add up to the total');
        $this->assertCount(1, $a['clients']);
        $this->assertSame('5000.00', $a['clients'][0]['total']);
    }

    public function test05BreakdownNetOfReturnsAndAddsUp(): void
    {
        $today = FinanceReportService::today();
        $from = date('Y-m-d', strtotime($today . ' -200 days'));
        $inv = $this->sell(2, 2000);
        $item = (int)Database::getInstance()->query("SELECT id FROM invoice_items WHERE invoice_id={$inv} LIMIT 1")->fetchColumn();
        \App\Services\ReturnService::create(self::$co, self::$user, [
            'source_invoice_id' => $inv, 'items' => [['source_invoice_item_id' => $item, 'quantity' => 1, 'condition' => 'intact']],
            'overflow_strategy' => 'advance', 'idempotency_key' => 'fr-ret-' . microtime(true),
        ]);
        $ch = FinanceReportService::breakdown(self::$co, 'channel', $from, $today);
        $prod = FinanceReportService::breakdown(self::$co, 'product', $from, $today);
        $agent = FinanceReportService::breakdown(self::$co, 'agent', $from, $today);
        // invoices: 3000 + 1000 + 1000 + 2000 = 7000, minus 1000 returned = 6000
        $this->assertSame('6000.00', $ch['total']);
        $this->assertSame($ch['total'], $agent['total']);
        $this->assertSame($ch['total'], $prod['total'], 'no invoice discounts here, so product total equals channel total');
        $this->assertSame('Офис', $ch['rows'][0]['label']);
        $this->assertSame('RepPump', $prod['rows'][0]['label']);
        $this->assertSame('6', $prod['rows'][0]['qty'], '7 sold − 1 returned');
    }

    public function test06PurchasePaidDebtAllocatesSupplierPaymentsFifo(): void
    {
        $db = Database::getInstance();
        $db->prepare("INSERT INTO suppliers (company_id, name) VALUES (?, 'Rep Sup')")->execute([self::$co]);
        $sid = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO warehouses (company_id, name, is_default, status) VALUES (?, 'W2', 0, 'active')")->execute([self::$co]);
        $wh = (int)$db->lastInsertId();
        $ins = $db->prepare("INSERT INTO purchases (company_id, supplier_id, warehouse_id, purchase_number, status, payment_terms, subtotal, total_amount, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $ids = [];
        foreach ([['PR-1', 'confirmed', 'credit', 500], ['PR-2', 'confirmed', 'credit', 700], ['PR-3', 'confirmed', 'paid', 300], ['PR-4', 'draft', 'credit', 100]] as [$n, $st, $t, $a]) {
            $ins->execute([self::$co, $sid, $wh, $n, $st, $t, $a, $a, self::$user]);
            $ids[$n] = (int)$db->lastInsertId();
        }
        FinanceService::deposit(self::$co, '2000.00', null, self::$user);
        FinanceService::paySupplier(self::$co, $sid, '600.00', null, self::$user);
        $get = fn($n) => FinanceService::purchasePaidDebt(self::$co, ['id' => $ids[$n], 'supplier_id' => $sid, 'status' => $db->query("SELECT status FROM purchases WHERE id={$ids[$n]}")->fetchColumn(), 'payment_terms' => $db->query("SELECT payment_terms FROM purchases WHERE id={$ids[$n]}")->fetchColumn(), 'total_amount' => $db->query("SELECT total_amount FROM purchases WHERE id={$ids[$n]}")->fetchColumn()]);
        $this->assertSame(['paid' => '500.00', 'debt' => '0.00'], $get('PR-1'));
        $this->assertSame(['paid' => '100.00', 'debt' => '600.00'], $get('PR-2'));
        $this->assertSame(['paid' => '300.00', 'debt' => '0.00'], $get('PR-3'), 'paid-on-receipt is the user declaration');
        $this->assertSame(['paid' => '0.00', 'debt' => '0.00'], $get('PR-4'), 'draft carries no money');
        $this->assertSame('600.00', FinanceService::supplierOutstanding(self::$co, $sid), 'FIFO view agrees with the supplier total (1200 − 600)');
    }

    public function test07QrCodeSurvivesWithoutRootDirConstant(): void
    {
        $m = new \ReflectionMethod(\App\Models\InvoiceQrCode::class, 'rootDir');
        $m->setAccessible(true);
        $this->assertSame(realpath(__DIR__ . '/..'), realpath($m->invoke(null)));
        $src = file_get_contents(__DIR__ . '/../app/Models/InvoiceQrCode.php');
        $this->assertDoesNotMatchRegularExpression('/(?<![\\\\:\w])ROOT_DIR\s*\./', preg_replace('/defined\(.*?\\\\ROOT_DIR/', '', $src), 'no bare ROOT_DIR use left');
    }
}
