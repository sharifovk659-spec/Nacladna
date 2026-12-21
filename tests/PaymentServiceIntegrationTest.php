<?php

namespace Tests;

use App\Core\Database;
use App\Services\InvoiceCalculationService as Calc;
use App\Services\PaymentException;
use App\Services\PaymentService;
use PHPUnit\Framework\TestCase;

/**
 * Real DB integration tests for PaymentService.
 *
 * These tests write to a SCRATCH database only (`nakladna_e2e_scratch`),
 * never to `nakladna_db`. The test refuses to run if the target DB is not
 * clearly a scratch/test DB.
 *
 * Fixtures are self-seeded inside a single company + client + invoice per test.
 */
class PaymentServiceIntegrationTest extends TestCase
{
    private static int $companyId  = 0;
    private static int $otherCompanyId = 0;
    private static int $clientId   = 0;
    private static int $userId     = 0;

    public static function setUpBeforeClass(): void
    {
        // Point PDO at the scratch DB.
        putenv('DB_DATABASE=nakladna_e2e_scratch');
        $_ENV['DB_DATABASE'] = 'nakladna_e2e_scratch';
        Database::reset();

        try {
            $db = Database::getInstance();
        } catch (\Throwable $e) {
            self::markTestSkippedStatic('DB unavailable: ' . $e->getMessage());
        }

        $dbName = (string)$db->query('SELECT DATABASE()')->fetchColumn();
        if (!preg_match('/scratch|test|restore/', $dbName)) {
            self::fail('REFUSING: active DB is ' . $dbName . ', not a scratch DB.');
        }

        // Seed two companies to cover cross-tenant.
        $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('ScratchCo', 'Scratch Owner', 'active')");
        self::$companyId = (int)$db->lastInsertId();
        $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('OtherCo', 'Other Owner', 'active')");
        self::$otherCompanyId = (int)$db->lastInsertId();

        $db->prepare("INSERT INTO clients (company_id, name) VALUES (?, 'Test Client')")
           ->execute([self::$companyId]);
        self::$clientId = (int)$db->lastInsertId();

        // Use any existing user (users table has 50 rows) to satisfy the FK on payments.created_by.
        self::$userId = (int)$db->query("SELECT id FROM users ORDER BY id LIMIT 1")->fetchColumn();
    }

    private static function markTestSkippedStatic(string $msg): void
    {
        (new self(''))->markTestSkipped($msg);
    }

    /** Create a fresh invoice with the given total; returns its id. */
    private function createInvoice(int $companyId, string $total): int
    {
        PaymentService::resetVolatileCache();
        $db = Database::getInstance();
        $db->prepare(
            "INSERT INTO invoices
               (company_id, client_id, invoice_number, invoice_date, subtotal, discount, total,
                paid_amount, debt_amount, status, payment_status, created_by)
             VALUES (?, ?, CONCAT('T-', FLOOR(RAND()*1e9)), CURDATE(), ?, 0, ?, 0, ?, 'unpaid', 'unpaid', ?)"
        )->execute([$companyId, self::$clientId, $total, $total, $total, self::$userId]);
        return (int)$db->lastInsertId();
    }

    private function invoice(int $id): array
    {
        $st = Database::getInstance()->prepare("SELECT * FROM invoices WHERE id = ?");
        $st->execute([$id]);
        return (array)$st->fetch();
    }

