<?php

namespace App\Services;

use App\Core\Database;
use App\Services\ActivityLogger;
use App\Services\InvoiceCalculationService as Calc;
use PDO;

/**
 * Atomic payment handling.
 *
 * Called from DebtController, InvoiceController and TelegramBotController so
 * Web/API/Telegram share one financial path. Closes R-045.
 *
 * Idempotency has two tiers:
 *   - Volatile (per-process cache) when the `payments.idempotency_key` DB column is absent.
 *   - Permanent (DB filtered-unique on (company_id, idempotency_key)) once migration 027 ships;
 *     the service probes for the column at runtime so the code works in both states.
 */
class PaymentService
{
    public const ALLOWED_METHODS = ['cash', 'card', 'bank', 'transfer', 'other'];

    public const ERR_INVOICE_NOT_FOUND = 'INVOICE_NOT_FOUND';
    public const ERR_INVOICE_CANCELLED = 'INVOICE_CANCELLED';
    public const ERR_NON_POSITIVE      = 'AMOUNT_NON_POSITIVE';
    public const ERR_OVERPAYMENT       = 'OVERPAYMENT';
    public const ERR_IDEM_CONFLICT     = 'IDEMPOTENCY_CONFLICT';
    public const ERR_PAYMENT_NOT_FOUND = 'PAYMENT_NOT_FOUND';
    public const ERR_ALREADY_REVERSED  = 'ALREADY_REVERSED';
    public const ERR_UNREVERSIBLE      = 'UNREVERSIBLE';
    public const ERR_NO_DEBT           = 'NO_OPEN_DEBT';
    public const ERR_REASON_REQUIRED   = 'REASON_REQUIRED';

    /** In-process volatile idempotency cache. */
    private static array $volatileIdem = [];

    private static ?bool $hasIdemColumn = null;

    /**
     * Test-only fault injection hook. When set to a tag name, PaymentService
     * throws at the matching point inside the transaction. Production callers
     * never set this; it exists so rollback invariants can be exercised.
     */
    public static ?string $faultAt = null;

    /**
     * Record a payment against an invoice under a single DB transaction.
     *
     * @throws PaymentException on any business-rule failure (code = one of ERR_*).
     * @return array{
     *   payment_id:int, invoice_id:int, amount:string, new_paid:string, new_debt:string,
     *   new_status:string, idempotent_replay:bool
     * }
     */
    public static function recordPayment(
        int $companyId,
        int $invoiceId,
        string|float|int $amount,
        string $method,
        int $userId,
        ?string $idempotencyKey = null,
        ?string $note = null,
        bool $toCompanyCash = true
    ): array {
        $amount = Calc::normalize($amount);
        if (!in_array($method, self::ALLOWED_METHODS, true)) {
            $method = 'cash';
        }
        if (Calc::isNonPositive($amount)) {
            throw new PaymentException(self::ERR_NON_POSITIVE, 'Сумма должна быть больше 0.');
        }

        // Fail-closed: refuse to touch money in production if the permanent
        // idempotency schema (migration 027) is not present. Non-prod envs
        // get a logged warning and keep working so dev stays unblocked.
        FinancialSchemaGuard::assertReady();

        // Volatile idempotency replay (cheap short-circuit before the lock).
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $cacheKey = $companyId . '|' . $idempotencyKey;
            if (isset(self::$volatileIdem[$cacheKey])) {
                $prior = self::$volatileIdem[$cacheKey];
                // Reject replays with a different payload.
                if ($prior['invoice_id'] !== $invoiceId
                    || bccomp($prior['amount'], $amount, Calc::SCALE) !== 0) {
                    throw new PaymentException(self::ERR_IDEM_CONFLICT, 'Idempotency ключ занят другой операцией.');
                }
                $prior['idempotent_replay'] = true;
                return $prior;
            }
        }

        $db = Database::getInstance();
        $hasCol = self::hasIdempotencyColumn($db);

