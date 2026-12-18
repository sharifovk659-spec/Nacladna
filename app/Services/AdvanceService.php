<?php

namespace App\Services;

use App\Core\Database;
use App\Services\InvoiceCalculationService as Calc;
use PDO;

/**
 * Phase 07.4 — Client advances.
 *
 * `deposit`  — client puts money in without an invoice (or we convert an
 *              overpayment / return-overflow into an advance row).
 * `allocate` — spend an active advance against an invoice. Atomic, row-locks
 *              the advance and the invoice, writes a `payments` row with
 *              `source='advance_use'` (never cash), decrements `remaining`
 *              and advances `status→exhausted` when it hits zero.
 *
 * Invariants:
 *   • `remaining ≥ 0` after every operation.
 *   • Σ `advance_allocations.amount` for an advance ≤ `amount_initial`.
 *   • `source='advance_use'` rows are ledger-only — they do NOT count in
 *     `total_cash_in`. Dashboard already filters by `source`.
 *   • One-reversal-per-original still enforced by PaymentService; advance-use
 *     rows are not reversible as cash (they would need an un-allocate, which
 *     reopens the advance — a Phase-11-redesign nicety).
 */
class AdvanceService
{
    public const ERR_INVALID_AMOUNT     = 'INVALID_AMOUNT';
    public const ERR_INSUFFICIENT       = 'INSUFFICIENT_ADVANCE';
    public const ERR_ADVANCE_NOT_FOUND  = 'ADVANCE_NOT_FOUND';
    public const ERR_ADVANCE_INACTIVE   = 'ADVANCE_INACTIVE';
    public const ERR_INVOICE_NOT_FOUND  = 'INVOICE_NOT_FOUND';
    public const ERR_INVOICE_CLOSED     = 'INVOICE_CLOSED';
    public const ERR_WRONG_CLIENT       = 'WRONG_CLIENT';
    public const ERR_OVERPAYMENT        = 'OVERPAYMENT';
    public const ERR_IDEM_CONFLICT      = 'IDEMPOTENCY_CONFLICT';