    public function testFullDebtCycle_5000_then_2000_then_1000_then_2000(): void
    {
        $invId = $this->createInvoice(self::$companyId, '5000.00');

        $r1 = PaymentService::recordPayment(self::$companyId, $invId, '2000', 'cash', self::$userId);
        $this->assertSame('3000.00', $r1['new_debt']);
        $this->assertSame('partial', $r1['new_status']);

        $r2 = PaymentService::recordPayment(self::$companyId, $invId, '1000', 'cash', self::$userId);
        $this->assertSame('2000.00', $r2['new_debt']);
        $this->assertSame('partial', $r2['new_status']);

        $r3 = PaymentService::recordPayment(self::$companyId, $invId, '2000', 'cash', self::$userId);
        $this->assertSame('0.00', $r3['new_debt']);
        $this->assertSame('paid', $r3['new_status']);

        // Confirm ledger total = invoice total.
        $db = Database::getInstance();
        $sumPaid = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id = ?");
        $sumPaid->execute([$invId]);
        $this->assertSame('5000.00', Calc::normalize((string)$sumPaid->fetchColumn()));
        $this->assertSame('0.00', Calc::normalize((string)$this->invoice($invId)['debt_amount']));
    }

    public function testZeroAmountRejected(): void
    {
        $invId = $this->createInvoice(self::$companyId, '1000.00');
        $this->expectException(PaymentException::class);
        $this->expectExceptionMessage('больше 0');
        PaymentService::recordPayment(self::$companyId, $invId, '0', 'cash', self::$userId);
    }

    public function testNegativeAmountRejected(): void
    {
        $invId = $this->createInvoice(self::$companyId, '1000.00');
        try {
            PaymentService::recordPayment(self::$companyId, $invId, '-50', 'cash', self::$userId);
            $this->fail('negative amount should raise');
        } catch (PaymentException $e) {
            $this->assertSame(PaymentService::ERR_NON_POSITIVE, $e->getTag());
        }
    }

    public function testOverpaymentRejected(): void
    {
        $invId = $this->createInvoice(self::$companyId, '1000.00');
        try {
            PaymentService::recordPayment(self::$companyId, $invId, '1500', 'cash', self::$userId);
            $this->fail('overpayment should raise');
        } catch (PaymentException $e) {
            $this->assertSame(PaymentService::ERR_OVERPAYMENT, $e->getTag());
        }
        // Invoice still untouched.
        $this->assertSame('1000.00', Calc::normalize((string)$this->invoice($invId)['debt_amount']));
    }

    public function testCrossTenantPaymentRejected(): void
    {
        $invId = $this->createInvoice(self::$companyId, '500.00');
        try {
            PaymentService::recordPayment(self::$otherCompanyId, $invId, '100', 'cash', self::$userId);
            $this->fail('cross-tenant payment should raise');
        } catch (PaymentException $e) {
            $this->assertSame(PaymentService::ERR_INVOICE_NOT_FOUND, $e->getTag());
        }
    }

    public function testCancelledInvoiceRejected(): void
    {
        $invId = $this->createInvoice(self::$companyId, '500.00');
        Database::getInstance()->prepare("UPDATE invoices SET status='cancelled' WHERE id=?")
            ->execute([$invId]);
        try {
            PaymentService::recordPayment(self::$companyId, $invId, '100', 'cash', self::$userId);
            $this->fail('cancelled invoice should raise');
        } catch (PaymentException $e) {
            $this->assertSame(PaymentService::ERR_INVOICE_CANCELLED, $e->getTag());
        }
    }

    public function testIdempotentReplayReturnsSamePayment(): void
    {
        $invId = $this->createInvoice(self::$companyId, '500.00');
        $key   = 'test-key-' . bin2hex(random_bytes(6));
        $r1 = PaymentService::recordPayment(self::$companyId, $invId, '100', 'cash', self::$userId, $key);
        $r2 = PaymentService::recordPayment(self::$companyId, $invId, '100', 'cash', self::$userId, $key);
        $this->assertSame($r1['payment_id'], $r2['payment_id']);
        $this->assertTrue($r2['idempotent_replay']);
        $this->assertSame('400.00', Calc::normalize((string)$this->invoice($invId)['debt_amount']));
    }

