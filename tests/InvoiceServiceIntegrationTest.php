<?php

namespace Tests;

use App\Core\Database;
use App\Models\Invoice;
use App\Services\InvoiceCalculationService as Calc;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use PHPUnit\Framework\TestCase;

/**
 * Real DB integration tests for InvoiceService.
 *
 * Writes to the scratch DB `nakladna_e2e_scratch` only; refuses to run anywhere else.
 */
class InvoiceServiceIntegrationTest extends TestCase
{
    private static int $companyId = 0;
    private static int $otherCompanyId = 0;
    private static int $clientId = 0;
    private static int $userId = 0;
    private static int $productId = 0;
    private static int $otherCompanyProductId = 0;

    public static function setUpBeforeClass(): void
    {
        putenv('DB_DATABASE=nakladna_e2e_scratch');
        $_ENV['DB_DATABASE'] = 'nakladna_e2e_scratch';
        Database::reset();
        try {
            $db = Database::getInstance();
        } catch (\Throwable $e) {
            (new self(''))->markTestSkipped('DB unavailable: ' . $e->getMessage());
        }
        $dbName = (string)$db->query('SELECT DATABASE()')->fetchColumn();
        if (!preg_match('/scratch|test|restore/', $dbName)) {
            self::fail('REFUSING: active DB is ' . $dbName);
        }

        // Fresh tenants + fixtures.
        $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('InvSvcCo', 'Inv Owner', 'active')");
        self::$companyId = (int)$db->lastInsertId();
        $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('InvSvcOther', 'O', 'active')");
        self::$otherCompanyId = (int)$db->lastInsertId();

        $db->prepare("INSERT INTO clients (company_id, name) VALUES (?, 'Test Client')")
           ->execute([self::$companyId]);
        self::$clientId = (int)$db->lastInsertId();

        self::$userId = (int)$db->query("SELECT id FROM users ORDER BY id LIMIT 1")->fetchColumn();

        $db->prepare(
            "INSERT INTO products (company_id, name, sale_price, purchase_price, stock_quantity, unit, status)
             VALUES (?, 'Widget', 100.00, 60.00, 100.000, 'шт', 'active')"
        )->execute([self::$companyId]);
        self::$productId = (int)$db->lastInsertId();

        $db->prepare(
            "INSERT INTO products (company_id, name, sale_price, purchase_price, stock_quantity, unit, status)
             VALUES (?, 'OtherWidget', 50.00, 20.00, 10.000, 'шт', 'active')"
        )->execute([self::$otherCompanyId]);
        self::$otherCompanyProductId = (int)$db->lastInsertId();
    }

    private function payload(array $overrides = []): array
    {
        $base = [
            'client_id' => self::$clientId,
            'items' => [
                ['product_id' => self::$productId, 'quantity' => 2, 'unit_price' => 100, 'discount' => 0],
            ],
            'discount' => 0,
            'paid_amount' => 0,
            'payment_method' => 'cash',
            'notes' => '',
            'invoice_date' => date('Y-m-d'),
            'status' => 'confirmed',
            'idempotency_key' => '',
        ];
        return array_replace($base, $overrides);
    }

    public function testCreateComputesSubtotalTotalAndDebt(): void
    {
        $result = InvoiceService::create(self::$companyId, self::$userId, $this->payload());
        $this->assertArrayHasKey('id', $result);
        $this->assertFalse($result['duplicate']);

        $db = Database::getInstance();
        $st = $db->prepare("SELECT subtotal, discount, total, paid_amount, debt_amount, status FROM invoices WHERE id=?");
        $st->execute([$result['id']]);
        $row = $st->fetch();
        $this->assertSame('200.00', Calc::normalize((string)$row['subtotal']));
        $this->assertSame('200.00', Calc::normalize((string)$row['total']));
        $this->assertSame('0.00',   Calc::normalize((string)$row['paid_amount']));
        $this->assertSame('200.00', Calc::normalize((string)$row['debt_amount']));

        $items = Invoice::getItems((int)$result['id']);
        $this->assertCount(1, $items);
        $this->assertSame('2.00', Calc::normalize((string)$items[0]['quantity']));
    }

