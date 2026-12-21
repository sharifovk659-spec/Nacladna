<?php

namespace App\Services;

use App\Core\Database;
use PDO;

/**
 * Phase 07.2 — Returns.
 *
 * One `create` entrypoint builds a return against its source invoice. The
 * operation is atomic: items are revalidated under FOR UPDATE, line credits
 * are computed with discount proration, stock is returned for intact lines
 * (damaged lines are tracked but not restocked), and a synthetic payment
 * row with `source='return_credit'` closes the invoice side.
 *
 * Strict rules (I-SAL-03 / 04, SM-03):
 *   - Qty returned per line ≤ qty sold − Σ prior returns.
 *   - Line credit = (qty × unit_price_at_sale − proportional line discount).
 *   - Total credit must be ≤ invoice.debt_amount at commit time, else
 *     ERR_CREDIT_EXCEEDS_DEBT — we refuse until advances (D-030) land,
 *     per owner directive "не создавай отрицательный долг".
 *   - idempotency_key deduplicates double-submits at DB-UNIQUE level.
 *
 * A damaged line increases `line_credit` just like an intact one — the
 * customer paid for it, so they get the credit — but stock is NOT restored
 * (the physical item is unusable). A future `write_offs` table (Phase 08)
 * will record the loss; for now we tag the row `condition='damaged'` and
 * ActivityLogger emits a `return_damaged_line` entry so auditors can trace
 * the write-off intent.
 */
class ReturnService
{
    public const ERR_INVOICE_NOT_FOUND     = 'INVOICE_NOT_FOUND';
    public const ERR_INVOICE_CANCELLED     = 'INVOICE_CANCELLED';
    public const ERR_INVOICE_DRAFT         = 'INVOICE_DRAFT';
    public const ERR_NO_ITEMS              = 'NO_ITEMS';
    public const ERR_OVER_RETURN           = 'OVER_RETURN';
    public const ERR_UNKNOWN_SOURCE_ITEM   = 'UNKNOWN_SOURCE_ITEM';
    public const ERR_NON_POSITIVE          = 'NON_POSITIVE';
    public const ERR_CREDIT_EXCEEDS_DEBT   = 'CREDIT_EXCEEDS_DEBT';
    public const ERR_IDEM_CONFLICT         = 'IDEMPOTENCY_CONFLICT';
    public const ERR_OVERFLOW_STRATEGY     = 'INVALID_OVERFLOW_STRATEGY';
    public const ERR_REFUND_CONFIRMER      = 'REFUND_CONFIRMER_REQUIRED';
    public const ERR_REFUND_REASON         = 'REFUND_REASON_REQUIRED';
    public const ERR_KASSA_UNVERIFIED      = 'KASSA_UNVERIFIED';
    public const ERR_KASSA_INSUFFICIENT    = 'KASSA_INSUFFICIENT';

