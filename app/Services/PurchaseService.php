<?php

namespace App\Services;

use App\Core\Database;
use App\Models\Warehouse;

/**
 * Phase 08.2 — Suppliers & Purchases.
 *
 * Single receiving pipeline: draft -> confirm -> cancel. Confirm is the only
 * moment stock moves — a draft never touches `products.stock_quantity`, per
 * the project rule that draft documents must not affect stock/finance.
 *
 * Scope guard (owner directive, "не имитируй ещё не реализованные
 * финансовые операции" / "не создавай дублирующие источники остатков"):
 *   - Receiving always targets the company's single default warehouse
 *     (validated server-side); multi-warehouse receiving is a later phase.
 *   - No supplier payments/returns-to-supplier ledger — payable is a read
 *     model (Supplier::payable), not a ledger table, in this sub-phase.
 *
 * Phase 08.4 — WAC costing. `confirm()` recomputes `products.purchase_price`
 * (the running company-wide weighted-average cost) per BUSINESS-LOGIC.md §6:
 *   WAC_new = (old_qty*old_WAC + receipt_qty*unit_cost) / (old_qty+receipt_qty)
 * `old_qty` is the product's `stock_quantity` *before* this receipt (locked
 * FOR UPDATE here, since it is read-then-written outside StockService's own
 * lock). If the prior cost is unknown (`purchase_price IS NULL`) or there was
 * no prior stock, the new WAC is simply this receipt's unit_cost — a fresh,
 * genuinely-known baseline going forward; we never backfill the unknown
 * portion as if it cost 0 (ASSUMED, see PROJECT-STATUS.md).
 */
class PurchaseService
{
    public const ERR_SUPPLIER_NOT_FOUND  = 'SUPPLIER_NOT_FOUND';
    public const ERR_WAREHOUSE_INVALID   = 'WAREHOUSE_INVALID';
    public const ERR_NO_ITEMS            = 'NO_ITEMS';
    public const ERR_NON_POSITIVE        = 'NON_POSITIVE';
    public const ERR_PURCHASE_NOT_FOUND  = 'PURCHASE_NOT_FOUND';
    public const ERR_NOT_DRAFT           = 'NOT_DRAFT';