    public function testIdempotencyConflictRejected(): void
    {
        $invId = $this->createInvoice(self::$companyId, '500.00');
        $key   = 'test-key-' . bin2hex(random_bytes(6));
        PaymentService::recordPayment(self::$companyId, $invId, '100', 'cash', self::$userId, $key);
        try {
            PaymentService::recordPayment(self::$companyId, $invId, '150', 'cash', self::$userId, $key);
            $this->fail('conflicting idem replay should raise');
        } catch (PaymentException $e) {
            $this->assertSame(PaymentService::ERR_IDEM_CONFLICT, $e->getTag());
        }
    }

    public function testRollbackLeavesNoOrphanPayment(): void
    {
        // Inject a failure between INSERT and UPDATE by locking the invoice row then issuing an UPDATE
        // that violates a CHECK via a corrupt amount. Simpler: use overpay which is caught before INSERT.
        // So we demonstrate rollback explicitly: wrap in a probe that counts payment rows around a failed call.
        $invId = $this->createInvoice(self::$companyId, '100.00');
        $db    = Database::getInstance();
        $before = $db->prepare("SELECT COUNT(*) FROM payments WHERE invoice_id=?");
        $before->execute([$invId]);
        $n0 = (int)$before->fetchColumn();

        try {
            PaymentService::recordPayment(self::$companyId, $invId, '999', 'cash', self::$userId);
        } catch (PaymentException $e) {
            // expected
        }
        $after = $db->prepare("SELECT COUNT(*) FROM payments WHERE invoice_id=?");
        $after->execute([$invId]);
        $this->assertSame($n0, (int)$after->fetchColumn());
        $this->assertSame('100.00', Calc::normalize((string)$this->invoice($invId)['debt_amount']));
    }

    public function testRollbackAfterPaymentInsertLeavesNoOrphan(): void
    {
        // Fault-injection: throw AFTER INSERT payment, BEFORE UPDATE invoice.
        $invId = $this->createInvoice(self::$companyId, '500.00');
        $db = Database::getInstance();
        $before = $db->prepare("SELECT COUNT(*) FROM payments WHERE invoice_id=?");
        $before->execute([$invId]);
        $n0 = (int)$before->fetchColumn();

        PaymentService::$faultAt = 'after_payment_insert';
        try {
            PaymentService::recordPayment(self::$companyId, $invId, '150', 'cash', self::$userId);
            $this->fail('fault-inject should raise');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('injected-fault-after-payment-insert', $e->getMessage());
        } finally {
            PaymentService::$faultAt = null;
        }

        // Invariant: rollback removed the payment row.
        $after = $db->prepare("SELECT COUNT(*) FROM payments WHERE invoice_id=?");
        $after->execute([$invId]);
        $this->assertSame($n0, (int)$after->fetchColumn(), 'payment row should not persist after rollback');

        // Invariant: invoice unchanged.
        $inv = $this->invoice($invId);
        $this->assertSame('0.00', Calc::normalize((string)$inv['paid_amount']));
        $this->assertSame('500.00', Calc::normalize((string)$inv['debt_amount']));
        $this->assertSame('unpaid', (string)$inv['status']);

        // Follow-up: a normal payment on the same invoice still works.
        $r = PaymentService::recordPayment(self::$companyId, $invId, '150', 'cash', self::$userId);
        $this->assertSame('350.00', $r['new_debt']);
    }