    public function testCreateWithUpfrontPaidAmountRecordsPaymentRow(): void
    {
        $result = InvoiceService::create(
            self::$companyId,
            self::$userId,
            $this->payload(['paid_amount' => 50])
        );
        $db = Database::getInstance();
        $row = $db->query("SELECT paid_amount, debt_amount, status FROM invoices WHERE id={$result['id']}")->fetch();
        $this->assertSame('50.00',  Calc::normalize((string)$row['paid_amount']));
        $this->assertSame('150.00', Calc::normalize((string)$row['debt_amount']));
        $this->assertSame('partial', (string)$row['status']);
        // Ledger row created inside the same tx.
        $cnt = (int)$db->query("SELECT COUNT(*) FROM payments WHERE invoice_id={$result['id']}")->fetchColumn();
        $this->assertSame(1, $cnt);
    }

    public function testCreateAppliesDocumentLevelDiscount(): void
    {
        $result = InvoiceService::create(
            self::$companyId,
            self::$userId,
            $this->payload(['items' => [
                ['product_id' => self::$productId, 'quantity' => 5, 'unit_price' => 100, 'discount' => 0],
            ], 'discount' => 50])
        );
        $row = Database::getInstance()->query("SELECT subtotal, discount, total FROM invoices WHERE id={$result['id']}")->fetch();
        $this->assertSame('500.00', Calc::normalize((string)$row['subtotal']));
        $this->assertSame('50.00',  Calc::normalize((string)$row['discount']));
        $this->assertSame('450.00', Calc::normalize((string)$row['total']));
    }

    public function testCrossTenantClientRejected(): void
    {
        // Our company tries to invoice a client that belongs to a different company.
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Клиент не найден');
        InvoiceService::create(
            self::$otherCompanyId,
            self::$userId,
            $this->payload() // client_id belongs to companyId, not otherCompanyId
        );
    }

    public function testCrossTenantProductRejected(): void
    {
        // Company A tries to invoice a product that belongs to Company B.
        try {
            InvoiceService::create(
                self::$companyId,
                self::$userId,
                $this->payload(['items' => [
                    ['product_id' => self::$otherCompanyProductId, 'quantity' => 1, 'unit_price' => 50, 'discount' => 0],
                ]])
            );
            $this->fail('cross-tenant product should raise');
        } catch (\Throwable $e) {
            $this->assertMatchesRegularExpression('/Товар.*не найден|product/iu', $e->getMessage());
        }
    }

    public function testStockDecrementedOnCreate(): void
    {
        $db = Database::getInstance();
        $before = (float)$db->query("SELECT stock_quantity FROM products WHERE id=" . self::$productId)->fetchColumn();
        $result = InvoiceService::create(
            self::$companyId,
            self::$userId,
            $this->payload(['items' => [
                ['product_id' => self::$productId, 'quantity' => 3, 'unit_price' => 100, 'discount' => 0],
            ]])
        );
        $after = (float)$db->query("SELECT stock_quantity FROM products WHERE id=" . self::$productId)->fetchColumn();
        $this->assertEqualsWithDelta($before - 3.0, $after, 0.0001);
        // And cancelling restores it:
        InvoiceService::cancel((int)$result['id'], self::$companyId, self::$userId);
        $restored = (float)$db->query("SELECT stock_quantity FROM products WHERE id=" . self::$productId)->fetchColumn();
        $this->assertEqualsWithDelta($before, $restored, 0.0001);
    }

    public function testIdempotentCreateReturnsSameInvoice(): void
    {
        $key = 'inv-idem-' . bin2hex(random_bytes(6));
        $r1 = InvoiceService::create(self::$companyId, self::$userId, $this->payload(['idempotency_key' => $key]));
        $r2 = InvoiceService::create(self::$companyId, self::$userId, $this->payload(['idempotency_key' => $key]));
        $this->assertSame($r1['id'], $r2['id']);
        $this->assertTrue($r2['duplicate']);
        // Only one row exists.
        $cnt = (int)Database::getInstance()
            ->query("SELECT COUNT(*) FROM invoices WHERE idempotency_key=" . Database::getInstance()->quote($key))
            ->fetchColumn();
        $this->assertSame(1, $cnt);
    }

