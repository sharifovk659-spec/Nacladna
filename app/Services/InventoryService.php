<?php

namespace App\Services;

use App\Core\Database;

/**
 * Phase 08.5 — Stocktaking (Инвентаризация).
 *
 * Lifecycle: draft -> confirmed | cancelled. A draft never touches stock
 * (`product_stocks` / `products.stock_quantity`) — same rule as purchases
 * and invoices. Only `confirm()` posts movements, and only for the signed
 * difference (`actual_quantity - book_quantity`) of each counted line.
 *
 * Version-snapshot + conflict detection (BUSINESS-LOGIC.md §5): each line
 * carries the `book_quantity` it was snapshotted at and `snapshot_at`. On
 * confirm, every line's current `product_stocks.quantity` is re-read (locked
 * FOR UPDATE) and compared to its snapshot. If it has drifted — e.g. a sale
 * happened while the count was open — that line is NOT posted: it is
 * re-snapshotted to the current quantity and its `actual_quantity`/
 * `discrepancy_reason` are cleared, forcing a fresh recount. The whole
 * confirm is refused (409, no partial posting) until every line is
 * re-verified and resubmitted. This protects the concurrent sale's own
 * movement from ever being lost or overwritten by a stale stocktake.
 *
 * WAC: an inventory adjustment never touches `products.purchase_price` —
 * it corrects quantity only, never cost, per the owner's explicit rule
 * (a shortfall/surplus is not a cost-bearing receipt).
 */
class InventoryService
{
    public const ERR_WAREHOUSE_INVALID  = 'WAREHOUSE_INVALID';
    public const ERR_NO_ITEMS           = 'NO_ITEMS';
    public const ERR_SESSION_NOT_FOUND  = 'SESSION_NOT_FOUND';
    public const ERR_NOT_DRAFT          = 'NOT_DRAFT';
    public const ERR_NOT_COUNTED        = 'NOT_COUNTED';
    public const ERR_CONFLICT           = 'CONFLICT';
    public const ERR_ITEM_NOT_FOUND     = 'ITEM_NOT_FOUND';

