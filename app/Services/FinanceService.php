<?php

namespace App\Services;

use App\Core\Database;
use App\Models\CashAccount;
use App\Models\Supplier;

/**
 * PHASE 10 — company cash, expenses, supplier payments.
 *
 * Every public method opens its own transaction, writes the business row and
 * its `cash_movements` ledger row together, and is idempotent on an optional
 * client key. Nothing here edits or deletes a posted row: corrections are new
 * "storno" rows pointing back via `adjustment_of`. Existing invoice / payment
 * / return / agent-cash logic is not touched.
 */
class FinanceService
{
    public const EXPENSE_CATEGORIES = ['Транспорт', 'Аренда', 'Зарплата', 'Связь', 'Коммунальные услуги', 'Прочее'];

    /** Owner puts own money into the till (K03) — role 'adjustment', amount_in. */
    public static function deposit(int $companyId, string $amount, ?string $note, int $userId, ?string $key = null): int
    {
        self::assertPositive($amount);
        $account = CashAccount::defaultForCompany($companyId);
        return self::tx(function (\PDO $db) use ($companyId, $account, $amount, $note, $userId, $key) {
            return CashAccount::record($db, $companyId, (int)$account['id'], $amount, '0.00', 'adjustment', $userId, 'deposit', null, $note, $key);
        });
    }

    /** Owner takes money out of the till (K04) — role 'adjustment', amount_out, never below zero. */
    public static function withdraw(int $companyId, string $amount, ?string $note, int $userId, ?string $key = null): int
    {
        self::assertPositive($amount);
        if ($note === null || trim($note) === '') {
            throw new \RuntimeException('Укажите причину выдачи денег.');
        }
        $account = CashAccount::defaultForCompany($companyId);
        return self::tx(function (\PDO $db) use ($companyId, $account, $amount, $note, $userId, $key) {
            return CashAccount::record($db, $companyId, (int)$account['id'], '0.00', $amount, 'adjustment', $userId, 'withdrawal', null, $note, $key);
        });
    }

