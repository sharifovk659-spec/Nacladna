<?php

namespace Tests;

use App\Core\Database;
use App\Models\CashAccount;
use App\Services\FinanceService;
use App\Services\InvoiceService;
use App\Services\PaymentException;
use App\Services\PaymentService;
use PHPUnit\Framework\TestCase;

/**
 * Phase 10.1/10.2 — company cash ledger, expenses, supplier payments.
 * Scratch DB only.
 */
class FinanceServiceIntegrationTest extends TestCase
{
    private static int $companyA = 0;
    private static int $companyB = 0;
    private static int $userId   = 0;
    private static int $clientId = 0;
    private static int $productId = 0;
    private static int $supplierA = 0;
    private static int $supplierB = 0;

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

        foreach (['A', 'B'] as $tag) {
            $db->exec("INSERT INTO companies (name, owner_name, status) VALUES ('FinSvc{$tag}', 'O', 'active')");
            if ($tag === 'A') { self::$companyA = (int)$db->lastInsertId(); } else { self::$companyB = (int)$db->lastInsertId(); }
        }
        $db->exec("INSERT IGNORE INTO users (telegram_id, first_name) VALUES (999100001, 'FinTester')");
        self::$userId = (int)$db->query("SELECT id FROM users WHERE telegram_id = 999100001")->fetchColumn();

        $db->prepare("INSERT INTO clients (company_id, name) VALUES (?, 'Fin Client')")->execute([self::$companyA]);
        self::$clientId = (int)$db->lastInsertId();
        $db->prepare(
            "INSERT INTO products (company_id, name, sale_price, purchase_price, stock_quantity, unit, status)
             VALUES (?, 'FinPump', 1000.00, 600.00, 100.000, 'шт', 'active')"
        )->execute([self::$companyA]);
        self::$productId = (int)$db->lastInsertId();

        $db->prepare("INSERT INTO suppliers (company_id, name) VALUES (?, 'Sup A')")->execute([self::$companyA]);
        self::$supplierA = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO suppliers (company_id, name) VALUES (?, 'Sup B')")->execute([self::$companyB]);
        self::$supplierB = (int)$db->lastInsertId();