    public static function deposit(
        int $companyId,
        int $clientId,
        string|float|int $amount,
        string $paymentMethod,
        int $userId,
        ?string $note = null,
        ?string $idemKey = null,
        string $source = 'deposit',
        ?int $sourceReturnId = null,
        ?int $sourceInvoiceId = null
    ): array {
        $amount = Calc::normalize($amount);
        if (Calc::isNonPositive($amount)) {
            throw new AdvanceException(self::ERR_INVALID_AMOUNT, 'Сумма аванса должна быть больше 0.');
        }
        $pm = in_array($paymentMethod, ['cash','card','bank','transfer','other'], true) ? $paymentMethod : 'cash';

        $db = Database::getInstance();

        // Idempotency fast-path.
        if ($idemKey !== null && $idemKey !== '') {
            $st = $db->prepare("SELECT id, remaining, status FROM client_advances WHERE company_id = ? AND idempotency_key = ? LIMIT 1");
            $st->execute([$companyId, $idemKey]);
            $existing = $st->fetch();
            if ($existing) {
                return [
                    'id'        => (int)$existing['id'],
                    'remaining' => Calc::normalize($existing['remaining']),
                    'status'    => (string)$existing['status'],
                    'duplicate' => true,
                ];
            }
        }

        try {
            $cols = 'company_id, client_id, amount_initial, remaining, source, source_return_id, source_invoice_id, payment_method, note, idempotency_key, created_by, status';
            $args = [$companyId, $clientId, $amount, $amount, $source, $sourceReturnId, $sourceInvoiceId, $pm, $note, $idemKey ?: null, $userId, 'active'];
            $ownTx = !$db->inTransaction();
            if ($ownTx) { $db->beginTransaction(); }
            $db->prepare("INSERT INTO client_advances ({$cols}) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")->execute($args);
            $advanceId = (int)$db->lastInsertId();
            // PHASE 10.1: a real cash prepayment enters the till (return overflow is not new cash).
            if ($source === 'deposit' && $pm === 'cash') {
                $acct = \App\Models\CashAccount::defaultForCompany($companyId);
                \App\Models\CashAccount::record(
                    $db, $companyId, (int)$acct['id'], $amount, '0.00', 'payment_in', $userId,
                    'client_advance', $advanceId, null, 'client-advance:' . $advanceId
                );
            }
            if ($ownTx) { $db->commit(); }
        } catch (\PDOException $e) {
            if (!empty($ownTx) && $db->inTransaction()) { $db->rollBack(); }
            if ($e->getCode() === '23000' && $idemKey) {
                $retry = $db->prepare("SELECT id, remaining, status FROM client_advances WHERE company_id = ? AND idempotency_key = ? LIMIT 1");
                $retry->execute([$companyId, $idemKey]);
                $row = $retry->fetch();
                if ($row) {
                    return ['id' => (int)$row['id'], 'remaining' => Calc::normalize($row['remaining']), 'status' => $row['status'], 'duplicate' => true];
                }
            }
            throw $e;
        } catch (\Throwable $e) {
            if (!empty($ownTx) && $db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        ActivityLogger::log('advance_deposit', $companyId, $userId, 'advance', $advanceId, [
            'amount'      => $amount,
            'client_id'   => $clientId,
            'source'      => $source,
            'method'      => $pm,
        ]);

        return [
            'id'        => $advanceId,
            'remaining' => $amount,
            'status'    => 'active',
            'duplicate' => false,
            'source'    => $source,
        ];
    }

    public static function allocate(
        int $companyId,
        int $advanceId,
        int $invoiceId,
        string|float|int $amount,
        int $userId,
        ?string $idemKey = null
    ): array {
        $amount = Calc::normalize($amount);
        if (Calc::isNonPositive($amount)) {
            throw new AdvanceException(self::ERR_INVALID_AMOUNT, 'Сумма должна быть больше 0.');
        }

        $db = Database::getInstance();

        // Idempotency: look up any prior allocation with the same key.
        if ($idemKey !== null && $idemKey !== '') {
            $st = $db->prepare("SELECT id, payment_id, amount FROM advance_allocations WHERE company_id = ? AND idempotency_key = ? LIMIT 1");
            $st->execute([$companyId, $idemKey]);
            $prior = $st->fetch();
            if ($prior) {
                if (bccomp(Calc::normalize($prior['amount']), $amount, Calc::SCALE) !== 0) {
                    throw new AdvanceException(self::ERR_IDEM_CONFLICT, 'Idempotency ключ занят другой операцией.');
                }
                return [
                    'allocation_id' => (int)$prior['id'],
                    'payment_id'    => (int)$prior['payment_id'],
                    'amount'        => $amount,
                    'duplicate'     => true,
                ];
            }
        }

        $db->beginTransaction();
        try {
            $advSt = $db->prepare(
                "SELECT id, company_id, client_id, remaining, status FROM client_advances
                 WHERE id = ? AND company_id = ? LIMIT 1 FOR UPDATE"
            );
            $advSt->execute([$advanceId, $companyId]);
            $advance = $advSt->fetch();
            if (!$advance) {
                throw new AdvanceException(self::ERR_ADVANCE_NOT_FOUND, 'Аванс не найден.');
            }
            if ($advance['status'] !== 'active') {
                throw new AdvanceException(self::ERR_ADVANCE_INACTIVE, 'Аванс недоступен для использования.');
            }
            $remaining = Calc::normalize($advance['remaining']);
            if (bccomp($amount, $remaining, Calc::SCALE) > 0) {
                throw new AdvanceException(self::ERR_INSUFFICIENT, 'Недостаточно средств на авансе. Остаток: ' . $remaining);
            }

            $invSt = $db->prepare(
                "SELECT id, company_id, client_id, total, paid_amount, debt_amount, status, deleted_at
                 FROM invoices WHERE id = ? AND company_id = ? LIMIT 1 FOR UPDATE"
            );
            $invSt->execute([$invoiceId, $companyId]);
            $inv = $invSt->fetch();
            if (!$inv || $inv['deleted_at'] !== null) {
                throw new AdvanceException(self::ERR_INVOICE_NOT_FOUND, 'Накладная не найдена.');
            }
            if ((int)$inv['client_id'] !== (int)$advance['client_id']) {
                throw new AdvanceException(self::ERR_WRONG_CLIENT, 'Аванс принадлежит другому клиенту.');
            }
            if (in_array((string)$inv['status'], ['cancelled','draft'], true)) {
                throw new AdvanceException(self::ERR_INVOICE_CLOSED, 'Накладная не принимает оплаты.');
            }
            $maxDebt = Calc::normalize($inv['debt_amount']);
            if (bccomp($amount, $maxDebt, Calc::SCALE) > 0) {
                throw new AdvanceException(self::ERR_OVERPAYMENT, 'Сумма превышает долг по накладной.');
            }

            // Write the payments row (advance_use).
            $payCols = 'company_id, invoice_id, client_id, amount, payment_method, source, advance_id, note, created_by';
            $payArgs = [$companyId, $invoiceId, $inv['client_id'], $amount, 'other', 'advance_use', $advanceId, 'Allocation from advance #' . $advanceId, $userId];
            $db->prepare("INSERT INTO payments ({$payCols}) VALUES (?,?,?,?,?,?,?,?,?)")->execute($payArgs);
            $paymentId = (int)$db->lastInsertId();

            // Allocation row.
            try {
                $db->prepare(
                    "INSERT INTO advance_allocations (advance_id, payment_id, invoice_id, company_id, amount, idempotency_key, created_by)
                     VALUES (?,?,?,?,?,?,?)"
                )->execute([$advanceId, $paymentId, $invoiceId, $companyId, $amount, $idemKey ?: null, $userId]);
            } catch (\PDOException $e) {
                if ($e->getCode() === '23000' && $idemKey) {
                    throw new AdvanceException(self::ERR_IDEM_CONFLICT, 'Параллельный запрос с тем же ключом.');
                }
                throw $e;
            }
            $allocId = (int)$db->lastInsertId();

            // Decrement advance.
            $newRemaining = bcsub($remaining, $amount, Calc::SCALE);
            $newStatus = bccomp($newRemaining, '0', Calc::SCALE) <= 0 ? 'exhausted' : 'active';
            $db->prepare("UPDATE client_advances SET remaining = ?, status = ?, updated_at = NOW() WHERE id = ?")
               ->execute([$newRemaining, $newStatus, $advanceId]);

            // Apply to invoice.
            [$newPaid, $newDebt, $invStatus] = Calc::applyPayment((string)$inv['total'], (string)$inv['paid_amount'], $amount);
            $db->prepare("UPDATE invoices SET paid_amount = ?, debt_amount = ?, payment_status = ?, status = ?, updated_at = NOW() WHERE id = ?")
               ->execute([$newPaid, $newDebt, $invStatus, $invStatus, $invoiceId]);

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        ActivityLogger::log('advance_used', $companyId, $userId, 'advance', $advanceId, [
            'allocation_id' => $allocId,
            'invoice_id'    => $invoiceId,
            'payment_id'    => $paymentId,
            'amount'        => $amount,
            'new_remaining' => $newRemaining,
        ]);

        return [
            'allocation_id' => $allocId,
            'payment_id'    => $paymentId,
            'advance_id'    => $advanceId,
            'invoice_id'    => $invoiceId,
            'amount'        => $amount,
            'new_remaining' => $newRemaining,
            'advance_status'=> $newStatus,
            'invoice_debt'  => $newDebt,
            'invoice_status'=> $invStatus,
            'duplicate'     => false,
        ];
    }

    public static function balanceForClient(int $companyId, int $clientId): string
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT COALESCE(SUM(remaining), 0) FROM client_advances
             WHERE company_id = ? AND client_id = ? AND status = 'active'"
        );
        $st->execute([$companyId, $clientId]);
        return Calc::normalize((string)$st->fetchColumn());
    }

    public static function listForClient(int $companyId, int $clientId, int $limit = 50): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT * FROM client_advances
             WHERE company_id = ? AND client_id = ?
             ORDER BY id DESC LIMIT " . (int)$limit
        );
        $st->execute([$companyId, $clientId]);
        return $st->fetchAll();
    }
}

class AdvanceException extends \RuntimeException
{
    public function __construct(string $tag, string $humanMessage)
    {
        parent::__construct($humanMessage, 0);
        $this->tag = $tag;
    }
    public string $tag;
    public function getTag(): string { return $this->tag; }
}