    /**
     * Create a draft session. `scope=full` snapshots every product currently
     * present in the warehouse's `product_stocks`; `scope=partial` snapshots
     * only the given `productIds`.
     */
    public static function create(int $companyId, int $userId, array $payload): array
    {
        $warehouseId = (int)($payload['warehouse_id'] ?? 0);
        $scope       = ($payload['scope'] ?? 'partial') === 'full' ? 'full' : 'partial';
        $productIds  = array_values(array_unique(array_map('intval', is_array($payload['product_ids'] ?? null) ? $payload['product_ids'] : [])));
        $notes       = trim((string)($payload['notes'] ?? ''));
        $idemKey     = substr(trim((string)($payload['idempotency_key'] ?? '')), 0, 64);

        $db = Database::getInstance();

        $whSt = $db->prepare('SELECT id FROM warehouses WHERE id = ? AND company_id = ? LIMIT 1');
        $whSt->execute([$warehouseId, $companyId]);
        if (!$whSt->fetch()) {
            throw new InventoryException(self::ERR_WAREHOUSE_INVALID, 'Склад не найден.');
        }

        if ($idemKey !== '') {
            $prior = $db->prepare('SELECT id, session_number FROM inventory_sessions WHERE company_id = ? AND idempotency_key = ? LIMIT 1');
            $prior->execute([$companyId, $idemKey]);
            if ($row = $prior->fetch()) {
                return ['id' => (int)$row['id'], 'number' => $row['session_number'], 'duplicate' => true];
            }
        }

        $db->beginTransaction();
        try {
            if ($idemKey !== '') {
                $again = $db->prepare('SELECT id, session_number FROM inventory_sessions WHERE company_id = ? AND idempotency_key = ? LIMIT 1');
                $again->execute([$companyId, $idemKey]);
                if ($row = $again->fetch()) {
                    $db->commit();
                    return ['id' => (int)$row['id'], 'number' => $row['session_number'], 'duplicate' => true];
                }
            }

            if ($scope === 'full') {
                $rows = $db->prepare('SELECT product_id, quantity FROM product_stocks WHERE warehouse_id = ?');
                $rows->execute([$warehouseId]);
                $snapshot = [];
                foreach ($rows->fetchAll() as $r) {
                    $snapshot[(int)$r['product_id']] = (string)$r['quantity'];
                }
            } else {
                if (empty($productIds)) {
                    throw new InventoryException(self::ERR_NO_ITEMS, 'Выберите хотя бы один товар.');
                }
                $snapshot = [];
                $qSt = $db->prepare('SELECT COALESCE(quantity, 0) AS q FROM product_stocks WHERE product_id = ? AND warehouse_id = ? LIMIT 1');
                foreach ($productIds as $pid) {
                    $pCheck = $db->prepare('SELECT 1 FROM products WHERE id = ? AND company_id = ? LIMIT 1');
                    $pCheck->execute([$pid, $companyId]);
                    if (!$pCheck->fetch()) { continue; }
                    $qSt->execute([$pid, $warehouseId]);
                    $snapshot[$pid] = (string)($qSt->fetchColumn() ?: '0');
                }
            }
            if (empty($snapshot)) {
                throw new InventoryException(self::ERR_NO_ITEMS, 'Нет товаров для инвентаризации на этом складе.');
            }

            $lock = $db->prepare('SELECT next_inventory_number FROM companies WHERE id = ? FOR UPDATE');
            $lock->execute([$companyId]);
            $next = (int)($lock->fetchColumn() ?: 1);
            $sessionNumber = 'INV-' . str_pad((string)$next, 6, '0', STR_PAD_LEFT);
            $db->prepare('UPDATE companies SET next_inventory_number = next_inventory_number + 1 WHERE id = ?')->execute([$companyId]);

            $cols = 'company_id, warehouse_id, session_number, scope, status, notes, created_by';
            $placeholders = '?, ?, ?, ?, \'draft\', ?, ?';
            $args = [$companyId, $warehouseId, $sessionNumber, $scope, $notes !== '' ? $notes : null, $userId];
            if ($idemKey !== '') {
                $cols .= ', idempotency_key';
                $placeholders .= ', ?';
                $args[] = $idemKey;
            }
            $db->prepare("INSERT INTO inventory_sessions ({$cols}) VALUES ({$placeholders})")->execute($args);
            $sessionId = (int)$db->lastInsertId();

            $insItem = $db->prepare(
                'INSERT INTO inventory_items (session_id, product_id, book_quantity, snapshot_at) VALUES (?, ?, ?, NOW())'
            );
            foreach ($snapshot as $pid => $qty) {
                $insItem->execute([$sessionId, $pid, $qty]);
            }

            $db->commit();
        } catch (\PDOException $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            if ($e->getCode() === '23000' && $idemKey !== '') {
                $retry = $db->prepare('SELECT id, session_number FROM inventory_sessions WHERE company_id = ? AND idempotency_key = ? LIMIT 1');
                $retry->execute([$companyId, $idemKey]);
                if ($row = $retry->fetch()) {
                    return ['id' => (int)$row['id'], 'number' => $row['session_number'], 'duplicate' => true];
                }
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        ActivityLogger::log('inventory_session_created', $companyId, $userId, 'inventory_session', $sessionId, [
            'session_number' => $sessionNumber,
            'warehouse_id'   => $warehouseId,
            'scope'          => $scope,
            'items'          => count($snapshot),
        ]);

        return ['id' => $sessionId, 'number' => $sessionNumber, 'duplicate' => false];
    }

    /** Record (or clear) a recount line. Draft-only; never touches stock. */
    public static function recount(int $companyId, int $userId, int $sessionId, int $itemId, ?string $actualQty, string $reason): array
    {
        $db = Database::getInstance();
        $session = self::lockSession($db, $companyId, $sessionId);
        if ($session['status'] !== 'draft') {
            throw new InventoryException(self::ERR_NOT_DRAFT, 'Пересчёт возможен только в черновике.');
        }
        $itemSt = $db->prepare('SELECT * FROM inventory_items WHERE id = ? AND session_id = ? LIMIT 1');
        $itemSt->execute([$itemId, $sessionId]);
        $item = $itemSt->fetch();
        if (!$item) {
            throw new InventoryException(self::ERR_ITEM_NOT_FOUND, 'Позиция не найдена.');
        }

        $actual = $actualQty === null || $actualQty === '' ? null : self::decimal($actualQty);
        $db->prepare(
            'UPDATE inventory_items SET actual_quantity = ?, discrepancy_reason = ?, counted_by = ?, counted_at = NOW(), updated_at = NOW() WHERE id = ?'
        )->execute([$actual, $reason !== '' ? $reason : null, $actual === null ? null : $userId, $itemId]);

        return [
            'item_id'        => $itemId,
            'book_quantity'  => $item['book_quantity'],
            'actual_quantity'=> $actual,
            'difference'     => $actual === null ? null : bcsub($actual, (string)$item['book_quantity'], 3),
        ];
    }

    /**
     * Confirm the session: re-verify every line's book quantity against the
     * live `product_stocks` row. Any drift aborts the whole confirm (no
     * partial posting) and re-snapshots the drifted lines for a fresh count.
     * Only once every line is clean does it post the signed differences and
     * mark the session confirmed. Idempotent on an already-confirmed session.
     */
    public static function confirm(int $companyId, int $userId, int $sessionId): array
    {
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $session = self::lockSession($db, $companyId, $sessionId);
            if ($session['status'] === 'confirmed') {
                $db->commit();
                return ['id' => $sessionId, 'status' => 'confirmed', 'duplicate' => true];
            }
            if ($session['status'] !== 'draft') {
                throw new InventoryException(self::ERR_NOT_DRAFT, 'Провести можно только черновик инвентаризации.');
            }

            $itemsSt = $db->prepare('SELECT * FROM inventory_items WHERE session_id = ? ORDER BY id ASC FOR UPDATE');
            $itemsSt->execute([$sessionId]);
            $items = $itemsSt->fetchAll();
            if (empty($items)) {
                throw new InventoryException(self::ERR_NO_ITEMS, 'В инвентаризации нет позиций.');
            }

            $warehouseId = (int)$session['warehouse_id'];
            $conflicts = [];
            $notCounted = [];
            $toPost = [];

            $liveSt = $db->prepare(
                'SELECT COALESCE(quantity, 0) AS q FROM product_stocks WHERE product_id = ? AND warehouse_id = ? LIMIT 1 FOR UPDATE'
            );
            foreach ($items as $item) {
                $liveSt->execute([$item['product_id'], $warehouseId]);
                $live = $liveSt->fetchColumn();
                $live = $live === false ? '0.000' : bcadd((string)$live, '0', 3);
                $book = bcadd((string)$item['book_quantity'], '0', 3);

                if (bccomp($live, $book, 3) !== 0) {
                    // Stock moved since this line's snapshot (e.g. a sale was
                    // confirmed during the count) — require a fresh recount
                    // rather than posting against a stale book quantity.
                    $db->prepare(
                        'UPDATE inventory_items SET book_quantity = ?, snapshot_at = NOW(), actual_quantity = NULL, discrepancy_reason = NULL, counted_by = NULL, counted_at = NULL, updated_at = NOW() WHERE id = ?'
                    )->execute([$live, $item['id']]);
                    $conflicts[] = [
                        'item_id' => (int)$item['id'],
                        'product_id' => (int)$item['product_id'],
                        'old_book_quantity' => $book,
                        'new_book_quantity' => $live,
                    ];
                    continue;
                }
                if ($item['actual_quantity'] === null) {
                    $notCounted[] = (int)$item['id'];
                    continue;
                }
                $diff = bcsub((string)$item['actual_quantity'], $book, 3);
                if (bccomp($diff, '0', 3) !== 0) {
                    $toPost[] = ['item' => $item, 'diff' => $diff];
                }
            }

            if (!empty($conflicts)) {
                $db->commit();
                throw new InventoryConflictException($conflicts);
            }
            if (!empty($notCounted)) {
                $db->rollBack();
                throw new InventoryException(self::ERR_NOT_COUNTED, 'Не все позиции пересчитаны.');
            }

            foreach ($toPost as $row) {
                $item = $row['item'];
                $diff = $row['diff'];
                $type = bccomp($diff, '0', 3) > 0 ? 'inventory_surplus' : 'inventory_shortfall';
                StockService::move(
                    $companyId,
                    $warehouseId,
                    (int)$item['product_id'],
                    $diff,
                    $type,
                    'intact',
                    $userId,
                    'inventory',
                    $sessionId,
                    (string)($item['discrepancy_reason'] ?? '') ?: null
                );
                $db->prepare('UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ? AND company_id = ?')
                   ->execute([$diff, $item['product_id'], $companyId]);
            }

            $db->prepare('UPDATE inventory_sessions SET status = \'confirmed\', confirmed_by = ?, confirmed_at = NOW(), updated_at = NOW() WHERE id = ?')
               ->execute([$userId, $sessionId]);

            $db->commit();
        } catch (InventoryConflictException $e) {
            throw $e;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        ActivityLogger::log('inventory_session_confirmed', $companyId, $userId, 'inventory_session', $sessionId, [
            'session_number' => $session['session_number'],
            'adjusted_lines' => count($toPost),
        ]);

        return ['id' => $sessionId, 'status' => 'confirmed', 'duplicate' => false, 'adjusted_lines' => count($toPost)];
    }

    public static function cancel(int $companyId, int $userId, int $sessionId): array
    {
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $session = self::lockSession($db, $companyId, $sessionId);
            if ($session['status'] !== 'draft') {
                throw new InventoryException(self::ERR_NOT_DRAFT, 'Отменить можно только черновик.');
            }
            $db->prepare('UPDATE inventory_sessions SET status = \'cancelled\', cancelled_by = ?, cancelled_at = NOW(), updated_at = NOW() WHERE id = ?')
               ->execute([$userId, $sessionId]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }

        ActivityLogger::log('inventory_session_cancelled', $companyId, $userId, 'inventory_session', $sessionId, [
            'session_number' => $session['session_number'],
        ]);

        return ['id' => $sessionId, 'status' => 'cancelled'];
    }

    public static function listForCompany(int $companyId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT s.*, w.name AS warehouse_name,
                    (SELECT COUNT(*) FROM inventory_items ii WHERE ii.session_id = s.id) AS items_count
             FROM inventory_sessions s
             JOIN warehouses w ON w.id = s.warehouse_id
             WHERE s.company_id = ?
             ORDER BY s.id DESC"
        );
        $st->execute([$companyId]);
        return $st->fetchAll();
    }

    public static function findForCompany(int $companyId, int $sessionId): ?array
    {
        $db = Database::getInstance();
        $head = $db->prepare(
            "SELECT s.*, w.name AS warehouse_name
             FROM inventory_sessions s
             JOIN warehouses w ON w.id = s.warehouse_id
             WHERE s.id = ? AND s.company_id = ? LIMIT 1"
        );
        $head->execute([$sessionId, $companyId]);
        $session = $head->fetch();
        if (!$session) { return null; }

        $items = $db->prepare(
            "SELECT ii.*, p.name AS product_name, p.unit, p.purchase_price AS wac
             FROM inventory_items ii
             JOIN products p ON p.id = ii.product_id
             WHERE ii.session_id = ? ORDER BY ii.id ASC"
        );
        $items->execute([$sessionId]);
        $session['items'] = $items->fetchAll();
        return $session;
    }

    /** One item row (for the W07 per-product recount screen). */
    public static function findItem(int $companyId, int $sessionId, int $itemId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT ii.*, p.name AS product_name, p.unit, s.company_id, s.status AS session_status, s.session_number
             FROM inventory_items ii
             JOIN inventory_sessions s ON s.id = ii.session_id
             JOIN products p ON p.id = ii.product_id
             WHERE ii.id = ? AND ii.session_id = ? AND s.company_id = ? LIMIT 1"
        );
        $st->execute([$itemId, $sessionId, $companyId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    private static function lockSession(\PDO $db, int $companyId, int $sessionId): array
    {
        $st = $db->prepare('SELECT * FROM inventory_sessions WHERE id = ? AND company_id = ? LIMIT 1 FOR UPDATE');
        $st->execute([$sessionId, $companyId]);
        $session = $st->fetch();
        if (!$session) {
            throw new InventoryException(self::ERR_SESSION_NOT_FOUND, 'Инвентаризация не найдена.');
        }
        return $session;
    }

    private static function decimal(mixed $v, int $scale = 3): string
    {
        if (is_string($v)) {
            $v = trim(str_replace([' ', ','], ['', '.'], $v));
            if ($v === '' || !preg_match('/^-?\d+(\.\d+)?$/', $v)) { return number_format(0, $scale, '.', ''); }
            return bcadd($v, '0', $scale);
        }
        return number_format((float)$v, $scale, '.', '');
    }
}

class InventoryException extends \RuntimeException
{
    public function __construct(string $tag, string $humanMessage)
    {
        parent::__construct($humanMessage, 0);
        $this->tag = $tag;
    }
    public string $tag;
    public function getTag(): string { return $this->tag; }
}

/** Thrown when confirm() finds drifted lines; carries the conflict list for the UI. */
class InventoryConflictException extends \RuntimeException
{
    public function __construct(public readonly array $conflicts)
    {
        parent::__construct('Остатки изменились с момента подсчёта. Требуется повторная проверка.', 0);
    }
}
