<?php

namespace App\Services;

use App\Core\Database;

/**
 * Phase 08.3 — warehouse stock movement ledger.
 *
 * `product_stocks` (product_id, warehouse_id, quantity) is the single
 * per-warehouse source of truth from this phase on: every mutation goes
 * through `move()`, which row-locks the (product, warehouse) pair, applies
 * a signed delta, refuses to go negative, and appends an immutable
 * `stock_movements` row carrying the resulting balance. Callers never write
 * `product_stocks` directly.
 *
 * `products.stock_quantity` (the pre-existing company-wide cached total used
 * by Invoice/Return/dashboard) is left untouched by this service — its own
 * call sites keep updating it exactly as before, so existing financial logic
 * is not altered. This service only adds the per-warehouse ledger alongside
 * it; the two stay consistent because every warehouse-level mutation that
 * also changes the company-wide total (sale, purchase receipt, return,
 * cancellation reversal) is paired with the existing stock_quantity write at
 * its call site, while transfers (which do not change the total) only touch
 * this ledger.
 *
 * No method opens its own transaction — callers that need atomicity across
 * several calls (e.g. `transfer()`'s two legs) rely on the shared PDO
 * singleton already being inside their own `beginTransaction()`.
 */
class StockService
{
    public const ERR_INSUFFICIENT_STOCK = 'INSUFFICIENT_STOCK';
    public const ERR_SAME_WAREHOUSE     = 'SAME_WAREHOUSE';
    public const ERR_WAREHOUSE_NOT_FOUND = 'WAREHOUSE_NOT_FOUND';
    public const ERR_PRODUCT_NOT_FOUND  = 'PRODUCT_NOT_FOUND';
    public const ERR_NON_POSITIVE       = 'NON_POSITIVE';
    public const ERR_IDEM_CONFLICT      = 'IDEMPOTENCY_CONFLICT';