    public static function create(int $companyId, int $userId, array $payload): array
    {
        $supplierId = (int)($payload['supplier_id'] ?? 0);
        $itemsIn    = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        $idemKey    = substr(trim((string)($payload['idempotency_key'] ?? '')), 0, 64);
        $notes      = trim((string)($payload['notes'] ?? ''));
        $terms      = ($payload['payment_terms'] ?? 'credit') === 'paid' ? 'paid' : 'credit';
        $discount   = self::decimal($payload['discount_amount'] ?? 0);

        if (empty($itemsIn)) {
            throw new PurchaseException(self::ERR_NO_ITEMS, 'Добавьте хотя бы один товар в закупку.');
        }

        $db = Database::getInstance();

        $supSt = $db->prepare("SELECT id FROM suppliers WHERE id = ? AND company_id = ? LIMIT 1");
        $supSt->execute([$supplierId, $companyId]);
        if (!$supSt->fetch()) {
            throw new PurchaseException(self::ERR_SUPPLIER_NOT_FOUND, 'Поставщик не найден.');
        }

        $warehouse = Warehouse::defaultForCompany($companyId);
        if (!$warehouse) {
            throw new PurchaseException(self::ERR_WAREHOUSE_INVALID, 'Основной склад не настроен.');
        }
        $warehouseId = (int)$warehouse['id'];

        if ($idemKey !== '') {
            $stmt = $db->prepare(
                "SELECT id, purchase_number, total_amount FROM purchases
                 WHERE company_id = ? AND idempotency_key = ? LIMIT 1"
            );
            $stmt->execute([$companyId, $idemKey]);
            if ($prior = $stmt->fetch()) {
                return self::toResult($prior, true);
            }
        }

        $lines = [];
        $subtotal = '0.00';
        foreach ($itemsIn as $raw) {
            $qty  = self::decimal($raw['quantity'] ?? 0, 3);
            $cost = self::decimal($raw['unit_cost'] ?? 0);
            if (bccomp($qty, '0', 3) <= 0 || bccomp($cost, '0', 2) < 0) {
                throw new PurchaseException(self::ERR_NON_POSITIVE, 'Количество и цена закупки должны быть больше 0.');
            }
            $productId = (int)($raw['product_id'] ?? 0);
            $name = trim((string)($raw['product_name'] ?? ''));
            $unit = trim((string)($raw['unit'] ?? 'шт'));
            if ($productId > 0) {
                $pSt = $db->prepare("SELECT name, unit FROM products WHERE id = ? AND company_id = ? LIMIT 1");
                $pSt->execute([$productId, $companyId]);
                if ($p = $pSt->fetch()) {
                    $name = $name !== '' ? $name : (string)$p['name'];
                    $unit = $unit !== '' ? $unit : (string)$p['unit'];
                } else {
                    $productId = 0;
                }
            }
            if ($name === '') {
                throw new PurchaseException(self::ERR_NO_ITEMS, 'У строки закупки не указано название товара.');
            }
            $lineTotal = bcmul($qty, $cost, 2);
            $lines[] = [
                'product_id'   => $productId ?: null,
                'product_name' => $name,
                'unit'         => $unit,
                'quantity'     => $qty,
                'unit_cost'    => $cost,
                'line_total'   => $lineTotal,
            ];
            $subtotal = bcadd($subtotal, $lineTotal, 2);
        }
        if (bccomp($discount, $subtotal, 2) > 0) {
            $discount = $subtotal;
        }
        $total = bcsub($subtotal, $discount, 2);

        $db->beginTransaction();
        try {
            if ($idemKey !== '') {
                $again = $db->prepare(
                    "SELECT id, purchase_number, total_amount FROM purchases
                     WHERE company_id = ? AND idempotency_key = ? LIMIT 1"
                );
                $again->execute([$companyId, $idemKey]);
                if ($priorRow = $again->fetch()) {
                    $db->commit();
                    return self::toResult($priorRow, true);
                }
            }

            $lock = $db->prepare("SELECT next_purchase_number FROM companies WHERE id = ? FOR UPDATE");
            $lock->execute([$companyId]);
            $next = (int)$lock->fetchColumn();
            if ($next <= 0) { $next = 1; }
            $purchaseNumber = 'PO-' . str_pad((string)$next, 6, '0', STR_PAD_LEFT);
            $db->prepare("UPDATE companies SET next_purchase_number = next_purchase_number + 1 WHERE id = ?")
               ->execute([$companyId]);

            $cols = 'company_id, supplier_id, warehouse_id, purchase_number, status, payment_terms, subtotal, discount_amount, total_amount, notes, created_by';
            $placeholders = '?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?';
            $args = [$companyId, $supplierId, $warehouseId, $purchaseNumber, 'draft', $terms, $subtotal, $discount, $total, $notes !== '' ? $notes : null, $userId];
            if ($idemKey !== '') {
                $cols .= ', idempotency_key';
                $placeholders .= ', ?';
                $args[] = $idemKey;
            }
            $db->prepare("INSERT INTO purchases ({$cols}) VALUES ({$placeholders})")->execute($args);
            $purchaseId = (int)$db->lastInsertId();

            $insLine = $db->prepare(
                "INSERT INTO purchase_items (purchase_id, product_id, product_name, unit, quantity, unit_cost, line_total)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            foreach ($lines as $ln) {
                $insLine->execute([$purchaseId, $ln['product_id'], $ln['product_name'], $ln['unit'], $ln['quantity'], $ln['unit_cost'], $ln['line_total']]);
            }

            $db->commit();
        } catch (\PDOException $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            if ($e->getCode() === '23000' && $idemKey !== '') {
                $retry = $db->prepare(
                    "SELECT id, purchase_number, total_amount FROM purchases
                     WHERE company_id = ? AND idempotency_key = ? LIMIT 1"
                );
                $retry->execute([$companyId, $idemKey]);
                if ($row = $retry->fetch()) {
                    return self::toResult($row, true);
                }
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        ActivityLogger::log('purchase_created', $companyId, $userId, 'purchase', $purchaseId, [
            'purchase_number' => $purchaseNumber,
            'supplier_id'      => $supplierId,
            'total_amount'     => $total,
        ]);

        return [
            'id'        => $purchaseId,
            'number'    => $purchaseNumber,
            'total'     => $total,
            'duplicate' => false,
        ];
    }

    public static function confirm(int $companyId, int $userId, int $purchaseId): array
    {
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $st = $db->prepare("SELECT * FROM purchases WHERE id = ? AND company_id = ? LIMIT 1 FOR UPDATE");
            $st->execute([$purchaseId, $companyId]);
            $purchase = $st->fetch();
            if (!$purchase) {
                throw new PurchaseException(self::ERR_PURCHASE_NOT_FOUND, 'Закупка не найдена.');
            }
            if ($purchase['status'] !== 'draft') {
                if ($purchase['status'] === 'confirmed') {
                    $db->commit();
                    return ['id' => $purchaseId, 'status' => 'confirmed', 'duplicate' => true];
                }
                throw new PurchaseException(self::ERR_NOT_DRAFT, 'Подтвердить можно только черновик закупки.');
            }

            $itemsSt = $db->prepare("SELECT * FROM purchase_items WHERE purchase_id = ? FOR UPDATE");
            $itemsSt->execute([$purchaseId]);
            $items = $itemsSt->fetchAll();

            // products.stock_quantity stays the company-wide cached total
            // (unchanged write path); StockService owns the per-warehouse
            // ledger (product_stocks + stock_movements) for this receipt.
            $restock = $db->prepare(
                "UPDATE products SET stock_quantity = stock_quantity + ?, purchase_price = ? WHERE id = ? AND company_id = ?"
            );
            $lockProduct = $db->prepare(
                "SELECT stock_quantity, purchase_price FROM products WHERE id = ? AND company_id = ? FOR UPDATE"
            );
            foreach ($items as $item) {
                if ((int)$item['product_id'] > 0) {
                    $lockProduct->execute([$item['product_id'], $companyId]);
                    $prod = $lockProduct->fetch();
                    $newWac = self::recomputeWac(
                        (string)($prod['stock_quantity'] ?? '0'),
                        $prod['purchase_price'] === null ? null : (string)$prod['purchase_price'],
                        (string)$item['quantity'],
                        (string)$item['unit_cost']
                    );
                    $restock->execute([$item['quantity'], $newWac, $item['product_id'], $companyId]);
                    StockService::receive($companyId, (int)$purchase['warehouse_id'], (int)$item['product_id'], $item['quantity'], $userId, $purchaseId);
                }
            }

            $db->prepare("UPDATE purchases SET status = 'confirmed', confirmed_at = NOW(), updated_at = NOW() WHERE id = ?")
               ->execute([$purchaseId]);

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        ActivityLogger::log('purchase_confirmed', $companyId, $userId, 'purchase', $purchaseId, [
            'purchase_number' => $purchase['purchase_number'],
        ]);

        return ['id' => $purchaseId, 'status' => 'confirmed', 'duplicate' => false];
    }

    public static function cancel(int $companyId, int $userId, int $purchaseId): array
    {
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $st = $db->prepare("SELECT * FROM purchases WHERE id = ? AND company_id = ? LIMIT 1 FOR UPDATE");
            $st->execute([$purchaseId, $companyId]);
            $purchase = $st->fetch();
            if (!$purchase) {
                throw new PurchaseException(self::ERR_PURCHASE_NOT_FOUND, 'Закупка не найдена.');
            }
            if ($purchase['status'] !== 'draft') {
                throw new PurchaseException(self::ERR_NOT_DRAFT, 'Отменить можно только черновик закупки.');
            }
            $db->prepare("UPDATE purchases SET status = 'cancelled', cancelled_at = NOW(), updated_at = NOW() WHERE id = ?")
               ->execute([$purchaseId]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        ActivityLogger::log('purchase_cancelled', $companyId, $userId, 'purchase', $purchaseId, [
            'purchase_number' => $purchase['purchase_number'],
        ]);

        return ['id' => $purchaseId, 'status' => 'cancelled'];
    }

    public static function listForCompany(int $companyId, string $search = ''): array
    {
        $db = Database::getInstance();
        $where = 'p.company_id = ?';
        $params = [$companyId];
        if ($search !== '') {
            $where .= ' AND (s.name LIKE ? OR p.purchase_number LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }
        $st = $db->prepare(
            "SELECT p.*, s.name AS supplier_name FROM purchases p
             JOIN suppliers s ON s.id = p.supplier_id
             WHERE {$where} ORDER BY p.id DESC"
        );
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function findForCompany(int $companyId, int $purchaseId): ?array
    {
        $db = Database::getInstance();
        $head = $db->prepare(
            "SELECT p.*, s.name AS supplier_name, w.name AS warehouse_name
             FROM purchases p
             JOIN suppliers s ON s.id = p.supplier_id
             JOIN warehouses w ON w.id = p.warehouse_id
             WHERE p.id = ? AND p.company_id = ? LIMIT 1"
        );
        $head->execute([$purchaseId, $companyId]);
        $purchase = $head->fetch();
        if (!$purchase) { return null; }
        $lines = $db->prepare("SELECT * FROM purchase_items WHERE purchase_id = ? ORDER BY id ASC");
        $lines->execute([$purchaseId]);
        $purchase['items'] = $lines->fetchAll();
        return $purchase;
    }

    private static function toResult(array $row, bool $duplicate): array
    {
        return [
            'id'        => (int)$row['id'],
            'number'    => (string)$row['purchase_number'],
            'total'     => self::decimal($row['total_amount']),
            'duplicate' => $duplicate,
        ];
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

    /**
     * BUSINESS-LOGIC.md §6: WAC_new = (old_qty*old_WAC + receipt_qty*unit_cost) / (old_qty+receipt_qty),
     * "если стоимость известна". If the prior cost is unknown or there was no
     * prior stock, the new WAC is just this receipt's unit_cost — never 0.
     */
    private static function recomputeWac(string $oldQty, ?string $oldWac, string $receiptQty, string $unitCost): string
    {
        if ($oldWac === null || bccomp($oldQty, '0', 3) <= 0) {
            return bcadd($unitCost, '0', 2);
        }
        $num = bcadd(bcmul($oldQty, $oldWac, 6), bcmul($receiptQty, $unitCost, 6), 6);
        $den = bcadd($oldQty, $receiptQty, 3);
        return bcdiv($num, $den, 2);
    }
}

class PurchaseException extends \RuntimeException
{
    public function __construct(string $tag, string $humanMessage)
    {
        parent::__construct($humanMessage, 0);
        $this->tag = $tag;
    }
    public string $tag;
    public function getTag(): string { return $this->tag; }
}
