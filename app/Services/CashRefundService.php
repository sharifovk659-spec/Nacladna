<?php

namespace App\Services;

use App\Core\Database;
use App\Services\InvoiceCalculationService as Calc;

/**
 * Phase 07.4 — explicit cash refund document.
 *
 * Separate ledger from advances and from reversal. A cash refund:
 *   • has a user-visible refund number (companies.next_refund_number),
 *   • names a confirmer (second user), reason text, method,
 *   • links to an invoice and (optionally) a return,
 *   • writes a single payments row with source='cash_refund' and
 *     negative amount so dashboard cash_in naturally decreases.
 *
 * It does NOT re-open the invoice: the invoice has already been zeroed
 * by the return. The refund is an outflow, nothing else.
 *
 * Phase 07.6 / R-075 — till-balance safety gate. There is no
 * `cash_accounts` / `cash_movements` ledger yet (plan-029, Phase 09/10),
 * so this app has NO way to verify there is enough physical cash in the
 * register to hand back. Rather than *pretend* to check it, `method`
 * is restricted to rails this app CAN verify independently of a till —
 * card / bank / transfer / other. `cash` is refused with
 * `ERR_KASSA_UNVERIFIED`: real money never leaves through a channel we
 * cannot account for. Lift this once cash_accounts ships.
 */
class CashRefundService
{
    public const ERR_INVALID_AMOUNT    = 'INVALID_AMOUNT';
    public const ERR_NO_CONFIRMER      = 'NO_CONFIRMER';
    public const ERR_SELF_CONFIRM      = 'SELF_CONFIRM';
    public const ERR_INVOICE_MISSING   = 'INVOICE_NOT_FOUND';
    public const ERR_RETURN_MISSING    = 'RETURN_NOT_FOUND';
    public const ERR_IDEM_CONFLICT     = 'IDEMPOTENCY_CONFLICT';
    public const ERR_NO_REASON         = 'NO_REASON';
    public const ERR_KASSA_UNVERIFIED  = 'KASSA_UNVERIFIED';
    public const ERR_KASSA_INSUFFICIENT = 'KASSA_INSUFFICIENT';

    /** Rails this app can verify independently of a physical till (R-075). */
    public const VERIFIABLE_METHODS = ['card', 'bank', 'transfer', 'other'];

    public static function issue(
        int $companyId,
        int $clientId,
        int $invoiceId,
        ?int $returnId,
        string|float|int $amount,
        string $method,
        string $reason,
        int $createdBy,
        int $confirmedBy,
        ?string $idemKey = null
    ): array {
        $amount = Calc::normalize($amount);
        if (Calc::isNonPositive($amount)) {
            throw new CashRefundException(self::ERR_INVALID_AMOUNT, 'Сумма возврата должна быть больше 0.');
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) < 3) {
            throw new CashRefundException(self::ERR_NO_REASON, 'Укажите причину возврата (минимум 3 символа).');
        }
        if ($confirmedBy <= 0) {
            throw new CashRefundException(self::ERR_NO_CONFIRMER, 'Нужно подтверждение второго пользователя.');
        }
        if ($confirmedBy === $createdBy) {
            throw new CashRefundException(self::ERR_SELF_CONFIRM, 'Подтверждающий должен отличаться от инициатора.');
        }
        // PHASE 10.1: cash is now checked against the real till ledger (R-075 lifted); only unknown methods are refused.
        if ($method !== 'cash' && !in_array($method, self::VERIFIABLE_METHODS, true)) {
            throw new CashRefundException(self::ERR_KASSA_UNVERIFIED, 'Неизвестный способ возврата.');
        }

        $db = Database::getInstance();

        // Idempotency look-up.
        if ($idemKey !== null && $idemKey !== '') {
            $st = $db->prepare(
                "SELECT cr.id, cr.refund_number, cr.amount,
                        (SELECT p.id FROM payments p WHERE p.cash_refund_id = cr.id LIMIT 1) AS payment_id
                 FROM cash_refunds cr WHERE cr.company_id = ? AND cr.idempotency_key = ? LIMIT 1"
            );
            $st->execute([$companyId, $idemKey]);
            $prior = $st->fetch();
            if ($prior) {
                if (bccomp(Calc::normalize($prior['amount']), $amount, Calc::SCALE) !== 0) {
                    throw new CashRefundException(self::ERR_IDEM_CONFLICT, 'Idempotency ключ занят другой суммой.');
                }
                return [
                    'id'            => (int)$prior['id'],
                    'refund_number' => (string)$prior['refund_number'],
                    'payment_id'    => (int)$prior['payment_id'],
                    'amount'        => $amount,
                    'duplicate'     => true,
                ];
            }
        }