    /**
     * Apply a signed quantity delta to one (product, warehouse) row and
     * record the movement. Returns the new balance as a decimal string.
     *
     * @throws StockException ERR_INSUFFICIENT_STOCK if the result would be negative.
     */
    public static function move(
        int $companyId,
        int $warehouseId,
        int $productId,
        string $qtySigned,
        string $movementType,
        string $condition,
        int $userId,
        ?string $refType = null,
        ?int $refId = null,
        ?string $reason = null,
        ?string $notes = null
    ): string {
        $db = Database::getInstance();
        // Self-wrapping: participate in the caller's open transaction when
        // there is one (PurchaseService/Invoice/ReturnService call us from
        // inside their own tx); otherwise open one here so the row lock
        // below actually holds for the duration of this mutation.
        $ownsTx = !$db->inTransaction();
        if ($ownsTx) {
            $db->beginTransaction();
        }
        try {
            // Tenant isolation: every mutation funnels through here, so this is
            // the one place that must refuse a warehouse/product that does not
            // belong to the caller's company, regardless of which controller
            // or service supplied the ids.
            $whCheck = $db->prepare('SELECT 1 FROM warehouses WHERE id = ? AND company_id = ? LIMIT 1');
            $whCheck->execute([$warehouseId, $companyId]);
            if (!$whCheck->fetchColumn()) {
                throw new StockException(self::ERR_WAREHOUSE_NOT_FOUND, 'Склад не найден.');
            }
            $prCheck = $db->prepare('SELECT 1 FROM products WHERE id = ? AND company_id = ? LIMIT 1');
            $prCheck->execute([$productId, $companyId]);
            if (!$prCheck->fetchColumn()) {
                throw new StockException(self::ERR_PRODUCT_NOT_FOUND, 'Товар не найден.');
            }

            $db->prepare(
                'INSERT INTO product_stocks (product_id, warehouse_id, quantity) VALUES (?, ?, 0)
                 ON DUPLICATE KEY UPDATE quantity = quantity'
            )->execute([$productId, $warehouseId]);

            $lock = $db->prepare(
                'SELECT quantity FROM product_stocks WHERE product_id = ? AND warehouse_id = ? LIMIT 1 FOR UPDATE'
            );
            $lock->execute([$productId, $warehouseId]);
            $current = self::decimal($lock->fetchColumn());
            $new = bcadd($current, $qtySigned, 3);
            if (bccomp($new, '0', 3) < 0) {
                throw new StockException(self::ERR_INSUFFICIENT_STOCK, 'Недостаточно остатка на складе.');
            }

            $db->prepare('UPDATE product_stocks SET quantity = ?, updated_at = NOW() WHERE product_id = ? AND warehouse_id = ?')
                ->execute([$new, $productId, $warehouseId]);

            $db->prepare(
                'INSERT INTO stock_movements
                 (company_id, warehouse_id, product_id, movement_type, condition_type, qty_signed, balance_after, reference_type, reference_id, reason, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$companyId, $warehouseId, $productId, $movementType, $condition, $qtySigned, $new, $refType, $refId, $reason, $notes, $userId]);

            if ($ownsTx) {
                $db->commit();
            }
            return $new;
        } catch (\Throwable $e) {
            if ($ownsTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Receive stock into a warehouse (purchase confirm). */
    public static function receive(int $companyId, int $warehouseId, int $productId, string $qty, int $userId, int $purchaseId): string
    {
        return self::move($companyId, $warehouseId, $productId, $qty, 'purchase_receipt', 'intact', $userId, 'purchase', $purchaseId);
    }

    /** Deduct stock for a confirmed sale (invoice confirm). */
    public static function issueSale(int $companyId, int $warehouseId, int $productId, string $qty, int $userId, int $invoiceId): string
    {
        return self::move($companyId, $warehouseId, $productId, bcmul($qty, '-1', 3), 'sale', 'intact', $userId, 'invoice', $invoiceId);
    }

    /** Reverse a sale's stock effect on invoice cancel/delete/edit-replace. */
    public static function reverseSale(int $companyId, int $warehouseId, int $productId, string $qty, int $userId, int $invoiceId): string
    {
        return self::move($companyId, $warehouseId, $productId, $qty, 'sale_cancel', 'intact', $userId, 'invoice', $invoiceId);
    }

    /** Restock an intact returned line. */
    public static function returnIntact(int $companyId, int $warehouseId, int $productId, string $qty, int $userId, int $returnId): string
    {
        return self::move($companyId, $warehouseId, $productId, $qty, 'return_intact', 'intact', $userId, 'return', $returnId);
    }

    /**
     * Log a damaged returned line into quarantine. Does NOT touch sellable
     * `product_stocks` or `products.stock_quantity` — matches the existing
     * `ReturnService` rule that damaged lines are never restocked as sellable.
     */
    public static function returnDamaged(int $companyId, int $warehouseId, int $productId, string $qty, int $userId, int $returnId): void
    {
        $db = Database::getInstance();
        $db->prepare(
            'INSERT INTO product_stock_damaged (product_id, warehouse_id, quantity) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity), updated_at = NOW()'
        )->execute([$productId, $warehouseId, $qty]);

        $db->prepare(
            'INSERT INTO stock_movements
             (company_id, warehouse_id, product_id, movement_type, condition_type, qty_signed, balance_after, reference_type, reference_id, created_by)
             VALUES (?, ?, ?, \'return_damaged\', \'damaged\', ?, 0, \'return\', ?, ?)'
        )->execute([$companyId, $warehouseId, $productId, $qty, $returnId, $userId]);
    }

    /** Manual positive adjustment (приход без документа). */
    public static function adjustIn(int $companyId, int $warehouseId, int $productId, string $qty, int $userId, string $reason, string $notes = ''): string
    {
        return self::move($companyId, $warehouseId, $productId, $qty, 'adjustment_in', 'intact', $userId, null, null, $reason, $notes !== '' ? $notes : null);
    }

    /** Manual negative adjustment (списание/расход). */
    public static function adjustOut(int $companyId, int $warehouseId, int $productId, string $qty, int $userId, string $reason, string $notes = ''): string
    {
        return self::move($companyId, $warehouseId, $productId, bcmul($qty, '-1', 3), 'adjustment_out', 'intact', $userId, null, null, $reason, $notes !== '' ? $notes : null);
    }

    /**
     * Move stock between two warehouses of the same company atomically.
     * Equal outflow and inflow; no change to the company-wide total.
     * Idempotent: a repeated `idemKey` returns the prior transfer unchanged.
     */
    public static function transfer(
        int $companyId,
        int $fromWarehouseId,
        int $toWarehouseId,
        int $productId,
        string $qty,
        int $userId,
        string $idemKey = '',
        string $notes = ''
    ): array {
        if ($fromWarehouseId === $toWarehouseId) {
            throw new StockException(self::ERR_SAME_WAREHOUSE, 'Склад отправления и назначения совпадают.');
        }
        if (bccomp($qty, '0', 3) <= 0) {
            throw new StockException(self::ERR_NON_POSITIVE, 'Количество перемещения должно быть больше 0.');
        }

        $db = Database::getInstance();

        if ($idemKey !== '') {
            $prior = $db->prepare('SELECT * FROM stock_transfers WHERE company_id = ? AND idempotency_key = ? LIMIT 1');
            $prior->execute([$companyId, $idemKey]);
            if ($row = $prior->fetch()) {
                return ['id' => (int)$row['id'], 'number' => $row['transfer_number'], 'duplicate' => true];
            }
        }

        $db->beginTransaction();
        try {
            if ($idemKey !== '') {
                $again = $db->prepare('SELECT * FROM stock_transfers WHERE company_id = ? AND idempotency_key = ? LIMIT 1');
                $again->execute([$companyId, $idemKey]);
                if ($row = $again->fetch()) {
                    $db->commit();
                    return ['id' => (int)$row['id'], 'number' => $row['transfer_number'], 'duplicate' => true];
                }
            }

            // Lock warehouse rows in a fixed order (lowest id first) to avoid deadlocks
            // when two transfers run between the same pair of warehouses concurrently.
            $ids = [$fromWarehouseId, $toWarehouseId];
            sort($ids);
            $db->prepare('SELECT id FROM warehouses WHERE id IN (?, ?) AND company_id = ? FOR UPDATE')
                ->execute([$ids[0], $ids[1], $companyId]);

            $lock = $db->prepare('SELECT next_transfer_number FROM companies WHERE id = ? FOR UPDATE');
            $lock->execute([$companyId]);
            $next = (int)($lock->fetchColumn() ?: 1);
            $transferNumber = 'TR-' . str_pad((string)$next, 6, '0', STR_PAD_LEFT);
            $db->prepare('UPDATE companies SET next_transfer_number = next_transfer_number + 1 WHERE id = ?')->execute([$companyId]);

            // Insert the transfer header first so both movement rows can carry
            // its real id as reference_id (no fragile "backfill latest 2 rows").
            $cols = 'company_id, transfer_number, from_warehouse_id, to_warehouse_id, product_id, quantity, notes, created_by';
            $placeholders = '?, ?, ?, ?, ?, ?, ?, ?';
            $args = [$companyId, $transferNumber, $fromWarehouseId, $toWarehouseId, $productId, $qty, $notes !== '' ? $notes : null, $userId];
            if ($idemKey !== '') {
                $cols .= ', idempotency_key';
                $placeholders .= ', ?';
                $args[] = $idemKey;
            }
            $db->prepare("INSERT INTO stock_transfers ({$cols}) VALUES ({$placeholders})")->execute($args);
            $transferId = (int)$db->lastInsertId();

            self::move($companyId, $fromWarehouseId, $productId, bcmul($qty, '-1', 3), 'transfer_out', 'intact', $userId, 'transfer', $transferId, null, $notes !== '' ? $notes : null);
            self::move($companyId, $toWarehouseId, $productId, $qty, 'transfer_in', 'intact', $userId, 'transfer', $transferId, null, $notes !== '' ? $notes : null);

            $db->commit();

            ActivityLogger::log('stock_transfer_created', $companyId, $userId, 'stock_transfer', $transferId, [
                'transfer_number'    => $transferNumber,
                'from_warehouse_id'  => $fromWarehouseId,
                'to_warehouse_id'    => $toWarehouseId,
                'product_id'         => $productId,
                'quantity'           => $qty,
            ]);

            return ['id' => $transferId, 'number' => $transferNumber, 'duplicate' => false];
        } catch (\PDOException $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            if ($e->getCode() === '23000' && $idemKey !== '') {
                $retry = $db->prepare('SELECT * FROM stock_transfers WHERE company_id = ? AND idempotency_key = ? LIMIT 1');
                $retry->execute([$companyId, $idemKey]);
                if ($row = $retry->fetch()) {
                    return ['id' => (int)$row['id'], 'number' => $row['transfer_number'], 'duplicate' => true];
                }
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }
    }

    /** Per-warehouse balances for one product (Остатки view / product card). */
    public static function balancesForProduct(int $companyId, int $productId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT w.id AS warehouse_id, w.name AS warehouse_name, COALESCE(ps.quantity, 0) AS quantity,
                    COALESCE(psd.quantity, 0) AS damaged_quantity
             FROM warehouses w
             LEFT JOIN product_stocks ps ON ps.warehouse_id = w.id AND ps.product_id = ?
             LEFT JOIN product_stock_damaged psd ON psd.warehouse_id = w.id AND psd.product_id = ?
             WHERE w.company_id = ?
             ORDER BY w.is_default DESC, w.name ASC"
        );
        $st->execute([$productId, $productId, $companyId]);
        return $st->fetchAll();
    }

    /** Company-wide stock overview, one row per product per warehouse with stock > 0. */
    public static function overview(int $companyId, string $search = ''): array
    {
        $db = Database::getInstance();
        $where = 'p.company_id = ? AND ps.quantity > 0';
        $params = [$companyId];
        if ($search !== '') {
            $where .= ' AND (p.name LIKE ? OR p.sku LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }
        $st = $db->prepare(
            "SELECT p.id AS product_id, p.name AS product_name, p.sku, p.unit,
                    w.id AS warehouse_id, w.name AS warehouse_name, ps.quantity
             FROM product_stocks ps
             JOIN products p ON p.id = ps.product_id
             JOIN warehouses w ON w.id = ps.warehouse_id
             WHERE {$where}
             ORDER BY p.name ASC, w.is_default DESC"
        );
        $st->execute($params);
        return $st->fetchAll();
    }

    /** Movement history for one product (Движение товара), newest first. */
    public static function historyForProduct(int $companyId, int $productId, int $limit = 100): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT sm.*, w.name AS warehouse_name
             FROM stock_movements sm
             JOIN warehouses w ON w.id = sm.warehouse_id
             WHERE sm.company_id = ? AND sm.product_id = ?
             ORDER BY sm.id DESC
             LIMIT ?"
        );
        $st->execute([$companyId, $productId, $limit]);
        return $st->fetchAll();
    }

    private static function decimal(mixed $v): string
    {
        if ($v === null || $v === false) {
            return '0.000';
        }
        return bcadd((string)$v, '0', 3);
    }
}

class StockException extends \RuntimeException
{
    public function __construct(string $tag, string $humanMessage)
    {
        parent::__construct($humanMessage, 0);
        $this->tag = $tag;
    }
    public string $tag;
    public function getTag(): string { return $this->tag; }
}