        // One confirmed credit purchase of 1000.00 for supplier A.
        $db->prepare("INSERT INTO warehouses (company_id, name, is_default, status) VALUES (?, 'W', 0, 'active')")->execute([self::$companyA]);
        $wh = (int)$db->lastInsertId();
        $db->prepare(
            "INSERT INTO purchases (company_id, supplier_id, warehouse_id, purchase_number, status, payment_terms, subtotal, total_amount, created_by)
             VALUES (?, ?, ?, 'PU-FIN-1', 'confirmed', 'credit', 1000, 1000, ?)"
        )->execute([self::$companyA, self::$supplierA, $wh, self::$userId]);
    }

    private function till(int $company = null): string
    {
        $company ??= self::$companyA;
        return CashAccount::balance($company, (int)CashAccount::defaultForCompany($company)['id']);
    }

    public function test01DepositRaisesBalanceAndIsIdempotent(): void
    {
        $b0 = $this->till();
        $id1 = FinanceService::deposit(self::$companyA, '1000.00', 'start', self::$userId, 'fin-dep-1');
        $id2 = FinanceService::deposit(self::$companyA, '1000.00', 'start', self::$userId, 'fin-dep-1');
        $this->assertSame($id1, $id2, 'replay returns the same movement');
        $this->assertSame(bcadd($b0, '1000', 2), $this->till());
    }

    public function test02RejectsZeroNegativeAndGarbageAmounts(): void
    {
        foreach (['0', '0.00', '-5', 'abc', '1.234', ''] as $bad) {
            try {
                FinanceService::deposit(self::$companyA, $bad, null, self::$userId);
                $this->fail("amount '{$bad}' must be rejected");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('Сумма', $e->getMessage());
            }
        }
    }

    public function test03WithdrawNeedsReasonAndCannotGoNegative(): void
    {
        $b = $this->till();
        try { FinanceService::withdraw(self::$companyA, '1.00', '  ', self::$userId); $this->fail('reason required'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('причин', $e->getMessage()); }

        try { FinanceService::withdraw(self::$companyA, bcadd($b, '0.01', 2), 'too much', self::$userId); $this->fail('must refuse'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('Недостаточно', $e->getMessage()); }
        $this->assertSame($b, $this->till(), 'refused withdrawal leaves no trace');

        FinanceService::withdraw(self::$companyA, '100.00', 'owner take', self::$userId);
        $this->assertSame(bcsub($b, '100', 2), $this->till());
    }

    public function test04ExpenseDebitsTillOnceAndReverseRestoresOnce(): void
    {
        $b = $this->till();
        $e = FinanceService::createExpense(self::$companyA, '200.00', 'Транспорт', 'fuel', date('Y-m-d'), self::$userId, 'fin-exp-1');
        $e2 = FinanceService::createExpense(self::$companyA, '200.00', 'Транспорт', 'fuel', date('Y-m-d'), self::$userId, 'fin-exp-1');
        $this->assertFalse($e['duplicate']);
        $this->assertTrue($e2['duplicate']);
        $this->assertSame($e['id'], $e2['id']);
        $this->assertSame(bcsub($b, '200', 2), $this->till());

        $rev = FinanceService::reverseExpense(self::$companyA, $e['id'], self::$userId);
        $this->assertGreaterThan(0, $rev);
        $this->assertSame($b, $this->till());
        try { FinanceService::reverseExpense(self::$companyA, $e['id'], self::$userId); $this->fail('double storno'); }
        catch (\RuntimeException $ex) { $this->assertStringContainsString('уже сторнирован', $ex->getMessage()); }
        try { FinanceService::reverseExpense(self::$companyA, $rev, self::$userId); $this->fail('storno of storno'); }
        catch (\RuntimeException $ex) { $this->assertStringContainsString('повторно', $ex->getMessage()); }
        $this->assertSame($b, $this->till());
    }

    public function test05ExpenseBeyondTillIsRefusedAtomically(): void
    {
        $b = $this->till();
        $db = Database::getInstance();
        $n0 = (int)$db->query("SELECT COUNT(*) FROM expenses WHERE company_id=" . self::$companyA)->fetchColumn();
        try {
            FinanceService::createExpense(self::$companyA, bcadd($b, '1', 2), 'Прочее', null, date('Y-m-d'), self::$userId);
            $this->fail('must refuse');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Недостаточно', $e->getMessage());
        }
        $this->assertSame($n0, (int)$db->query("SELECT COUNT(*) FROM expenses WHERE company_id=" . self::$companyA)->fetchColumn(), 'no expense row without its cash movement');
        $this->assertSame($b, $this->till());
    }

    public function test06ExpenseValidation(): void
    {
        foreach ([['', '10'], ['Транспорт', '0']] as [$cat, $amt]) {
            try { FinanceService::createExpense(self::$companyA, $amt, $cat, null, date('Y-m-d'), self::$userId); $this->fail('invalid'); }
            catch (\RuntimeException $e) { $this->assertNotEmpty($e->getMessage()); }
        }
        try { FinanceService::createExpense(self::$companyA, '10', 'Прочее', null, 'not-a-date', self::$userId); $this->fail('date'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('дата', $e->getMessage()); }
    }

    public function test07ExpenseTotalIsNetOfReversals(): void
    {
        $t0 = FinanceService::expenseTotal(self::$companyA);
        $e = FinanceService::createExpense(self::$companyA, '50.00', 'Связь', null, date('Y-m-d'), self::$userId);
        $this->assertSame(bcadd($t0, '50', 2), FinanceService::expenseTotal(self::$companyA));
        FinanceService::reverseExpense(self::$companyA, $e['id'], self::$userId);
        $this->assertSame($t0, FinanceService::expenseTotal(self::$companyA));
    }

    public function test08SupplierPaymentReducesPayableAndCash(): void
    {
        $this->assertSame('1000.00', FinanceService::supplierOutstanding(self::$companyA, self::$supplierA));
        $b = $this->till();
        $r = FinanceService::paySupplier(self::$companyA, self::$supplierA, '400.00', 'part', self::$userId, 'fin-sp-1');
        $r2 = FinanceService::paySupplier(self::$companyA, self::$supplierA, '400.00', 'part', self::$userId, 'fin-sp-1');
        $this->assertTrue($r2['duplicate']);
        $this->assertSame('600.00', FinanceService::supplierOutstanding(self::$companyA, self::$supplierA));
        $this->assertSame(bcsub($b, '400', 2), $this->till());
        $this->assertSame('600.00', \App\Models\Supplier::payable(self::$supplierA, self::$companyA));

        try { FinanceService::paySupplier(self::$companyA, self::$supplierA, '600.01', null, self::$userId); $this->fail('overpay'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('больше долга', $e->getMessage()); }

        FinanceService::reverseSupplierPayment(self::$companyA, $r['id'], self::$userId);
        $this->assertSame('1000.00', FinanceService::supplierOutstanding(self::$companyA, self::$supplierA));
        $this->assertSame($b, $this->till());
        try { FinanceService::reverseSupplierPayment(self::$companyA, $r['id'], self::$userId); $this->fail('double'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('уже сторнирован', $e->getMessage()); }
    }

    public function test09SupplierPaymentCannotExceedTill(): void
    {
        $b = $this->till();
        $needed = bcadd($b, '1', 2);
        $db = Database::getInstance();
        // Make the debt larger than the till so the till (not the debt cap) is the binding limit.
        $wh = (int)$db->query("SELECT id FROM warehouses WHERE company_id=" . self::$companyA . " LIMIT 1")->fetchColumn();
        $db->prepare(
            "INSERT INTO purchases (company_id, supplier_id, warehouse_id, purchase_number, status, payment_terms, subtotal, total_amount, created_by)
             VALUES (?, ?, ?, 'PU-FIN-2', 'confirmed', 'credit', 100000, 100000, ?)"
        )->execute([self::$companyA, self::$supplierA, $wh, self::$userId]);
        try { FinanceService::paySupplier(self::$companyA, self::$supplierA, $needed, null, self::$userId); $this->fail('till too small'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('Недостаточно', $e->getMessage()); }
        $this->assertSame($b, $this->till());
    }

    public function test10CrossTenantIsolation(): void
    {
        try { FinanceService::paySupplier(self::$companyA, self::$supplierB, '1.00', null, self::$userId); $this->fail('foreign supplier'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('не найден', $e->getMessage()); }

        $e = FinanceService::createExpense(self::$companyA, '5.00', 'Прочее', null, date('Y-m-d'), self::$userId);
        try { FinanceService::reverseExpense(self::$companyB, $e['id'], self::$userId); $this->fail('foreign expense'); }
        catch (\RuntimeException $ex) { $this->assertStringContainsString('не найден', $ex->getMessage()); }
        $this->assertNull(FinanceService::findExpense(self::$companyB, $e['id']));
        $this->assertSame('0.00', $this->till(self::$companyB));
    }

    public function test11OfficeCashPaymentEntersTillAndReversalLeaves(): void
    {
        $db = Database::getInstance();
        $inv = InvoiceService::create(self::$companyA, self::$userId, [
            'client_id' => self::$clientId,
            'items' => [['product_id' => self::$productId, 'quantity' => 3, 'unit_price' => 1000, 'discount' => 0]],
            'discount' => 0, 'paid_amount' => 0, 'payment_method' => 'cash', 'status' => 'unpaid',
            'invoice_date' => date('Y-m-d'), 'idempotency_key' => 'fin-inv-' . microtime(true),
        ]);
        $invoiceId = (int)$inv['id'];
        $b = $this->till();

        $cash = PaymentService::recordPayment(self::$companyA, $invoiceId, '1000', 'cash', self::$userId, 'fin-pay-c-' . microtime(true));
        $this->assertSame(bcadd($b, '1000', 2), $this->till(), 'cash payment enters the till');

        PaymentService::recordPayment(self::$companyA, $invoiceId, '500', 'card', self::$userId, 'fin-pay-k-' . microtime(true));
        $this->assertSame(bcadd($b, '1000', 2), $this->till(), 'card payment never touches the till');

        $rev = PaymentService::reverse(self::$companyA, (int)$cash['payment_id'], 'mistake', self::$userId);
        $this->assertGreaterThan(0, $rev['reversal_id']);
        $this->assertSame($b, $this->till(), 'reversal takes the same cash back out');
    }

    public function test12AgentCollectedPaymentDoesNotTouchCompanyCash(): void
    {
        $inv = InvoiceService::create(self::$companyA, self::$userId, [
            'client_id' => self::$clientId,
            'items' => [['product_id' => self::$productId, 'quantity' => 1, 'unit_price' => 1000, 'discount' => 0]],
            'discount' => 0, 'paid_amount' => 0, 'payment_method' => 'cash', 'status' => 'unpaid',
            'invoice_date' => date('Y-m-d'), 'idempotency_key' => 'fin-inv2-' . microtime(true),
        ]);
        $b = $this->till();
        $r = PaymentService::applyMulti(self::$companyA, self::$clientId, '300', 'cash', self::$userId, null, false);
        $this->assertSame('300.00', $r['allocated']);
        $this->assertSame($b, $this->till(), 'agent collection stays out of company cash until handover');
    }

    public function test13HandoverCreditsOnceAndIsAtomicWithAgentDebit(): void
    {
        $b = $this->till();
        $db = Database::getInstance();
        $db->beginTransaction();
        FinanceService::creditHandover($db, self::$companyA, '250.00', self::$userId, 987001);
        FinanceService::creditHandover($db, self::$companyA, '250.00', self::$userId, 987001);
        $db->commit();
        $this->assertSame(bcadd($b, '250', 2), $this->till(), 'same handover id credited once');

        $db->beginTransaction();
        FinanceService::creditHandover($db, self::$companyA, '75.00', self::$userId, 987002);
        $db->rollBack();
        $this->assertSame(bcadd($b, '250', 2), $this->till(), 'rolled-back handover leaves no cash');
    }

    public function test14LedgerInvariantsHold(): void
    {
        $db = Database::getInstance();
        $acct = (int)CashAccount::defaultForCompany(self::$companyA)['id'];
        $this->assertSame(
            '0',
            (string)$db->query("SELECT COUNT(*) FROM cash_movements WHERE amount_in < 0 OR amount_out < 0 OR (amount_in = 0 AND amount_out = 0) OR (amount_in > 0 AND amount_out > 0)")->fetchColumn()
        );
        $sum = $db->query("SELECT COALESCE(SUM(amount_in),0) - COALESCE(SUM(amount_out),0) FROM cash_movements WHERE company_id=" . self::$companyA . " AND cash_account_id={$acct}")->fetchColumn();
        $this->assertSame(number_format((float)$sum, 2, '.', ''), $this->till());
        $this->assertGreaterThanOrEqual(0.0, (float)$this->till());

        $this->expectException(\PDOException::class);
        $db->prepare("INSERT INTO cash_movements (company_id, cash_account_id, amount_in, amount_out, role, created_by) VALUES (?,?,5,5,'adjustment',?)")
           ->execute([self::$companyA, $acct, self::$userId]);
    }
}