    public function testInvoiceIdempotencyTenantIsolation(): void
    {
        // Seed a client in the other tenant so both calls succeed.
        $db = Database::getInstance();
        $db->prepare("INSERT INTO clients (company_id, name) VALUES (?, 'Iso Client')")
           ->execute([self::$otherCompanyId]);
        $otherClient = (int)$db->lastInsertId();

        $key = 'inv-iso-' . bin2hex(random_bytes(6));

        $r1 = InvoiceService::create(self::$companyId, self::$userId, $this->payload(['idempotency_key' => $key]));
        $r2 = InvoiceService::create(self::$otherCompanyId, self::$userId, [
            'client_id' => $otherClient,
            'items' => [['product_id' => self::$otherCompanyProductId, 'quantity' => 1, 'unit_price' => 50, 'discount' => 0]],
            'discount' => 0, 'paid_amount' => 0, 'payment_method' => 'cash', 'notes' => '',
            'invoice_date' => date('Y-m-d'), 'status' => 'confirmed',
            'idempotency_key' => $key,
        ]);

        $this->assertNotSame($r1['id'], $r2['id'], 'same idempotency key across tenants must not collide');
        $this->assertFalse($r1['duplicate'] ?? false);
        $this->assertFalse($r2['duplicate'] ?? false);

        // Exactly one row per tenant for this key.
        $cnt = $db->prepare("SELECT COUNT(*) FROM invoices WHERE company_id=? AND idempotency_key=?");
        $cnt->execute([self::$companyId, $key]);
        $this->assertSame(1, (int)$cnt->fetchColumn());
        $cnt->execute([self::$otherCompanyId, $key]);
        $this->assertSame(1, (int)$cnt->fetchColumn());
    }

    public function testInvoiceIdempotencyPreservesStockAndLedgerOnReplay(): void
    {
        $db = Database::getInstance();
        $stockBefore = (float)$db->query("SELECT stock_quantity FROM products WHERE id=" . self::$productId)->fetchColumn();

        $key = 'inv-stock-' . bin2hex(random_bytes(6));
        $payload = $this->payload([
            'items'           => [['product_id' => self::$productId, 'quantity' => 2, 'unit_price' => 100, 'discount' => 0]],
            'paid_amount'     => 50,
            'idempotency_key' => $key,
        ]);

        $r1 = InvoiceService::create(self::$companyId, self::$userId, $payload);
        $r2 = InvoiceService::create(self::$companyId, self::$userId, $payload);
        $this->assertSame($r1['id'], $r2['id']);
        $this->assertTrue($r2['duplicate']);

        // Stock debited exactly once.
        $stockAfter = (float)$db->query("SELECT stock_quantity FROM products WHERE id=" . self::$productId)->fetchColumn();
        $this->assertEqualsWithDelta($stockBefore - 2.0, $stockAfter, 0.0001, 'stock must decrement only once on replay');

        // Initial payment ledger row created exactly once.
        $cntPay = (int)$db->query("SELECT COUNT(*) FROM payments WHERE invoice_id={$r1['id']}")->fetchColumn();
        $this->assertSame(1, $cntPay, 'initial payment ledger row must not duplicate on replay');
    }

    public function testAtomicityOnBogusItemLeavesNoInvoice(): void
    {
        $db = Database::getInstance();
        $invCntBefore = (int)$db->query("SELECT COUNT(*) FROM invoices WHERE company_id=" . self::$companyId)->fetchColumn();
        try {
            InvoiceService::create(
                self::$companyId,
                self::$userId,
                $this->payload(['items' => [
                    ['product_id' => 999999, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0],
                ]])
            );
            $this->fail('bogus product should raise');
        } catch (\Throwable $e) {
            // expected
        }
        $invCntAfter = (int)$db->query("SELECT COUNT(*) FROM invoices WHERE company_id=" . self::$companyId)->fetchColumn();
        $this->assertSame($invCntBefore, $invCntAfter, 'no invoice row should survive a bogus-line rollback');
    }

    public function testCreatePlusPaymentLedgerInvariant(): void
    {
        // Full flow via services end-to-end: create invoice 500; 2 payments of 200 via PaymentService; debt = 100.
        $result = InvoiceService::create(
            self::$companyId,
            self::$userId,
            $this->payload(['items' => [
                ['product_id' => self::$productId, 'quantity' => 5, 'unit_price' => 100, 'discount' => 0],
            ]])
        );
        PaymentService::recordPayment(self::$companyId, (int)$result['id'], '200', 'cash', self::$userId);
        PaymentService::recordPayment(self::$companyId, (int)$result['id'], '200', 'cash', self::$userId);
        $row = Database::getInstance()->query("SELECT paid_amount, debt_amount, status FROM invoices WHERE id={$result['id']}")->fetch();
        $this->assertSame('400.00', Calc::normalize((string)$row['paid_amount']));
        $this->assertSame('100.00', Calc::normalize((string)$row['debt_amount']));
        $this->assertSame('partial', (string)$row['status']);

        // Ledger sum == total - debt.
        $sum = Database::getInstance()->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=?");
        $sum->execute([$result['id']]);
        $this->assertSame('400.00', Calc::normalize((string)$sum->fetchColumn()));
    }
}