    /**
     * K09: record a physical count. difference = counted − expected(at lock time). A non-zero
     * difference is posted as a linked 'reconciliation' movement (surplus in / shortage out) and
     * needs an explanation; a zero difference is still recorded as a confirmed count.
     * @return array{id:int,number:string,expected:string,counted:string,difference:string,duplicate:bool}
     */
    public static function reconcile(int $companyId, string $counted, ?string $note, int $userId, ?string $key = null): array
    {
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $counted)) {
            throw new \RuntimeException('Укажите фактический остаток (0 или больше).');
        }
        $counted = number_format((float)$counted, 2, '.', '');
        $account = CashAccount::defaultForCompany($companyId);
        return self::tx(function (\PDO $db) use ($companyId, $account, $counted, $note, $userId, $key) {
            if ($key !== null && $key !== '') {
                $dup = $db->prepare('SELECT * FROM cash_reconciliations WHERE company_id = ? AND idempotency_key = ? LIMIT 1');
                $dup->execute([$companyId, $key]);
                if ($r = $dup->fetch()) {
                    return ['id' => (int)$r['id'], 'number' => $r['reconciliation_number'], 'expected' => $r['expected'], 'counted' => $r['counted'], 'difference' => $r['difference'], 'duplicate' => true];
                }
            }
            $db->prepare('SELECT id FROM cash_accounts WHERE id = ? AND company_id = ? FOR UPDATE')->execute([$account['id'], $companyId]);
            $expected = CashAccount::balance($companyId, (int)$account['id']);
            $diff = bcsub($counted, $expected, 2);
            if (bccomp($diff, '0', 2) !== 0 && ($note === null || trim($note) === '')) {
                throw new \RuntimeException('Есть расхождение ' . $diff . ' с. — укажите причину.');
            }
            $number = self::reserveNumber($db, $companyId, 'next_cash_reconciliation_number', 'CR-');
            $db->prepare(
                'INSERT INTO cash_reconciliations (company_id, cash_account_id, reconciliation_number, expected, counted, difference, note, idempotency_key, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$companyId, $account['id'], $number, $expected, $counted, $diff, $note ?: null, $key ?: null, $userId]);
            $id = (int)$db->lastInsertId();
            if (bccomp($diff, '0', 2) > 0) {
                CashAccount::record($db, $companyId, (int)$account['id'], $diff, '0.00', 'reconciliation', $userId, 'cash_reconciliation', $id, $note);
            } elseif (bccomp($diff, '0', 2) < 0) {
                CashAccount::record($db, $companyId, (int)$account['id'], '0.00', ltrim($diff, '-'), 'reconciliation', $userId, 'cash_reconciliation', $id, $note);
            }
            return ['id' => $id, 'number' => $number, 'expected' => $expected, 'counted' => $counted, 'difference' => $diff, 'duplicate' => false];
        });
    }

    public static function reconciliations(int $companyId, int $limit = 30): array
    {
        $st = Database::getInstance()->prepare('SELECT * FROM cash_reconciliations WHERE company_id = ? ORDER BY id DESC LIMIT ' . (int)$limit);
        $st->execute([$companyId]);
        return $st->fetchAll();
    }

    /** Called from AgentCashService::confirmHandover inside ITS transaction — credits company cash. */
    public static function creditHandover(\PDO $db, int $companyId, string $amount, int $userId, int $handoverId): int
    {
        $account = CashAccount::defaultForCompany($companyId);
        return CashAccount::record(
            $db, $companyId, (int)$account['id'], $amount, '0.00', 'handover_in', $userId,
            'agent_cash_handover', $handoverId, null, 'handover-in:' . $handoverId
        );
    }

    /**
     * A client's CASH payment received at the office goes into the till, inside the payment's own
     * transaction. Card/bank/transfer never touch physical cash. Agent-collected payments are not
     * passed here (PaymentService $toCompanyCash=false) — they reach company cash only at handover.
     */
    public static function creditClientPayment(\PDO $db, int $companyId, string $method, string $amount, int $userId, int $paymentId): void
    {
        if ($method !== 'cash' || bccomp($amount, '0', 2) <= 0) {
            return;
        }
        $account = CashAccount::defaultForCompany($companyId);
        CashAccount::record(
            $db, $companyId, (int)$account['id'], $amount, '0.00', 'payment_in', $userId,
            'client_payment', $paymentId, null, 'client-payment:' . $paymentId
        );
    }

    /** Reversal of a payment that actually entered the till takes the same cash back out. No-op otherwise. */
    public static function reverseClientPayment(\PDO $db, int $companyId, int $paymentId, int $userId, int $reversalId): void
    {
        $st = $db->prepare(
            "SELECT id, cash_account_id, amount_in FROM cash_movements
             WHERE company_id = ? AND ref_type = 'client_payment' AND ref_id = ? AND role = 'payment_in' LIMIT 1"
        );
        $st->execute([$companyId, $paymentId]);
        $orig = $st->fetch();
        if (!$orig) {
            return;
        }
        try {
            CashAccount::record(
                $db, $companyId, (int)$orig['cash_account_id'], '0.00', (string)$orig['amount_in'], 'payment_in', $userId,
                'client_payment_reversal', $reversalId, 'Сторно платежа #' . $paymentId,
                'client-payment-rev:' . $paymentId, (int)$orig['id']
            );
        } catch (\RuntimeException $e) {
            throw new PaymentException(PaymentService::ERR_UNREVERSIBLE, 'Сторно невозможно: ' . $e->getMessage() . ' Сначала внесите деньги в кассу.');
        }
    }

    /** @return array{id:int,expense_number:string,duplicate:bool} */
    public static function createExpense(
        int $companyId, string $amount, string $category, ?string $note, string $date, int $userId, ?string $key = null
    ): array {
        self::assertPositive($amount);
        $category = trim($category);
        if ($category === '' || mb_strlen($category) > 80) {
            throw new \RuntimeException('Укажите категорию расхода.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
            throw new \RuntimeException('Некорректная дата расхода.');
        }
        $account = CashAccount::defaultForCompany($companyId);

        return self::tx(function (\PDO $db) use ($companyId, $account, $amount, $category, $note, $date, $userId, $key) {
            if ($key !== null && $key !== '') {
                $dup = $db->prepare('SELECT id, expense_number FROM expenses WHERE company_id = ? AND idempotency_key = ? LIMIT 1');
                $dup->execute([$companyId, $key]);
                if ($row = $dup->fetch()) {
                    return ['id' => (int)$row['id'], 'expense_number' => $row['expense_number'], 'duplicate' => true];
                }
            }
            $number = self::reserveNumber($db, $companyId, 'next_expense_number', 'EXP-');
            $db->prepare(
                'INSERT INTO expenses (company_id, expense_number, cash_account_id, amount, category, note, expense_date, idempotency_key, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$companyId, $number, $account['id'], $amount, $category, $note ?: null, $date, $key ?: null, $userId]);
            $id = (int)$db->lastInsertId();
            CashAccount::record($db, $companyId, (int)$account['id'], '0.00', $amount, 'expense', $userId, 'expense', $id, $category);
            return ['id' => $id, 'expense_number' => $number, 'duplicate' => false];
        });
    }

    /** Storno: a new expense row (negative effect = cash back in) linked to the original. One reversal per expense. */
    public static function reverseExpense(int $companyId, int $expenseId, int $userId): int
    {
        return self::tx(function (\PDO $db) use ($companyId, $expenseId, $userId) {
            $st = $db->prepare('SELECT * FROM expenses WHERE id = ? AND company_id = ? FOR UPDATE');
            $st->execute([$expenseId, $companyId]);
            $orig = $st->fetch();
            if (!$orig) {
                throw new \RuntimeException('Расход не найден.');
            }
            if ($orig['adjustment_of'] !== null) {
                throw new \RuntimeException('Сторно-запись нельзя сторнировать повторно.');
            }
            $already = $db->prepare('SELECT id FROM expenses WHERE company_id = ? AND adjustment_of = ? LIMIT 1');
            $already->execute([$companyId, $expenseId]);
            if ($already->fetchColumn()) {
                throw new \RuntimeException('Этот расход уже сторнирован.');
            }
            $number = self::reserveNumber($db, $companyId, 'next_expense_number', 'EXP-');
            $db->prepare(
                'INSERT INTO expenses (company_id, expense_number, cash_account_id, amount, category, note, expense_date, adjustment_of, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, CURDATE(), ?, ?)'
            )->execute([$companyId, $number, $orig['cash_account_id'], $orig['amount'], $orig['category'], 'Сторно ' . $orig['expense_number'], $expenseId, $userId]);
            $revId = (int)$db->lastInsertId();
            CashAccount::record(
                $db, $companyId, (int)$orig['cash_account_id'], (string)$orig['amount'], '0.00', 'expense', $userId,
                'expense', $revId, 'Сторно ' . $orig['expense_number'], null, null
            );
            return $revId;
        });
    }

    public static function listExpenses(int $companyId, ?string $category = null, ?string $from = null, ?string $to = null, int $limit = 200): array
    {
        $db = Database::getInstance();
        $sql = 'SELECT e.*, (SELECT r.id FROM expenses r WHERE r.company_id = e.company_id AND r.adjustment_of = e.id LIMIT 1) AS reversed_by
                FROM expenses e WHERE e.company_id = ?';
        $params = [$companyId];
        if ($category !== null && $category !== '') { $sql .= ' AND e.category = ?'; $params[] = $category; }
        if ($from !== null && $from !== '') { $sql .= ' AND e.expense_date >= ?'; $params[] = $from; }
        if ($to !== null && $to !== '') { $sql .= ' AND e.expense_date <= ?'; $params[] = $to; }
        $sql .= ' ORDER BY e.id DESC LIMIT ' . (int)$limit;
        $st = $db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function findExpense(int $companyId, int $id): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT e.*, ca.name AS account_name,
                    (SELECT r.id FROM expenses r WHERE r.company_id = e.company_id AND r.adjustment_of = e.id LIMIT 1) AS reversed_by
             FROM expenses e JOIN cash_accounts ca ON ca.id = e.cash_account_id
             WHERE e.id = ? AND e.company_id = ? LIMIT 1'
        );
        $st->execute([$id, $companyId]);
        return $st->fetch() ?: null;
    }

    /** Net expense total: originals minus their reversals, optionally within a date range. */
    public static function expenseTotal(int $companyId, ?string $from = null, ?string $to = null): string
    {
        $db = Database::getInstance();
        $sql = 'SELECT COALESCE(SUM(CASE WHEN adjustment_of IS NULL THEN amount ELSE -amount END), 0) FROM expenses WHERE company_id = ?';
        $params = [$companyId];
        if ($from) { $sql .= ' AND expense_date >= ?'; $params[] = $from; }
        if ($to) { $sql .= ' AND expense_date <= ?'; $params[] = $to; }
        $st = $db->prepare($sql);
        $st->execute($params);
        return number_format((float)$st->fetchColumn(), 2, '.', '');
    }

    /** @return array{id:int,payment_number:string,duplicate:bool} */
    public static function paySupplier(
        int $companyId, int $supplierId, string $amount, ?string $note, int $userId, ?string $key = null
    ): array {
        self::assertPositive($amount);
        if (!Supplier::findForCompany($supplierId, $companyId)) {
            throw new \RuntimeException('Поставщик не найден.');
        }
        $account = CashAccount::defaultForCompany($companyId);

        return self::tx(function (\PDO $db) use ($companyId, $supplierId, $account, $amount, $note, $userId, $key) {
            if ($key !== null && $key !== '') {
                $dup = $db->prepare('SELECT id, payment_number FROM supplier_payments WHERE company_id = ? AND idempotency_key = ? LIMIT 1');
                $dup->execute([$companyId, $key]);
                if ($row = $dup->fetch()) {
                    return ['id' => (int)$row['id'], 'payment_number' => $row['payment_number'], 'duplicate' => true];
                }
            }
            // Serialize concurrent payments to one supplier so the overpayment check cannot race.
            $db->prepare('SELECT id FROM suppliers WHERE id = ? AND company_id = ? FOR UPDATE')->execute([$supplierId, $companyId]);
            $outstanding = self::supplierOutstanding($companyId, $supplierId);
            if (bccomp($amount, $outstanding, 2) > 0) {
                throw new \RuntimeException('Сумма больше долга поставщику: к оплате ' . $outstanding . ' с.');
            }
            $number = self::reserveNumber($db, $companyId, 'next_supplier_payment_number', 'SP-');
            $db->prepare(
                'INSERT INTO supplier_payments (company_id, supplier_id, payment_number, cash_account_id, amount, note, idempotency_key, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$companyId, $supplierId, $number, $account['id'], $amount, $note ?: null, $key ?: null, $userId]);
            $id = (int)$db->lastInsertId();
            CashAccount::record($db, $companyId, (int)$account['id'], '0.00', $amount, 'supplier_payment', $userId, 'supplier_payment', $id, $note);
            return ['id' => $id, 'payment_number' => $number, 'duplicate' => false];
        });
    }

    public static function reverseSupplierPayment(int $companyId, int $paymentId, int $userId): int
    {
        return self::tx(function (\PDO $db) use ($companyId, $paymentId, $userId) {
            $st = $db->prepare('SELECT * FROM supplier_payments WHERE id = ? AND company_id = ? FOR UPDATE');
            $st->execute([$paymentId, $companyId]);
            $orig = $st->fetch();
            if (!$orig) {
                throw new \RuntimeException('Платёж не найден.');
            }
            if ($orig['adjustment_of'] !== null) {
                throw new \RuntimeException('Сторно-запись нельзя сторнировать повторно.');
            }
            $already = $db->prepare('SELECT id FROM supplier_payments WHERE company_id = ? AND adjustment_of = ? LIMIT 1');
            $already->execute([$companyId, $paymentId]);
            if ($already->fetchColumn()) {
                throw new \RuntimeException('Этот платёж уже сторнирован.');
            }
            $number = self::reserveNumber($db, $companyId, 'next_supplier_payment_number', 'SP-');
            $db->prepare(
                'INSERT INTO supplier_payments (company_id, supplier_id, payment_number, cash_account_id, amount, note, adjustment_of, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$companyId, $orig['supplier_id'], $number, $orig['cash_account_id'], $orig['amount'], 'Сторно ' . $orig['payment_number'], $paymentId, $userId]);
            $revId = (int)$db->lastInsertId();
            CashAccount::record(
                $db, $companyId, (int)$orig['cash_account_id'], (string)$orig['amount'], '0.00', 'supplier_payment', $userId,
                'supplier_payment', $revId, 'Сторно ' . $orig['payment_number']
            );
            return $revId;
        });
    }

    public static function supplierPayments(int $companyId, int $supplierId, int $limit = 50): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT sp.*, (SELECT r.id FROM supplier_payments r WHERE r.company_id = sp.company_id AND r.adjustment_of = sp.id LIMIT 1) AS reversed_by
             FROM supplier_payments sp WHERE sp.company_id = ? AND sp.supplier_id = ? ORDER BY sp.id DESC LIMIT ' . (int)$limit
        );
        $st->execute([$companyId, $supplierId]);
        return $st->fetchAll();
    }

    /** Net paid to a supplier = payments minus their storno rows. */
    public static function supplierPaid(int $companyId, int $supplierId): string
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT COALESCE(SUM(CASE WHEN adjustment_of IS NULL THEN amount ELSE -amount END), 0)
             FROM supplier_payments WHERE company_id = ? AND supplier_id = ?'
        );
        $st->execute([$companyId, $supplierId]);
        return number_format((float)$st->fetchColumn(), 2, '.', '');
    }

    /** Purchases on credit terms (existing aggregate) minus real payments made. Never below zero. */
    public static function supplierOutstanding(int $companyId, int $supplierId): string
    {
        return Supplier::payable($supplierId, $companyId);
    }

    /**
     * Per-purchase view of supplier-level payments for the printed document: net payments are
     * allocated FIFO (oldest confirmed credit purchase first, same rule as client debts) — derived
     * from real rows, never invented. Paid-on-receipt purchases are the user's own declaration.
     *
     * @return array{paid:string,debt:string}
     */
    public static function purchasePaidDebt(int $companyId, array $purchase): array
    {
        $total = number_format((float)$purchase['total_amount'], 2, '.', '');
        if (($purchase['status'] ?? '') !== 'confirmed') {
            return ['paid' => '0.00', 'debt' => '0.00'];
        }
        if (($purchase['payment_terms'] ?? 'credit') === 'paid') {
            return ['paid' => $total, 'debt' => '0.00'];
        }
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT id, total_amount FROM purchases
             WHERE company_id = ? AND supplier_id = ? AND status = 'confirmed' AND payment_terms = 'credit' ORDER BY id"
        );
        $st->execute([$companyId, (int)$purchase['supplier_id']]);
        $pool = self::supplierPaid($companyId, (int)$purchase['supplier_id']);
        foreach ($st->fetchAll() as $row) {
            $take = bccomp($pool, (string)$row['total_amount'], 2) < 0 ? $pool : (string)$row['total_amount'];
            if (bccomp($take, '0', 2) < 0) { $take = '0.00'; }
            if ((int)$row['id'] === (int)$purchase['id']) {
                return ['paid' => number_format((float)$take, 2, '.', ''), 'debt' => bcsub($total, number_format((float)$take, 2, '.', ''), 2)];
            }
            $pool = bcsub($pool, $take, 2);
        }
        return ['paid' => '0.00', 'debt' => $total];
    }

    private static function assertPositive(string $amount): void
    {
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $amount) || bccomp($amount, '0', 2) <= 0) {
            throw new \RuntimeException('Сумма должна быть больше 0.');
        }
    }

    private static function reserveNumber(\PDO $db, int $companyId, string $column, string $prefix): string
    {
        $lock = $db->prepare("SELECT {$column} FROM companies WHERE id = ? FOR UPDATE");
        $lock->execute([$companyId]);
        $next = (int)$lock->fetchColumn();
        if ($next <= 0) { $next = 1; }
        $db->prepare("UPDATE companies SET {$column} = {$column} + 1 WHERE id = ?")->execute([$companyId]);
        return $prefix . str_pad((string)$next, 6, '0', STR_PAD_LEFT);
    }

    private static function tx(callable $fn)
    {
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $result = $fn($db);
            $db->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }
    }
}