        // Permanent idempotency: look up existing payment by key before opening the tx.
        if ($idempotencyKey !== null && $idempotencyKey !== '' && $hasCol) {
            $stmt = $db->prepare(
                "SELECT id, invoice_id, amount FROM payments
                 WHERE company_id = ? AND idempotency_key = ? LIMIT 1"
            );
            $stmt->execute([$companyId, $idempotencyKey]);
            $existing = $stmt->fetch();
            if ($existing) {
                if ((int)$existing['invoice_id'] !== $invoiceId
                    || bccomp(Calc::normalize($existing['amount']), $amount, Calc::SCALE) !== 0) {
                    throw new PaymentException(self::ERR_IDEM_CONFLICT, 'Idempotency ключ занят другой операцией.');
                }
                // Fetch current invoice state for a consistent reply.
                $inv = self::fetchInvoiceForCompany($db, $companyId, $invoiceId, forUpdate: false);
                return [
                    'payment_id'        => (int)$existing['id'],
                    'invoice_id'        => $invoiceId,
                    'amount'            => $amount,
                    'new_paid'          => Calc::normalize($inv['paid_amount'] ?? '0'),
                    'new_debt'          => Calc::normalize($inv['debt_amount'] ?? '0'),
                    'new_status'        => (string)($inv['status'] ?? 'unpaid'),
                    'idempotent_replay' => true,
                ];
            }
        }

        $db->beginTransaction();
        try {
            $inv = self::fetchInvoiceForCompany($db, $companyId, $invoiceId, forUpdate: true);
            if (!$inv) {
                throw new PaymentException(self::ERR_INVOICE_NOT_FOUND, 'Накладная не найдена.');
            }

            // Permanent idempotency re-check INSIDE the tx, after FOR UPDATE.
            // A concurrent worker that was waiting on this lock will reach here
            // only after the winner committed, so the winner's payment row is
            // now visible with its idempotency_key. We replay it instead of
            // raising OVERPAYMENT on the already-reduced debt.
            if ($idempotencyKey !== null && $idempotencyKey !== '' && $hasCol) {
                $probe = $db->prepare(
                    "SELECT id, invoice_id, amount FROM payments
                     WHERE company_id = ? AND idempotency_key = ? LIMIT 1"
                );
                $probe->execute([$companyId, $idempotencyKey]);
                $priorRow = $probe->fetch();
                if ($priorRow) {
                    if ((int)$priorRow['invoice_id'] !== $invoiceId
                        || bccomp(Calc::normalize($priorRow['amount']), $amount, Calc::SCALE) !== 0) {
                        throw new PaymentException(self::ERR_IDEM_CONFLICT, 'Idempotency ключ занят другой операцией.');
                    }
                    $db->commit();
                    $replay = [
                        'payment_id'        => (int)$priorRow['id'],
                        'invoice_id'        => $invoiceId,
                        'amount'            => $amount,
                        'new_paid'          => Calc::normalize((string)$inv['paid_amount']),
                        'new_debt'          => Calc::normalize((string)$inv['debt_amount']),
                        'new_status'        => (string)$inv['status'],
                        'idempotent_replay' => true,
                    ];
                    self::$volatileIdem[$companyId . '|' . $idempotencyKey] = $replay;
                    return $replay;
                }
            }

            if (($inv['status'] ?? '') === 'cancelled' || ($inv['deleted_at'] ?? null) !== null) {
                throw new PaymentException(self::ERR_INVOICE_CANCELLED, 'Накладная отменена или удалена.');
            }
            $maxDebt = Calc::normalize($inv['debt_amount'] ?? '0');
            if (Calc::isOverpayment($amount, $maxDebt)) {
                throw new PaymentException(self::ERR_OVERPAYMENT, 'Сумма превышает долг по накладной.');
            }

            $cols = 'company_id, invoice_id, client_id, amount, payment_method, created_by';
            $vals = '?, ?, ?, ?, ?, ?';
            $args = [$companyId, $invoiceId, $inv['client_id'], $amount, $method, $userId];
            if ($note !== null && $note !== '') {
                $cols .= ', note';
                $vals .= ', ?';
                $args[] = $note;
            }
            if ($hasCol && $idempotencyKey !== null && $idempotencyKey !== '') {
                $cols .= ', idempotency_key';
                $vals .= ', ?';
                $args[] = $idempotencyKey;
            }
            $ins = $db->prepare("INSERT INTO payments ({$cols}) VALUES ({$vals})");
            $ins->execute($args);
            $paymentId = (int)$db->lastInsertId();
            if ($toCompanyCash) {
                FinanceService::creditClientPayment($db, $companyId, $method, $amount, $userId, $paymentId);
            }

            if (self::$faultAt === 'after_payment_insert') {
                throw new \RuntimeException('injected-fault-after-payment-insert');
            }

            [$newPaid, $newDebt, $status] = Calc::applyPayment(
                (string)$inv['total'],
                (string)$inv['paid_amount'],
                $amount
            );

            $db->prepare(
                "UPDATE invoices SET paid_amount=?, debt_amount=?, payment_status=?, status=?, updated_at=NOW()
                 WHERE id=?"
            )->execute([$newPaid, $newDebt, $status, $status, $invoiceId]);

            $db->commit();
        } catch (\PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            // Permanent idempotency index collision on race.
            if ($e->getCode() === '23000' && $idempotencyKey !== null && $hasCol) {
                throw new PaymentException(self::ERR_IDEM_CONFLICT, 'Параллельный запрос с тем же idempotency ключом.');
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        ActivityLogger::log('debt_payment', $companyId, $userId, 'invoice', $invoiceId, ['amount' => $amount]);

        $result = [
            'payment_id'        => $paymentId,
            'invoice_id'        => $invoiceId,
            'amount'            => $amount,
            'new_paid'          => $newPaid,
            'new_debt'          => $newDebt,
            'new_status'        => $status,
            'idempotent_replay' => false,
        ];

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            self::$volatileIdem[$companyId . '|' . $idempotencyKey] = $result;
        }
        return $result;
    }

