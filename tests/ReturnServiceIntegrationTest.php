<?php

namespace Tests;

use App\Core\Database;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\ReturnException;
use App\Services\ReturnService;
use PHPUnit\Framework\TestCase;

/**
 * Phase 07.2 — Return invariants against the scratch DB.
 */
class ReturnServiceIntegrationTest extends TestCase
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
        try {
            $db = Database::getInstance();
        } catch (\Throwable $e) {
            (new self(''))->markTestSkipped('DB unavailable: ' . $e->getMessage());
        }
        $dbName = (string)$db->query('SELECT DATABASE()')->fetchColumn();
        if (!preg_match('/scratch|test/', $dbName)) {
            self::fail('REFUSING: active DB is ' . $dbName);
        }

        $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('RetSvcCo', 'R', 'active')");
        self::$companyId = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO clients (company_id, name) VALUES (?, 'Ret Client')")->execute([self::$companyId]);
        self::$clientId = (int)$db->lastInsertId();
        self::$userId = (int)$db->query("SELECT id FROM users ORDER BY id LIMIT 1")->fetchColumn();

        $db->prepare(
            "INSERT INTO products (company_id, name, sale_price, purchase_price, stock_quantity, unit, status)
             VALUES (?, 'Radiator', 500.00, 300.00, 100.000, 'шт', 'active')"
        )->execute([self::$companyId]);
        self::$productId = (int)$db->lastInsertId();
    }

    private function createSale(int $qty, float $paid = 0.0, float $docDiscount = 0.0): array
    {
        return InvoiceService::create(self::$companyId, self::$userId, [
            'client_id' => self::$clientId,
            'items' => [[
                'product_id' => self::$productId,
                'quantity'   => $qty,
                'unit_price' => 500,
                'discount'   => 0,
            ]],
            'discount' => $docDiscount,
            'paid_amount' => $paid,
            'payment_method' => 'cash',
            'status' => 'unpaid',
            'invoice_date' => date('Y-m-d'),
            'idempotency_key' => 'ret-sale-' . bin2hex(random_bytes(8)),
        ]);
    }

    public function testPartialReturnDecreasesDebtAndRestocksIntact(): void
    {
        $db = Database::getInstance();
        $stockBefore = (float)$db->query("SELECT stock_quantity FROM products WHERE id=" . self::$productId)->fetchColumn();

        // Sell 10 units → 5000 debt, stock -10.
        $sale = InvoiceService::create(self::$companyId, self::$userId, [
            'client_id' => self::$clientId,
            'items' => [['product_id' => self::$productId, 'quantity' => 10, 'unit_price' => 500, 'discount' => 0]],
            'discount' => 0, 'paid_amount' => 0, 'payment_method' => 'cash', 'status' => 'unpaid',
            'invoice_date' => date('Y-m-d'),
            'idempotency_key' => 'ret-1-' . microtime(true),
        ]);
        $this->assertFalse($sale['duplicate']);
        $invoiceId = (int)$sale['id'];

        // Partial pay 2000 → debt 3000.
        PaymentService::recordPayment(self::$companyId, $invoiceId, '2000', 'cash', self::$userId, 'ret-pay-' . $invoiceId);

        $itemId = (int)$db->prepare("SELECT id FROM invoice_items WHERE invoice_id=? LIMIT 1")->execute([$invoiceId])
                 ? (int)$db->query("SELECT id FROM invoice_items WHERE invoice_id={$invoiceId} LIMIT 1")->fetchColumn()
                 : 0;

        $ret = ReturnService::create(self::$companyId, self::$userId, [
            'source_invoice_id' => $invoiceId,
            'items' => [[
                'source_invoice_item_id' => $itemId,
                'quantity' => 3,
                'condition' => 'intact',
            ]],
            'idempotency_key' => 'ret-ret-partial-' . $invoiceId,
        ]);
        $this->assertFalse($ret['duplicate']);
        $this->assertSame('1500.00', $ret['total_credit']);

        $inv = $db->query("SELECT paid_amount, debt_amount, status FROM invoices WHERE id={$invoiceId}")->fetch();
        $this->assertSame('3500.00', (string)$inv['paid_amount']);
        $this->assertSame('1500.00', (string)$inv['debt_amount']);
        $this->assertSame('partial', (string)$inv['status']);

        $stockAfter = (float)$db->query("SELECT stock_quantity FROM products WHERE id=" . self::$productId)->fetchColumn();
        $this->assertEqualsWithDelta($stockBefore - 10 + 3, $stockAfter, 0.001);
    }

    public function testOverReturnRefused(): void
    {
        $sale = InvoiceService::create(self::$companyId, self::$userId, [
            'client_id' => self::$clientId,
            'items' => [['product_id' => self::$productId, 'quantity' => 2, 'unit_price' => 500, 'discount' => 0]],
            'discount' => 0, 'paid_amount' => 0, 'payment_method' => 'cash', 'status' => 'unpaid',
            'invoice_date' => date('Y-m-d'),
            'idempotency_key' => 'ret-over-' . microtime(true),
        ]);
        $invoiceId = (int)$sale['id'];
        $db = Database::getInstance();
        $itemId = (int)$db->query("SELECT id FROM invoice_items WHERE invoice_id={$invoiceId} LIMIT 1")->fetchColumn();

        $this->expectException(ReturnException::class);
        $this->expectExceptionMessageMatches('/Нельзя вернуть больше/u');
        ReturnService::create(self::$companyId, self::$userId, [
            'source_invoice_id' => $invoiceId,
            'items' => [[
                'source_invoice_item_id' => $itemId,
                'quantity' => 5,
                'condition' => 'intact',
            ]],
            'idempotency_key' => 'ret-over-op-' . $invoiceId,
        ]);
    }

    public function testCreditExceedsDebtRefused(): void
    {
        // Sell 1 unit (500 debt) then pay 490 → remaining debt 10.
        $sale = InvoiceService::create(self::$companyId, self::$userId, [
            'client_id' => self::$clientId,
            'items' => [['product_id' => self::$productId, 'quantity' => 1, 'unit_price' => 500, 'discount' => 0]],
            'discount' => 0, 'paid_amount' => 0, 'payment_method' => 'cash', 'status' => 'unpaid',
            'invoice_date' => date('Y-m-d'),
            'idempotency_key' => 'ret-cx-' . microtime(true),
        ]);
        $invoiceId = (int)$sale['id'];
        PaymentService::recordPayment(self::$companyId, $invoiceId, '490', 'cash', self::$userId, 'ret-cx-pay-' . $invoiceId);
        $db = Database::getInstance();
        $itemId = (int)$db->query("SELECT id FROM invoice_items WHERE invoice_id={$invoiceId} LIMIT 1")->fetchColumn();

        $this->expectException(ReturnException::class);
        $this->expectExceptionMessageMatches('/превышает задолженность/u');
        ReturnService::create(self::$companyId, self::$userId, [
            'source_invoice_id' => $invoiceId,
            'items' => [[
                'source_invoice_item_id' => $itemId,
                'quantity' => 1, // full credit 500 > debt 10
                'condition' => 'intact',
            ]],
            'idempotency_key' => 'ret-cx-op-' . $invoiceId,
        ]);
    }

    public function testIdempotencyReplay(): void
    {
        $sale = InvoiceService::create(self::$companyId, self::$userId, [
            'client_id' => self::$clientId,
            'items' => [['product_id' => self::$productId, 'quantity' => 2, 'unit_price' => 500, 'discount' => 0]],
            'discount' => 0, 'paid_amount' => 0, 'payment_method' => 'cash', 'status' => 'unpaid',
            'invoice_date' => date('Y-m-d'),
            'idempotency_key' => 'ret-idem-' . microtime(true),
        ]);
        $invoiceId = (int)$sale['id'];
        $db = Database::getInstance();
        $itemId = (int)$db->query("SELECT id FROM invoice_items WHERE invoice_id={$invoiceId} LIMIT 1")->fetchColumn();

        $key = 'ret-idem-dedup-' . $invoiceId;
        $a = ReturnService::create(self::$companyId, self::$userId, [
            'source_invoice_id' => $invoiceId,
            'items' => [['source_invoice_item_id' => $itemId, 'quantity' => 1, 'condition' => 'intact']],
            'idempotency_key' => $key,
        ]);
        $b = ReturnService::create(self::$companyId, self::$userId, [
            'source_invoice_id' => $invoiceId,
            'items' => [['source_invoice_item_id' => $itemId, 'quantity' => 1, 'condition' => 'intact']],
            'idempotency_key' => $key,
        ]);
        $this->assertSame($a['id'], $b['id']);
        $this->assertFalse($a['duplicate']);
        $this->assertTrue($b['duplicate']);
    }

    public function testDamagedReturnDoesNotRestock(): void
    {
        $db = Database::getInstance();
        $stockBefore = (float)$db->query("SELECT stock_quantity FROM products WHERE id=" . self::$productId)->fetchColumn();

        $sale = InvoiceService::create(self::$companyId, self::$userId, [
            'client_id' => self::$clientId,
            'items' => [['product_id' => self::$productId, 'quantity' => 4, 'unit_price' => 500, 'discount' => 0]],
            'discount' => 0, 'paid_amount' => 0, 'payment_method' => 'cash', 'status' => 'unpaid',
            'invoice_date' => date('Y-m-d'),
            'idempotency_key' => 'ret-dmg-' . microtime(true),
        ]);
        $invoiceId = (int)$sale['id'];
        $itemId = (int)$db->query("SELECT id FROM invoice_items WHERE invoice_id={$invoiceId} LIMIT 1")->fetchColumn();

        $ret = ReturnService::create(self::$companyId, self::$userId, [
            'source_invoice_id' => $invoiceId,
            'items' => [['source_invoice_item_id' => $itemId, 'quantity' => 2, 'condition' => 'damaged']],
            'idempotency_key' => 'ret-dmg-op-' . $invoiceId,
        ]);
        $this->assertSame('1000.00', $ret['total_credit']);

        // Stock: -4 for sale, +0 for damaged return → net -4.
        $stockAfter = (float)$db->query("SELECT stock_quantity FROM products WHERE id=" . self::$productId)->fetchColumn();
        $this->assertEqualsWithDelta($stockBefore - 4, $stockAfter, 0.001);

        // Invoice debt reduced.
        $inv = $db->query("SELECT paid_amount, debt_amount FROM invoices WHERE id={$invoiceId}")->fetch();
        $this->assertSame('1000.00', (string)$inv['paid_amount']);
        $this->assertSame('1000.00', (string)$inv['debt_amount']);
    }

    public function testFullReturnIsLabelledAndInvoiceCannotRestockTwice(): void
    {
        $db = Database::getInstance();
        $sale = $this->createSale(2, 0.0);
        $id = (int)$sale['id'];
        $item = (int)$db->query("SELECT id FROM invoice_items WHERE invoice_id = {$id}")->fetchColumn();
        ReturnService::create(self::$companyId, self::$userId, [
            'source_invoice_id' => $id,
            'items' => [['source_invoice_item_id' => $item, 'quantity' => 2, 'condition' => 'intact']],
            'idempotency_key' => bin2hex(random_bytes(16)),
        ]);
        $row = $db->query("SELECT status, payment_status FROM invoices WHERE id = {$id}")->fetch();
        $this->assertSame(['returned', 'returned'], [$row['status'], $row['payment_status']]);
        $stock = fn() => $db->query('SELECT stock_quantity FROM products WHERE id = ' . self::$productId)->fetchColumn();
        $before = $stock();
        foreach (['cancel', 'softDelete'] as $action) {
            try {
                InvoiceService::{$action}($id, self::$companyId, self::$userId);
                $this->fail($action . ' must be refused after a return');
            } catch (\Throwable $e) {
                $this->assertSame(\App\Models\Invoice::HAS_RETURNS_ERROR, $e->getMessage());
            }
        }
        $this->assertSame($before, $stock());
    }

    /** Invoice discount and line discount are prorated to the returned quantity; prior returns lower what is left. */
    public function testDiscountProrationAndRemainingQuantity(): void
    {
        $db = Database::getInstance();
        // 10 × 500 with 200 off the line and 480 off the document: subtotal 4800, total 4320.
        $sale = InvoiceService::create(self::$companyId, self::$userId, [
            'client_id' => self::$clientId,
            'items' => [['product_id' => self::$productId, 'quantity' => 10, 'unit_price' => 500, 'discount' => 200]],
            'discount' => 480, 'paid_amount' => 0, 'payment_method' => 'cash', 'status' => 'unpaid',
            'invoice_date' => date('Y-m-d'), 'idempotency_key' => 'ret-disc-' . bin2hex(random_bytes(8)),
        ]);
        $id = (int)$sale['id'];
        $item = (int)$db->query("SELECT id FROM invoice_items WHERE invoice_id={$id}")->fetchColumn();
        $back = fn(int $qty) => ReturnService::create(self::$companyId, self::$userId, [
            'source_invoice_id' => $id,
            'items' => [['source_invoice_item_id' => $item, 'quantity' => $qty, 'condition' => 'intact']],
            'idempotency_key' => bin2hex(random_bytes(16)),
        ]);
        $first = $back(5);
        $line = $db->query("SELECT line_total FROM invoice_items WHERE id={$item}")->fetchColumn();
        $total = $db->query("SELECT total FROM invoices WHERE id={$id}")->fetchColumn();
        $this->assertSame(['4800.00', '4320.00'], [(string)$line, (string)$total]);
        // 2500 gross − half of the 480 document discount − half of the 200 line discount.
        $this->assertSame('2160.00', $first['total_credit']);
        $share = $db->query("SELECT line_discount_share FROM return_items WHERE return_id=" . (int)$first['id'])->fetchColumn();
        $this->assertSame('340.00', (string)$share);
        try {
            $back(6);
            $this->fail('only 5 are left to return');
        } catch (ReturnException $e) {
            $this->assertStringContainsString('Нельзя вернуть больше', $e->getMessage());
        }
    }
}
