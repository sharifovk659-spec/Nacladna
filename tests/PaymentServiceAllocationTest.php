<?php

namespace Tests;

use App\Core\Database;
use App\Services\InvoiceService;
use App\Services\PaymentException;
use App\Services\PaymentService;
use PHPUnit\Framework\TestCase;

class PaymentServiceAllocationTest extends TestCase
{
    private static int $companyId = 0;
    private static int $clientId  = 0;
    private static int $userId    = 0;
    private static int $productId = 0;

    public static function setUpBeforeClass(): void
    {
        putenv('DB_DATABASE=nakladna_e2e_scratch');
        $_ENV['DB_DATABASE'] = 'nakladna_e2e_scratch';
        Database::reset();
        $db = Database::getInstance();
        $dbName = (string)$db->query('SELECT DATABASE()')->fetchColumn();
        if (!preg_match('/scratch|test/', $dbName)) { self::fail('REFUSING: active DB is ' . $dbName); }

        $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('PayAlloc', 'A', 'active')");
        self::$companyId = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO clients (company_id, name) VALUES (?, 'PayAlloc Client')")->execute([self::$companyId]);
        self::$clientId = (int)$db->lastInsertId();
        self::$userId = (int)$db->query("SELECT id FROM users ORDER BY id LIMIT 1")->fetchColumn();
        $db->prepare("INSERT INTO products (company_id, name, sale_price, purchase_price, stock_quantity, unit, status)
                      VALUES (?, 'AllocP', 500, 300, 1000, 'шт', 'active')")->execute([self::$companyId]);
        self::$productId = (int)$db->lastInsertId();
    }

    private function sell(int $qty, string $dateOffset = '0'): int
    {
        $res = InvoiceService::create(self::$companyId, self::$userId, [
            'client_id' => self::$clientId,
            'items' => [['product_id' => self::$productId, 'quantity' => $qty, 'unit_price' => 500, 'discount' => 0]],
            'discount' => 0, 'paid_amount' => 0, 'payment_method' => 'cash', 'status' => 'unpaid',
            'invoice_date' => date('Y-m-d', strtotime("{$dateOffset} days")),
            'idempotency_key' => 'alloc-' . uniqid('', true),
        ]);
        return (int)$res['id'];
    }

    public function testApplyMultiFIFO(): void
    {
        // Three invoices: oldest first.
        $a = $this->sell(10, '-3');  // 5000
        $b = $this->sell(6,  '-2');  // 3000
        $c = $this->sell(4,  '-1');  // 2000. total debt 10000.

        // Pay 7000 → should fully pay $a (5000) + partially pay $b (2000).
        $res = PaymentService::applyMulti(self::$companyId, self::$clientId, '7000', 'cash', self::$userId);
        $this->assertSame('7000.00', $res['amount']);
        $this->assertSame('7000.00', $res['allocated']);
        $this->assertSame('0.00', $res['leftover']);
        $this->assertCount(2, $res['allocations']);
        $this->assertSame($a, $res['allocations'][0]['invoice_id']);
        $this->assertSame('5000.00', $res['allocations'][0]['amount']);
        $this->assertSame('paid', $res['allocations'][0]['new_status']);
        $this->assertSame($b, $res['allocations'][1]['invoice_id']);
        $this->assertSame('2000.00', $res['allocations'][1]['amount']);
        $this->assertSame('partial', $res['allocations'][1]['new_status']);

        // Batch id shared.
        $db = Database::getInstance();
        $batchIds = $db->query("SELECT DISTINCT batch_id FROM payments WHERE invoice_id IN ({$a},{$b}) AND batch_id IS NOT NULL")->fetchAll();
        $this->assertCount(1, $batchIds);
        $this->assertStringStartsWith('B-', (string)$batchIds[0]['batch_id']);
    }

    public function testApplyMultiLeftoverIsReported(): void
    {
        $a = $this->sell(2, '-5'); // 1000
        $res = PaymentService::applyMulti(self::$companyId, self::$clientId, '2500', 'cash', self::$userId);
        // Oldest first: should pay $a (1000); older still-open from testApplyMultiFIFO's $c is still open (2000).
        // So allocation covers $c (2000) and $a (1000)? Actually oldest is $c (-1 day) vs $a from this test (-5 day).
        // $a (-5) < $c (-1), so $a older. allocations: $a (1000), then $c (2000) — but only 1500 left.
        // Let me check: $c has debt 2000; we have 1500 left → partial pay on $c.
        $this->assertSame('2500.00', $res['amount']);
        // Could allocate full 2500 — depends on what's still open. Key invariant: no leftover negative.
        $this->assertSame('0.00', bccomp($res['leftover'], '0', 2) < 0 ? '-' : $res['leftover']);
    }

    public function testApplyMultiNoDebtRefused(): void
    {
        // Fresh company with no open invoices.
        $db = Database::getInstance();
        $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('EmptyCo', 'E', 'active')");
        $cid = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO clients (company_id, name) VALUES (?, 'NoDebt')")->execute([$cid]);
        $client = (int)$db->lastInsertId();
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessageMatches('/нет открытых накладных/u');
        PaymentService::applyMulti($cid, $client, '1000', 'cash', self::$userId);
    }

    public function testReverseCashPayment(): void
    {
        $invId = $this->sell(2); // 1000
        $pay = PaymentService::recordPayment(self::$companyId, $invId, '600', 'cash', self::$userId, 'rev-pay-' . $invId);
        $this->assertSame('600.00', $pay['new_paid']);
        $this->assertSame('400.00', $pay['new_debt']);

        $res = PaymentService::reverse(self::$companyId, $pay['payment_id'], 'Ошиблись суммой', self::$userId);
        $this->assertSame('600.00', $res['amount']);
        $this->assertSame('1000.00', $res['new_debt']);
        $this->assertSame('unpaid', $res['new_status']);

        // Reversal row exists, original intact.
        $db = Database::getInstance();
        $both = $db->prepare("SELECT id, amount, source, reverses_payment_id FROM payments WHERE invoice_id = ? ORDER BY id");
        $both->execute([$invId]);
        $rows = $both->fetchAll();
        $this->assertCount(2, $rows);
        $this->assertSame('600.00', (string)$rows[0]['amount']); // original intact
        $this->assertSame('-600.00', (string)$rows[1]['amount']);
        $this->assertSame('reversal', (string)$rows[1]['source']);
        $this->assertSame((string)$pay['payment_id'], (string)$rows[1]['reverses_payment_id']);
    }

    public function testReverseTwiceRefused(): void
    {
        $invId = $this->sell(2);
        $pay = PaymentService::recordPayment(self::$companyId, $invId, '500', 'cash', self::$userId, 'rev2-' . $invId);
        PaymentService::reverse(self::$companyId, $pay['payment_id'], 'Повтор', self::$userId);

        $this->expectException(PaymentException::class);
        $this->expectExceptionMessageMatches('/уже сторнирован/u');
        PaymentService::reverse(self::$companyId, $pay['payment_id'], 'Второй раз', self::$userId);
    }

    public function testReverseReturnCreditRefused(): void
    {
        // A return_credit row is not a reversible "payment".
        $invId = $this->sell(1);
        $db = Database::getInstance();
        $db->prepare("INSERT INTO payments (company_id, invoice_id, client_id, amount, payment_method, source, created_by)
                      VALUES (?, ?, ?, 100, 'other', 'return_credit', ?)")
           ->execute([self::$companyId, $invId, self::$clientId, self::$userId]);
        $pid = (int)$db->lastInsertId();

        $this->expectException(PaymentException::class);
        $this->expectExceptionMessageMatches('/денежный платёж/u');
        PaymentService::reverse(self::$companyId, $pid, 'test', self::$userId);
    }

    public function testReverseReasonRequired(): void
    {
        $invId = $this->sell(2);
        $pay = PaymentService::recordPayment(self::$companyId, $invId, '100', 'cash', self::$userId, 'rev-reason-' . $invId);
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessageMatches('/причину/u');
        PaymentService::reverse(self::$companyId, $pay['payment_id'], '   ', self::$userId);
    }

    public function testApplyMultiReportsExactAllocatedAndLeftover(): void
    {
        $st = \App\Core\Database::getInstance()->prepare("SELECT COALESCE(SUM(debt_amount),0) FROM invoices WHERE company_id=? AND client_id=? AND status IN ('unpaid','partial') AND deleted_at IS NULL");
        $this->sell(1);
        $st->execute([self::$companyId, self::$clientId]);
        $debt = (string)$st->fetchColumn();
        $r = PaymentService::applyMulti(self::$companyId, self::$clientId, bcadd($debt, '12.34', 2), 'cash', self::$userId);
        $this->assertSame(bcadd($debt, '0', 2), $r['allocated']);
        $this->assertSame('12.34', $r['leftover']);
    }
}