    /**
     * Multi-invoice allocation (FIFO by invoice_date, id). Creates one `payments`
     * row per invoice the money lands against, all sharing a `batch_id` for
     * audit traceability. Leftover is returned in `leftover` — callers decide
     * whether to open an advance (D-030 — Phase 07.4) or refund cash.
     */
    public static function applyMulti(
        int $companyId,
        int $clientId,
        string|float|int $amount,
        string $method,
        int $userId,
        ?string $idempotencyKey = null,
        bool $toCompanyCash = true
    ): array {
        $amount = Calc::normalize($amount);
        if (!in_array($method, self::ALLOWED_METHODS, true)) { $method = 'cash'; }
        if (Calc::isNonPositive($amount)) {
            throw new PaymentException(self::ERR_NON_POSITIVE, 'Сумма должна быть больше 0.');
        }
        FinancialSchemaGuard::assertReady();

        $db = Database::getInstance();
        $hasBatch = self::hasBatchColumn($db);
        $batchId = 'B-' . bin2hex(random_bytes(6));
        $allocations = [];
        $remaining = $amount;

        $db->beginTransaction();
        try {
            // Lock all open invoices for this client FIFO.
            $openSt = $db->prepare(
                "SELECT id, total, paid_amount, debt_amount, status, deleted_at, invoice_date
                 FROM invoices
                 WHERE company_id = ? AND client_id = ? AND deleted_at IS NULL
                   AND status IN ('unpaid','partial')
                 ORDER BY invoice_date ASC, id ASC
                 FOR UPDATE"
            );
            $openSt->execute([$companyId, $clientId]);
            $openInvoices = $openSt->fetchAll();
            if (empty($openInvoices)) {
                throw new PaymentException(self::ERR_NO_DEBT, 'У клиента нет открытых накладных.');
            }

            foreach ($openInvoices as $inv) {
                if (bccomp($remaining, '0', Calc::SCALE) <= 0) { break; }
                $debt = Calc::normalize($inv['debt_amount']);
                $take = bccomp($remaining, $debt, Calc::SCALE) < 0 ? $remaining : $debt;
                if (bccomp($take, '0', Calc::SCALE) <= 0) { continue; }

                $cols = 'company_id, invoice_id, client_id, amount, payment_method, source, created_by';
                $placeholders = '?, ?, ?, ?, ?, ?, ?';
                $args = [$companyId, (int)$inv['id'], $clientId, $take, $method, 'cash', $userId];
                if ($hasBatch) {
                    $cols .= ', batch_id';
                    $placeholders .= ', ?';
                    $args[] = $batchId;
                }
                $db->prepare("INSERT INTO payments ({$cols}) VALUES ({$placeholders})")->execute($args);
                $paymentId = (int)$db->lastInsertId();
                if ($toCompanyCash) {
                    FinanceService::creditClientPayment($db, $companyId, $method, $take, $userId, $paymentId);
                }

                [$newPaid, $newDebt, $status] = Calc::applyPayment(
                    (string)$inv['total'], (string)$inv['paid_amount'], $take
                );
                $db->prepare(
                    "UPDATE invoices SET paid_amount=?, debt_amount=?, payment_status=?, status=?, updated_at=NOW() WHERE id=?"
                )->execute([$newPaid, $newDebt, $status, $status, (int)$inv['id']]);

                $allocations[] = [
                    'invoice_id' => (int)$inv['id'],
                    'payment_id' => $paymentId,
                    'amount'     => $take,
                    'new_debt'   => $newDebt,
                    'new_status' => $status,
                ];
                $remaining = bcsub($remaining, $take, Calc::SCALE);
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        ActivityLogger::log('debt_bulk_apply', $companyId, $userId, 'client', $clientId, [
            'batch_id' => $batchId,
            'amount'   => $amount,
            'allocated' => bcsub($amount, $remaining, Calc::SCALE),
            'leftover' => $remaining,
            'allocations' => $allocations,
        ]);

        return [
            'batch_id'   => $batchId,
            'amount'     => $amount,
            'allocated'  => bcsub($amount, $remaining, Calc::SCALE),
            'leftover'   => $remaining,
            'allocations' => $allocations,
        ];
    }

    /**
     * Reverse a prior cash/card/bank payment. Writes a sibling payments row
     * with `source='reversal'`, negative amount, `reverses_payment_id` linking
     * the original. The original row stays intact — no financial history is
     * ever deleted. One reversal per original, enforced by DB UNIQUE
     * `uq_payments_reverses_single` + a pre-check inside the FOR UPDATE tx.
     */
    public static function reverse(
        int $companyId,
        int $paymentId,
        string $reason,
        int $userId
    ): array {
        $reason = trim($reason);
        if ($reason === '') {
            throw new PaymentException(self::ERR_REASON_REQUIRED, 'Укажите причину сторнирования.');
        }
        FinancialSchemaGuard::assertReady();

        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            // Lock the original row.
            $st = $db->prepare(
                "SELECT id, company_id, invoice_id, client_id, amount, payment_method, source, return_id, reverses_payment_id
                 FROM payments WHERE id = ? AND company_id = ? LIMIT 1 FOR UPDATE"
            );
            $st->execute([$paymentId, $companyId]);
            $original = $st->fetch();
            if (!$original) {
                throw new PaymentException(self::ERR_PAYMENT_NOT_FOUND, 'Платёж не найден.');
            }
            if (in_array((string)$original['source'], ['return_credit','reversal','advance'], true)) {
                throw new PaymentException(self::ERR_UNREVERSIBLE, 'Можно сторнировать только денежный платёж (cash/card/bank/transfer).');
            }
            // Prior reversal check.
            $check = $db->prepare(
                "SELECT id FROM payments WHERE company_id = ? AND reverses_payment_id = ? LIMIT 1 FOR UPDATE"
            );
            $check->execute([$companyId, $paymentId]);
            if ($check->fetch()) {
                throw new PaymentException(self::ERR_ALREADY_REVERSED, 'Этот платёж уже сторнирован.');
            }

            // Lock the invoice so paid_amount update is race-safe.
            $invSt = $db->prepare(
                "SELECT id, total, paid_amount, debt_amount, status FROM invoices
                 WHERE id = ? AND company_id = ? LIMIT 1 FOR UPDATE"
            );
            $invSt->execute([(int)$original['invoice_id'], $companyId]);
            $inv = $invSt->fetch();
            if (!$inv) {
                throw new PaymentException(self::ERR_INVOICE_NOT_FOUND, 'Накладная не найдена.');
            }

            $origAmount = Calc::normalize($original['amount']);
            $revAmount  = bcmul('-1', $origAmount, Calc::SCALE);

            $insCols = 'company_id, invoice_id, client_id, amount, payment_method, source, reverses_payment_id, note, created_by';
            $placeholders = '?, ?, ?, ?, ?, ?, ?, ?, ?';
            $args = [
                $companyId, (int)$original['invoice_id'], (int)$original['client_id'],
                $revAmount, (string)$original['payment_method'], 'reversal', $paymentId,
                'Reversal of payment #' . $paymentId . ': ' . $reason, $userId,
            ];
            try {
                $db->prepare("INSERT INTO payments ({$insCols}) VALUES ({$placeholders})")->execute($args);
            } catch (\PDOException $e) {
                if ($e->getCode() === '23000') {
                    throw new PaymentException(self::ERR_ALREADY_REVERSED, 'Этот платёж уже сторнирован.');
                }
                throw $e;
            }
            $reversalId = (int)$db->lastInsertId();
            FinanceService::reverseClientPayment($db, $companyId, $paymentId, $userId, $reversalId);

            $newPaid = bcsub(Calc::normalize($inv['paid_amount']), $origAmount, Calc::SCALE);
            if (bccomp($newPaid, '0', Calc::SCALE) < 0) { $newPaid = '0.00'; }
            $newDebt = bcsub(Calc::normalize($inv['total']), $newPaid, Calc::SCALE);
            if (bccomp($newDebt, '0', Calc::SCALE) < 0) { $newDebt = '0.00'; }
            $newStatus = bccomp($newDebt, '0', Calc::SCALE) <= 0
                ? 'paid'
                : (bccomp($newPaid, '0', Calc::SCALE) > 0 ? 'partial' : 'unpaid');

            $db->prepare(
                "UPDATE invoices SET paid_amount=?, debt_amount=?, payment_status=?, status=?, updated_at=NOW() WHERE id=?"
            )->execute([$newPaid, $newDebt, $newStatus, $newStatus, (int)$inv['id']]);

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        ActivityLogger::log('payment_reversed', $companyId, $userId, 'payment', $paymentId, [
            'reason'       => $reason,
            'reversal_id'  => $reversalId,
            'invoice_id'   => (int)$original['invoice_id'],
            'amount'       => $origAmount,
            'new_debt'     => $newDebt,
            'new_status'   => $newStatus,
        ]);

        return [
            'reversal_id' => $reversalId,
            'invoice_id'  => (int)$original['invoice_id'],
            'original_payment_id' => $paymentId,
            'amount'      => $origAmount,
            'new_debt'    => $newDebt,
            'new_status'  => $newStatus,
        ];
    }

    private static ?bool $hasBatchCol = null;
    private static function hasBatchColumn(PDO $db): bool
    {
        if (self::$hasBatchCol !== null) { return self::$hasBatchCol; }
        $st = $db->prepare(
            "SELECT 1 FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'payments' AND column_name = 'batch_id'
             LIMIT 1"
        );
        $st->execute();
        self::$hasBatchCol = (bool)$st->fetchColumn();
        return self::$hasBatchCol;
    }

    public static function resetVolatileCache(): void
    {
        self::$volatileIdem = [];
        self::$hasIdemColumn = null;
        self::$hasBatchCol = null;
    }

    private static function fetchInvoiceForCompany(PDO $db, int $companyId, int $invoiceId, bool $forUpdate): ?array
    {
        $sql = "SELECT id, company_id, client_id, total, paid_amount, debt_amount, status, deleted_at
                FROM invoices
                WHERE id = ? AND company_id = ?
                LIMIT 1";
        if ($forUpdate) {
            $sql .= " FOR UPDATE";
        }
        $st = $db->prepare($sql);
        $st->execute([$invoiceId, $companyId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    private static function hasIdempotencyColumn(PDO $db): bool
    {
        if (self::$hasIdemColumn !== null) {
            return self::$hasIdemColumn;
        }
        $st = $db->prepare(
            "SELECT 1 FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'payments' AND column_name = 'idempotency_key'
             LIMIT 1"
        );
        $st->execute();
        self::$hasIdemColumn = (bool)$st->fetchColumn();
        return self::$hasIdemColumn;
    }
}

/** Thrown by PaymentService on business-rule failure. `getCode()` returns a stable short tag. */
class PaymentException extends \RuntimeException
{
    public function __construct(string $tag, string $humanMessage)
    {
        parent::__construct($humanMessage, 0);
        $this->tag = $tag;
    }
    public string $tag;
    public function getTag(): string { return $this->tag; }
}