        $db->beginTransaction();
        try {
            // Verify invoice exists & client matches.
            $invSt = $db->prepare("SELECT id, client_id, company_id FROM invoices WHERE id = ? AND company_id = ? LIMIT 1 FOR UPDATE");
            $invSt->execute([$invoiceId, $companyId]);
            $inv = $invSt->fetch();
            if (!$inv) {
                throw new CashRefundException(self::ERR_INVOICE_MISSING, 'Накладная не найдена.');
            }
            if ($returnId) {
                $rSt = $db->prepare("SELECT id FROM returns WHERE id = ? AND company_id = ? LIMIT 1");
                $rSt->execute([$returnId, $companyId]);
                if (!$rSt->fetch()) {
                    throw new CashRefundException(self::ERR_RETURN_MISSING, 'Возврат не найден.');
                }
            }

            // Pull & bump refund number atomically.
            $numSt = $db->prepare("SELECT next_refund_number FROM companies WHERE id = ? FOR UPDATE");
            $numSt->execute([$companyId]);
            $next = (int)($numSt->fetchColumn() ?: 1);
            $refundNumber = 'REF-' . str_pad((string)$next, 6, '0', STR_PAD_LEFT);
            $db->prepare("UPDATE companies SET next_refund_number = ? WHERE id = ?")->execute([$next + 1, $companyId]);

            // Write negative-amount payments row (ledger-visible outflow).
            $negAmount = '-' . $amount;
            $payCols = 'company_id, invoice_id, client_id, amount, payment_method, source, note, created_by';
            $payArgs = [$companyId, $invoiceId, $clientId, $negAmount, $method, 'cash_refund',
                        'Cash refund ' . $refundNumber . ': ' . $reason, $createdBy];
            $db->prepare("INSERT INTO payments ({$payCols}) VALUES (?,?,?,?,?,?,?,?)")->execute($payArgs);
            $paymentId = (int)$db->lastInsertId();

            // Refund row.
            try {
                $db->prepare(
                    "INSERT INTO cash_refunds (company_id, client_id, source_invoice_id, source_return_id,
                        refund_number, amount, payment_method, reason, created_by, confirmed_by, idempotency_key)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?)"
                )->execute([$companyId, $clientId, $invoiceId, $returnId,
                            $refundNumber, $amount, $method, $reason, $createdBy, $confirmedBy, $idemKey ?: null]);
            } catch (\PDOException $e) {
                if ($e->getCode() === '23000' && $idemKey) {
                    throw new CashRefundException(self::ERR_IDEM_CONFLICT, 'Параллельный запрос с тем же ключом.');
                }
                throw $e;
            }
            $refundId = (int)$db->lastInsertId();

            if ($method === 'cash') {
                try {
                    $acct = \App\Models\CashAccount::defaultForCompany($companyId);
                    \App\Models\CashAccount::record(
                        $db, $companyId, (int)$acct['id'], '0.00', $amount, 'return_refund', $createdBy,
                        'cash_refund', $refundId, $refundNumber, 'cash-refund:' . $refundId
                    );
                } catch (\RuntimeException $e) {
                    throw new CashRefundException(self::ERR_KASSA_INSUFFICIENT, 'Возврат наличными невозможен: ' . $e->getMessage());
                }
            }

            // Patch payment row with cash_refund_id back-reference (payments → cash_refunds).
            $db->prepare("UPDATE payments SET cash_refund_id = ? WHERE id = ?")->execute([$refundId, $paymentId]);

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        ActivityLogger::log('cash_refund_issued', $companyId, $createdBy, 'cash_refund', $refundId, [
            'refund_number' => $refundNumber,
            'amount'        => $amount,
            'invoice_id'    => $invoiceId,
            'return_id'     => $returnId,
            'method'        => $method,
            'confirmed_by'  => $confirmedBy,
            'reason'        => $reason,
        ]);

        return [
            'id'            => $refundId,
            'refund_number' => $refundNumber,
            'payment_id'    => $paymentId,
            'amount'        => $amount,
            'duplicate'     => false,
        ];
    }

    public static function listForClient(int $companyId, int $clientId, int $limit = 50): array
    {
        $db = Database::getInstance();
        $st = $db->prepare("SELECT * FROM cash_refunds WHERE company_id = ? AND client_id = ? ORDER BY id DESC LIMIT " . (int)$limit);
        $st->execute([$companyId, $clientId]);
        return $st->fetchAll();
    }
}

class CashRefundException extends \RuntimeException
{
    public function __construct(string $tag, string $humanMessage)
    {
        parent::__construct($humanMessage, 0);
        $this->tag = $tag;
    }
    public string $tag;
    public function getTag(): string { return $this->tag; }
}