    public static function create(int $companyId, int $userId, array $payload): array
    {
        $invoiceId = (int)($payload['source_invoice_id'] ?? 0);
        if ($invoiceId <= 0) {
            throw new ReturnException(self::ERR_INVOICE_NOT_FOUND, 'Исходная накладная не указана.');
        }
        $itemsIn = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        if (empty($itemsIn)) {
            throw new ReturnException(self::ERR_NO_ITEMS, 'Добавьте хотя бы одну позицию к возврату.');
        }
        $idemKey = substr(trim((string)($payload['idempotency_key'] ?? '')), 0, 64);
        $notes   = trim((string)($payload['notes'] ?? ''));
        $retDate = trim((string)($payload['return_date'] ?? date('Y-m-d')));
        if (!self::isValidDate($retDate)) {
            $retDate = date('Y-m-d');
        }

        // Phase 07.4 — overflow strategy when total_credit > current debt.
        //   refuse       → old behavior, throw ERR_CREDIT_EXCEEDS_DEBT
        //   advance      → park overflow as client_advances row (auto)
        //   cash_refund  → issue cash_refunds document (needs confirmer + reason)
        $overflow = strtolower((string)($payload['overflow_strategy'] ?? 'refuse'));
        if (!in_array($overflow, ['refuse','advance','cash_refund'], true)) {
            throw new ReturnException(self::ERR_OVERFLOW_STRATEGY, 'Недопустимая стратегия перерасхода.');
        }
        $refundConfirmer = (int)($payload['refund_confirmed_by'] ?? 0);
        $refundReason    = trim((string)($payload['refund_reason'] ?? ''));
        // R-075 — no default of 'cash': till balance cannot be verified
        // (no cash_accounts/cash_movements yet), so an unspecified method
        // must fail the verifiable-rail check below, never silently pick one.
        $refundMethod    = (string)($payload['refund_method'] ?? '');

        $db = Database::getInstance();

        // Permanent idempotency fast-path before locking.
        if ($idemKey !== '') {
            $stmt = $db->prepare(
                "SELECT id, return_number, total_credit FROM returns
                 WHERE company_id = ? AND idempotency_key = ? LIMIT 1"
            );
            $stmt->execute([$companyId, $idemKey]);
            $prior = $stmt->fetch();
            if ($prior) {
                return [
                    'id'           => (int)$prior['id'],
                    'number'       => (string)$prior['return_number'],
                    'total_credit' => self::decimal($prior['total_credit']),
                    'duplicate'    => true,
                ];
            }
        }

        $db->beginTransaction();
        try {
            // Lock the source invoice row.
            $invSt = $db->prepare(
                "SELECT id, company_id, client_id, status, deleted_at, total, paid_amount, debt_amount
                 FROM invoices WHERE id = ? AND company_id = ? LIMIT 1 FOR UPDATE"
            );
            $invSt->execute([$invoiceId, $companyId]);
            $invoice = $invSt->fetch();
            if (!$invoice || $invoice['deleted_at'] !== null) {
                throw new ReturnException(self::ERR_INVOICE_NOT_FOUND, 'Накладная не найдена.');
            }
            if ($invoice['status'] === 'cancelled') {
                throw new ReturnException(self::ERR_INVOICE_CANCELLED, 'Накладная отменена — возврат невозможен.');
            }
            if ($invoice['status'] === 'draft') {
                throw new ReturnException(self::ERR_INVOICE_DRAFT, 'Черновик нельзя вернуть — сначала подтвердите накладную.');
            }

            // Re-probe idempotency inside the transaction (race winner became visible).
            if ($idemKey !== '') {
                $again = $db->prepare(
                    "SELECT id, return_number, total_credit FROM returns
                     WHERE company_id = ? AND idempotency_key = ? LIMIT 1"
                );
                $again->execute([$companyId, $idemKey]);
                $priorRow = $again->fetch();
                if ($priorRow) {
                    $db->commit();
                    return [
                        'id'           => (int)$priorRow['id'],
                        'number'       => (string)$priorRow['return_number'],
                        'total_credit' => self::decimal($priorRow['total_credit']),
                        'duplicate'    => true,
                    ];
                }
            }

            // Load invoice lines with locking + prior-returns sum per source item.
            $linesSt = $db->prepare(
                "SELECT ii.id, ii.product_id, ii.product_name, ii.unit, ii.quantity, ii.unit_price, ii.discount, ii.line_total, ii.cost_price
                 FROM invoice_items ii WHERE ii.invoice_id = ? ORDER BY ii.id ASC FOR UPDATE"
            );
            $linesSt->execute([$invoiceId]);
            $byId = [];
            $subtotal = '0.00';
            foreach ($linesSt->fetchAll() as $row) {
                $byId[(int)$row['id']] = $row;
                $subtotal = bcadd($subtotal, self::decimal($row['line_total']), 2);
            }

            $priorSt = $db->prepare(
                "SELECT ri.source_invoice_item_id AS iid, COALESCE(SUM(ri.quantity), 0) AS qty
                 FROM return_items ri
                 JOIN returns r ON r.id = ri.return_id
                 WHERE r.company_id = ? AND r.source_invoice_id = ? AND r.status != 'cancelled'
                 GROUP BY ri.source_invoice_item_id"
            );
            $priorSt->execute([$companyId, $invoiceId]);
            $priorQty = [];
            foreach ($priorSt->fetchAll() as $r) {
                $priorQty[(int)$r['iid']] = self::decimal($r['qty'], 3);
            }

            // Build return lines with discount proration.
            $invoiceDiscount = self::decimal(((float)$invoice['total'] < (float)$subtotal) ? bcsub($subtotal, self::decimal($invoice['total']), 2) : '0', 2);
            $lines = [];
            $totalCredit = '0.00';
            foreach ($itemsIn as $raw) {
                $iid = (int)($raw['source_invoice_item_id'] ?? 0);
                $qtyReq = self::decimal($raw['quantity'] ?? 0, 3);
                $cond = ($raw['condition'] ?? 'intact') === 'damaged' ? 'damaged' : 'intact';
                if (!isset($byId[$iid])) {
                    throw new ReturnException(self::ERR_UNKNOWN_SOURCE_ITEM, "Строка накладной не найдена (id={$iid}).");
                }
                if (bccomp($qtyReq, '0', 3) <= 0) {
                    throw new ReturnException(self::ERR_NON_POSITIVE, 'Количество возврата должно быть больше 0.');
                }
                $src = $byId[$iid];
                $maxQty = bcsub(self::decimal($src['quantity'], 3), $priorQty[$iid] ?? '0.000', 3);
                if (bccomp($qtyReq, $maxQty, 3) > 0) {
                    throw new ReturnException(
                        self::ERR_OVER_RETURN,
                        sprintf("Нельзя вернуть больше, чем продано: товар «%s», можно ещё %s из %s.", (string)$src['product_name'], $maxQty, (string)$src['quantity'])
                    );
                }

                $unitPrice = self::decimal($src['unit_price']);
                $lineSubtotal = bcmul($qtyReq, $unitPrice, 2);

                // Share of invoice-level discount proportional to this line's gross contribution.
                $lineShare = '0.00';
                if (bccomp($invoiceDiscount, '0', 2) > 0 && bccomp($subtotal, '0', 2) > 0) {
                    $lineGross = self::decimal($src['line_total']); // same base as $subtotal (already net of line discount)
                    // (line_total / subtotal) × invoiceDiscount × (qtyReq / srcQty)
                    $portion = bcdiv($lineGross, $subtotal, 6);
                    $lineFullShare = bcmul($portion, $invoiceDiscount, 6);
                    $qtyRatio = bccomp($src['quantity'], '0', 3) > 0
                        ? bcdiv($qtyReq, self::decimal($src['quantity'], 3), 6)
                        : '0';
                    $lineShare = self::decimal(bcmul($lineFullShare, $qtyRatio, 6), 2);
                }

                // Also subtract line-level discount proportional to qtyReq.
                $lineItemDiscount = self::decimal($src['discount']);
                $lineItemShare = '0.00';
                if (bccomp($lineItemDiscount, '0', 2) > 0 && bccomp($src['quantity'], '0', 3) > 0) {
                    $ratio = bcdiv($qtyReq, self::decimal($src['quantity'], 3), 6);
                    $lineItemShare = self::decimal(bcmul($lineItemDiscount, $ratio, 6), 2);
                }

                $lineCredit = bcsub(bcsub($lineSubtotal, $lineShare, 2), $lineItemShare, 2);
                if (bccomp($lineCredit, '0', 2) < 0) {
                    $lineCredit = '0.00';
                }

                $lines[] = [
                    'source_invoice_item_id' => $iid,
                    'product_id'             => (int)($src['product_id'] ?? 0),
                    'product_name'           => (string)$src['product_name'],
                    'unit'                   => (string)$src['unit'],
                    'quantity'               => $qtyReq,
                    'unit_price'             => $unitPrice,
                    'line_discount_share'    => bcadd($lineShare, $lineItemShare, 2),
                    'line_credit'            => $lineCredit,
                    'condition'              => $cond,
                    // Phase 08.4: COGS reversal uses the ORIGINAL sale-time cost,
                    // never the product's current WAC (which may have moved
                    // since the sale) — src.cost_price is a frozen snapshot.
                    'cost_price'             => $src['cost_price'] === null ? null : self::decimal($src['cost_price']),
                ];
                $totalCredit = bcadd($totalCredit, $lineCredit, 2);
            }

            // Phase 07.4 — guard with explicit overflow strategy.
            $debt = self::decimal($invoice['debt_amount']);
            $appliedCredit = $totalCredit;      // what actually lands on the invoice
            $overflowAmount = '0.00';           // what goes elsewhere (advance or refund)
            if (bccomp($totalCredit, $debt, 2) > 0) {
                if ($overflow === 'refuse') {
                    throw new ReturnException(
                        self::ERR_CREDIT_EXCEEDS_DEBT,
                        sprintf('Сумма возврата (%s) превышает задолженность (%s). Выберите «в аванс» или «наличный возврат».', $totalCredit, $debt)
                    );
                }
                $appliedCredit  = $debt;
                $overflowAmount = bcsub($totalCredit, $debt, 2);
                if ($overflow === 'cash_refund') {
                    if ($refundConfirmer <= 0 || $refundConfirmer === $userId) {
                        throw new ReturnException(self::ERR_REFUND_CONFIRMER, 'Наличный возврат требует подтверждение другого пользователя.');
                    }
                    if ($refundReason === '' || mb_strlen($refundReason) < 3) {
                        throw new ReturnException(self::ERR_REFUND_REASON, 'Укажите причину наличного возврата.');
                    }
                    // PHASE 10.1: cash is verified against the till ledger below (R-075 lifted); unknown methods refused.
                    if ($refundMethod !== 'cash' && !in_array($refundMethod, \App\Services\CashRefundService::VERIFIABLE_METHODS, true)) {
                        throw new ReturnException(self::ERR_KASSA_UNVERIFIED, 'Неизвестный способ возврата.');
                    }
                }
            }

            // Reserve return number.
            $lock = $db->prepare("SELECT next_return_number FROM companies WHERE id = ? FOR UPDATE");
            $lock->execute([$companyId]);
            $next = (int)$lock->fetchColumn();
            if ($next <= 0) { $next = 1; }
            $returnNumber = 'VZ-' . str_pad((string)$next, 6, '0', STR_PAD_LEFT);
            $db->prepare("UPDATE companies SET next_return_number = next_return_number + 1 WHERE id = ?")
               ->execute([$companyId]);

            // Insert the return header.
            $cols = 'company_id, source_invoice_id, return_number, return_date, subtotal_credit, total_credit, status, notes, created_by';
            $placeholders = '?, ?, ?, ?, ?, ?, ?, ?, ?';
            $args = [$companyId, $invoiceId, $returnNumber, $retDate, $totalCredit, $totalCredit, 'confirmed', $notes !== '' ? $notes : null, $userId];
            if ($idemKey !== '') {
                $cols .= ', idempotency_key';
                $placeholders .= ', ?';
                $args[] = $idemKey;
            }
            $db->prepare("INSERT INTO returns ({$cols}) VALUES ({$placeholders})")->execute($args);
            $returnId = (int)$db->lastInsertId();

            // Insert lines + restock intact + log damaged.
            $insLine = $db->prepare(
                "INSERT INTO return_items
                 (return_id, source_invoice_item_id, product_id, product_name, unit, quantity, unit_price, line_discount_share, line_credit, `condition`, cost_price)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $restock = $db->prepare(
                "UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ? AND company_id = ?"
            );
            $returnWarehouse = \App\Models\Warehouse::defaultForCompany($companyId);
            $returnWarehouseId = $returnWarehouse['id'] ?? null;
            foreach ($lines as $ln) {
                $insLine->execute([
                    $returnId, $ln['source_invoice_item_id'], $ln['product_id'] ?: null, $ln['product_name'],
                    $ln['unit'], $ln['quantity'], $ln['unit_price'], $ln['line_discount_share'], $ln['line_credit'], $ln['condition'],
                    $ln['cost_price'],
                ]);
                if ($ln['condition'] === 'intact' && (int)$ln['product_id'] > 0) {
                    $restock->execute([$ln['quantity'], $ln['product_id'], $companyId]);
                    if ($returnWarehouseId !== null) {
                        StockService::returnIntact($companyId, (int)$returnWarehouseId, (int)$ln['product_id'], (string)$ln['quantity'], $userId, $returnId);
                    }
                } elseif ($ln['condition'] === 'damaged' && (int)$ln['product_id'] > 0 && $returnWarehouseId !== null) {
                    // Not restocked as sellable — logged to quarantine only (Phase 08.3).
                    StockService::returnDamaged($companyId, (int)$returnWarehouseId, (int)$ln['product_id'], (string)$ln['quantity'], $userId, $returnId);
                }
            }

            // Apply credit to invoice via a synthetic payment row (at most = debt).
            $appliedAdvanceId = null;
            $appliedRefundId  = null;
            $appliedRefundNum = null;
            if (bccomp($appliedCredit, '0', 2) > 0) {
                $payCols = 'company_id, invoice_id, client_id, amount, payment_method, source, return_id, note, created_by';
                $payArgs = [
                    $companyId, $invoiceId, $invoice['client_id'], $appliedCredit, 'other', 'return_credit',
                    $returnId, 'Credit from return ' . $returnNumber, $userId,
                ];
                $db->prepare(
                    "INSERT INTO payments ({$payCols}) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute($payArgs);
            }

            // Phase 07.4 — park overflow per strategy.
            if (bccomp($overflowAmount, '0', 2) > 0) {
                if ($overflow === 'advance') {
                    $advIdem = $idemKey !== '' ? 'ret-overflow:' . $idemKey : null;
                    $db->prepare(
                        "INSERT INTO client_advances (company_id, client_id, amount_initial, remaining, source, source_return_id, payment_method, note, idempotency_key, created_by, status)
                         VALUES (?, ?, ?, ?, 'return_overflow', ?, 'other', ?, ?, ?, 'active')"
                    )->execute([
                        $companyId, $invoice['client_id'], $overflowAmount, $overflowAmount, $returnId,
                        'Overflow from return ' . $returnNumber, $advIdem, $userId,
                    ]);
                    $appliedAdvanceId = (int)$db->lastInsertId();
                } elseif ($overflow === 'cash_refund') {
                    // Bump refund number.
                    $numSt = $db->prepare("SELECT next_refund_number FROM companies WHERE id = ? FOR UPDATE");
                    $numSt->execute([$companyId]);
                    $rn = (int)($numSt->fetchColumn() ?: 1);
                    $appliedRefundNum = 'REF-' . str_pad((string)$rn, 6, '0', STR_PAD_LEFT);
                    $db->prepare("UPDATE companies SET next_refund_number = ? WHERE id = ?")->execute([$rn + 1, $companyId]);

                    // Negative-amount payment row (cash outflow).
                    $negAmount = '-' . $overflowAmount;
                    $db->prepare(
                        "INSERT INTO payments (company_id, invoice_id, client_id, amount, payment_method, source, return_id, note, created_by)
                         VALUES (?, ?, ?, ?, ?, 'cash_refund', ?, ?, ?)"
                    )->execute([$companyId, $invoiceId, $invoice['client_id'], $negAmount, $refundMethod,
                                $returnId, 'Cash refund ' . $appliedRefundNum . ': ' . $refundReason, $userId]);
                    $refundPaymentId = (int)$db->lastInsertId();

                    $refundIdem = $idemKey !== '' ? 'ret-refund:' . $idemKey : null;
                    $db->prepare(
                        "INSERT INTO cash_refunds
                         (company_id, client_id, source_invoice_id, source_return_id, refund_number, amount, payment_method, reason, created_by, confirmed_by, idempotency_key)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    )->execute([
                        $companyId, $invoice['client_id'], $invoiceId, $returnId,
                        $appliedRefundNum, $overflowAmount, $refundMethod, $refundReason,
                        $userId, $refundConfirmer, $refundIdem,
                    ]);
                    $appliedRefundId = (int)$db->lastInsertId();

                    if ($refundMethod === 'cash') {
                        try {
                            $acct = \App\Models\CashAccount::defaultForCompany($companyId);
                            \App\Models\CashAccount::record(
                                $db, $companyId, (int)$acct['id'], '0.00', $overflowAmount, 'return_refund', $userId,
                                'cash_refund', $appliedRefundId, $appliedRefundNum, 'cash-refund:' . $appliedRefundId
                            );
                        } catch (\RuntimeException $e) {
                            throw new ReturnException(self::ERR_KASSA_INSUFFICIENT, 'Возврат наличными невозможен: ' . $e->getMessage());
                        }
                    }

                    $db->prepare("UPDATE payments SET cash_refund_id = ? WHERE id = ?")
                       ->execute([$appliedRefundId, $refundPaymentId]);
                }
            }

            // Recompute invoice totals. paid_amount includes the return credit
            // so debt lands on zero when the goods fully come back, but the
            // STATUS distinguishes a real sale (`paid`) from a fully-returned
            // sale (`returned`) — the latter means no cash ever stayed.
            $newPaid = bcadd(self::decimal($invoice['paid_amount']), $appliedCredit, 2);
            $newDebt = bcsub(self::decimal($invoice['total']), $newPaid, 2);
            if (bccomp($newDebt, '0', 2) < 0) { $newDebt = '0.00'; }

            // Cash portion so far (excludes return_credit siblings already in the ledger
            // AND this one, which hasn't been inserted yet).
            $cashSt = $db->prepare(
                "SELECT COALESCE(SUM(amount), 0) FROM payments
                 WHERE invoice_id = ? AND company_id = ? AND source NOT IN ('return_credit','reversal','advance','advance_use')"
            );
            $cashSt->execute([$invoiceId, $companyId]);
            $cashPortion = self::decimal((string)$cashSt->fetchColumn());
            // Reversals subtract from cash — but SUM above already respects that if
            // reversal rows carry negative `amount`. (See Phase 07.3 reversal design.)

            if (bccomp($newDebt, '0', 2) <= 0) {
                $newStatus = bccomp($cashPortion, '0', 2) > 0 ? 'paid' : 'returned';
            } elseif (bccomp($newPaid, '0', 2) > 0) {
                $newStatus = 'partial';
            } else {
                $newStatus = 'unpaid';
            }
            $db->prepare(
                "UPDATE invoices SET paid_amount=?, debt_amount=?, payment_status=?, status=?, updated_at=NOW() WHERE id=?"
            )->execute([$newPaid, $newDebt, $newStatus, $newStatus, $invoiceId]);

            $db->commit();
        } catch (\PDOException $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            // DB-unique idempotency race winner.
            if ($e->getCode() === '23000' && $idemKey !== '') {
                $retry = Database::getInstance()->prepare(
                    "SELECT id, return_number, total_credit FROM returns
                     WHERE company_id = ? AND idempotency_key = ? LIMIT 1"
                );
                $retry->execute([$companyId, $idemKey]);
                if ($row = $retry->fetch()) {
                    return [
                        'id'           => (int)$row['id'],
                        'number'       => (string)$row['return_number'],
                        'total_credit' => self::decimal($row['total_credit']),
                        'duplicate'    => true,
                    ];
                }
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        ActivityLogger::log('return_created', $companyId, $userId, 'return', $returnId, [
            'return_number'    => $returnNumber,
            'invoice_id'       => $invoiceId,
            'total_credit'     => $totalCredit,
            'applied_credit'   => $appliedCredit,
            'overflow_amount'  => $overflowAmount,
            'overflow_strategy'=> $overflow,
            'advance_id'       => $appliedAdvanceId,
            'cash_refund_id'   => $appliedRefundId,
        ]);
        foreach ($lines as $ln) {
            if ($ln['condition'] === 'damaged') {
                ActivityLogger::log('return_damaged_line', $companyId, $userId, 'return', $returnId, [
                    'product_id' => $ln['product_id'],
                    'quantity'   => $ln['quantity'],
                    'credit'     => $ln['line_credit'],
                ]);
            }
        }

        return [
            'id'              => $returnId,
            'number'          => $returnNumber,
            'total_credit'    => $totalCredit,
            'applied_credit'  => $appliedCredit,
            'overflow_amount' => $overflowAmount,
            'overflow_strategy' => $overflow,
            'advance_id'      => $appliedAdvanceId,
            'cash_refund_id'  => $appliedRefundId,
            'refund_number'   => $appliedRefundNum,
            'duplicate'       => false,
        ];
    }

    public static function listForInvoice(int $companyId, int $invoiceId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT r.*, (SELECT COUNT(*) FROM return_items ri WHERE ri.return_id = r.id) AS lines_count
             FROM returns r WHERE r.company_id = ? AND r.source_invoice_id = ?
             ORDER BY r.id DESC"
        );
        $st->execute([$companyId, $invoiceId]);
        return $st->fetchAll();
    }

    public static function findForCompany(int $companyId, int $returnId): ?array
    {
        $db = Database::getInstance();
        $head = $db->prepare("SELECT * FROM returns WHERE company_id = ? AND id = ? LIMIT 1");
        $head->execute([$companyId, $returnId]);
        $ret = $head->fetch();
        if (!$ret) { return null; }
        $lines = $db->prepare("SELECT * FROM return_items WHERE return_id = ? ORDER BY id ASC");
        $lines->execute([$returnId]);
        $ret['items'] = $lines->fetchAll();
        return $ret;
    }

    private static function decimal(mixed $v, int $scale = 2): string
    {
        if (is_string($v)) {
            $v = trim(str_replace([' ', ','], ['', '.'], $v));
            if ($v === '' || !preg_match('/^-?\d+(\.\d+)?$/', $v)) { return number_format(0, $scale, '.', ''); }
            return bcadd($v, '0', $scale);
        }
        return number_format((float)$v, $scale, '.', '');
    }

    private static function isValidDate(string $date): bool
    {
        $dt = \DateTime::createFromFormat('Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }
}

class ReturnException extends \RuntimeException
{
    public function __construct(string $tag, string $humanMessage)
    {
        parent::__construct($humanMessage, 0);
        $this->tag = $tag;
    }
    public string $tag;
    public function getTag(): string { return $this->tag; }
}