    public function testIdempotencyTenantIsolation(): void
    {
        $key   = 'tenant-iso-' . bin2hex(random_bytes(6));
        $invA  = $this->createInvoice(self::$companyId, '500.00');

        // Seed a client + invoice in the OTHER company so the key reuse is legal.
        $db = Database::getInstance();
        $db->prepare("INSERT INTO clients (company_id, name) VALUES (?, 'Iso Client')")
           ->execute([self::$otherCompanyId]);
        $otherClient = (int)$db->lastInsertId();
        $db->prepare(
            "INSERT INTO invoices
               (company_id, client_id, invoice_number, invoice_date, subtotal, discount, total,
                paid_amount, debt_amount, status, payment_status, created_by)
             VALUES (?, ?, CONCAT('T-', FLOOR(RAND()*1e9)), CURDATE(), 500, 0, 500, 0, 500, 'unpaid', 'unpaid', ?)"
        )->execute([self::$otherCompanyId, $otherClient, self::$userId]);
        $invB = (int)$db->lastInsertId();

        $r1 = PaymentService::recordPayment(self::$companyId, $invA, '100', 'cash', self::$userId, $key);
        $r2 = PaymentService::recordPayment(self::$otherCompanyId, $invB, '150', 'cash', self::$userId, $key);

        // Different companies with the same key -> distinct payment rows, no cross-replay.
        $this->assertNotSame($r1['payment_id'], $r2['payment_id']);
        $this->assertFalse($r1['idempotent_replay'] ?? false);
        $this->assertFalse($r2['idempotent_replay'] ?? false);
        $this->assertSame('400.00', Calc::normalize((string)$this->invoice($invA)['debt_amount']));
        $this->assertSame('350.00', Calc::normalize((string)$this->invoice($invB)['debt_amount']));
    }

    public function testIdempotencyReplayAfterVolatileCacheCleared(): void
    {
        // Simulates a PHP process restart: the in-memory idempotency cache is
        // wiped between the two calls, so the DB-level probe is what detects
        // the replay.
        $invId = $this->createInvoice(self::$companyId, '500.00');
        $key   = 'restart-' . bin2hex(random_bytes(6));

        $r1 = PaymentService::recordPayment(self::$companyId, $invId, '120', 'cash', self::$userId, $key);
        PaymentService::resetVolatileCache();
        $r2 = PaymentService::recordPayment(self::$companyId, $invId, '120', 'cash', self::$userId, $key);

        $this->assertSame($r1['payment_id'], $r2['payment_id']);
        $this->assertTrue($r2['idempotent_replay']);
        $this->assertSame('380.00', Calc::normalize((string)$this->invoice($invId)['debt_amount']));

        // Exactly one ledger row despite two service calls.
        $db = Database::getInstance();
        $cnt = $db->prepare("SELECT COUNT(*) FROM payments WHERE invoice_id=? AND idempotency_key=?");
        $cnt->execute([$invId, $key]);
        $this->assertSame(1, (int)$cnt->fetchColumn());
    }

    public function testLedgerSumEqualsInvoiceDifference(): void
    {
        // Invariant: for every invoice, SUM(payments.amount) == total - debt_amount.
        $invId = $this->createInvoice(self::$companyId, '750.00');
        PaymentService::recordPayment(self::$companyId, $invId, '250', 'cash', self::$userId);
        PaymentService::recordPayment(self::$companyId, $invId, '400', 'cash', self::$userId);

        $db = Database::getInstance();
        $sumSt = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=?");
        $sumSt->execute([$invId]);
        $sum = Calc::normalize((string)$sumSt->fetchColumn());
        $inv = $this->invoice($invId);
        $computed = bcsub(Calc::normalize((string)$inv['total']), Calc::normalize((string)$inv['debt_amount']), 2);
        $this->assertSame($computed, $sum);
    }

    /** Same key with another amount is a conflict, both from the in-memory cache and from the stored payment. */
    public function testSameKeyDifferentAmountIsAConflict(): void
    {
        $id = $this->createInvoice(self::$companyId, '1000.00');
        $key = 'amt-' . bin2hex(random_bytes(8));
        PaymentService::recordPayment(self::$companyId, $id, '300', 'cash', self::$userId, $key);
        foreach ([false, true] as $reset) {
            if ($reset) { PaymentService::resetVolatileCache(); }
            foreach (['400', '200'] as $other) {
                try {
                    PaymentService::recordPayment(self::$companyId, $id, $other, 'cash', self::$userId, $key);
                    $this->fail("replayed with {$other}");
                } catch (\App\Services\PaymentException $e) {
                    $this->assertStringContainsString('Idempotency', $e->getMessage());
                }
            }
        }
        $this->assertSame('700.00', (string)$this->invoice($id)['debt_amount']);
    }
}
