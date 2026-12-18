<?php

namespace App\Services;

use App\Core\Database;
use App\Models\AgentStock;
use App\Models\AgentStockTransfer;
use App\Models\Warehouse;

/**
 * PHASE 09.3 — goods handover to / return from a sales agent.
 *
 * Handover and return are internal relocations of already-owned stock, never
 * a sale: `products.stock_quantity` (the company-wide total) is left
 * untouched by both, exactly like a warehouse-to-warehouse transfer (see
 * StockService's own header comment) — only the warehouse-level ledger
 * (`product_stocks` via StockService, movement types `transfer_out`/
 * `transfer_in`) and the new per-agent ledger (`agent_stock` /
 * `agent_stock_movements`) move. This is what keeps
 * warehouse + Σ(agent balances) == products.stock_quantity at every step,
 * and is why neither path ever creates revenue or client debt.
 */
class AgentStockService
{
    /** Create a pending handover document (stock does not move yet — see confirmReceipt). */
    public static function createHandover(
        int $companyId,
        int $agentId,
        int $warehouseId,
        array $items,
        int $userId,
        ?string $idempotencyKey = null
    ): int {
        $db = Database::getInstance();

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $dup = $db->prepare(
                "SELECT id FROM agent_stock_transfers WHERE company_id = ? AND idempotency_key = ? LIMIT 1"
            );
            $dup->execute([$companyId, $idempotencyKey]);
            if ($existing = $dup->fetchColumn()) {
                return (int)$existing;
            }
        }

        $items = self::normalizeItems($db, $companyId, $items);
        if (empty($items)) {
            throw new \RuntimeException('Добавьте хотя бы один товар для передачи.');
        }

        $wh = $db->prepare('SELECT id FROM warehouses WHERE id = ? AND company_id = ? LIMIT 1');
        $wh->execute([$warehouseId, $companyId]);
        if (!$wh->fetchColumn()) {
            throw new \RuntimeException('Склад не найден.');
        }

        $db->beginTransaction();
        try {
            $docNumber = AgentStockTransfer::reserveDocNumber($db, $companyId);
            $db->prepare(
                'INSERT INTO agent_stock_transfers (company_id, agent_id, warehouse_id, direction, status, doc_number, idempotency_key, created_by)
                 VALUES (?, ?, ?, \'handover\', \'pending\', ?, ?, ?)'
            )->execute([$companyId, $agentId, $warehouseId, $docNumber, $idempotencyKey ?: null, $userId]);
            $transferId = (int)$db->lastInsertId();

            $insItem = $db->prepare(
                'INSERT INTO agent_stock_transfer_items (transfer_id, product_id, quantity) VALUES (?, ?, ?)'
            );
            foreach ($items as $it) {
                $insItem->execute([$transferId, $it['product_id'], $it['quantity']]);
            }

            $db->commit();
            return $transferId;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Agent confirms receipt: moves stock warehouse -> agent, exactly once (idempotent on status). */
    public static function confirmReceipt(int $companyId, int $transferId, int $agentId, int $userId): array
    {
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $lock = $db->prepare(
                'SELECT * FROM agent_stock_transfers WHERE id = ? AND company_id = ? AND agent_id = ? FOR UPDATE'
            );
            $lock->execute([$transferId, $companyId, $agentId]);
            $transfer = $lock->fetch();
            if (!$transfer) {
                throw new \RuntimeException('Документ передачи не найден.');
            }
            if ($transfer['status'] !== 'pending') {
                // Already confirmed (or cancelled) — idempotent no-op, do not move stock twice.
                $db->commit();
                return $transfer;
            }

            $items = $db->prepare('SELECT product_id, quantity FROM agent_stock_transfer_items WHERE transfer_id = ?');
            $items->execute([$transferId]);
            $rows = $items->fetchAll();

            $readWac = $db->prepare('SELECT purchase_price FROM products WHERE id = ? AND company_id = ? LIMIT 1');
            foreach ($rows as $row) {
                $productId = (int)$row['product_id'];
                $qty = (string)$row['quantity'];

                \App\Services\StockService::move(
                    $companyId,
                    (int)$transfer['warehouse_id'],
                    $productId,
                    bcmul($qty, '-1', 3),
                    'transfer_out',
                    'intact',
                    $userId,
                    'agent_transfer',
                    $transferId
                );

                $readWac->execute([$productId, $companyId]);
                $wac = $readWac->fetchColumn();
                $unitCost = ($wac === false || $wac === null) ? '0.00' : (string)$wac;

                $oldQty = AgentStock::balance($companyId, $agentId, $productId);
                $oldAvg = AgentStock::currentAvgCost($db, $companyId, $agentId, $productId);
                $newAvg = self::recomputeAvg($oldQty, $oldAvg, $qty, $unitCost);

                AgentStock::applyDelta(
                    $db, $companyId, $agentId, $productId, $qty, 'handover_in', $userId,
                    'agent_transfer', $transferId, $newAvg
                );

                $db->prepare('UPDATE agent_stock_transfer_items SET cost_price = ? WHERE transfer_id = ? AND product_id = ?')
                    ->execute([$unitCost, $transferId, $productId]);
            }

            $db->prepare(
                "UPDATE agent_stock_transfers SET status = 'confirmed', confirmed_by = ?, confirmed_at = NOW() WHERE id = ?"
            )->execute([$userId, $transferId]);

            $db->commit();
            $lock->execute([$transferId, $companyId, $agentId]);
            return $lock->fetch();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Return unsold goods from the agent back to a warehouse — single-step, immediately confirmed. */
    public static function createReturn(
        int $companyId,
        int $agentId,
        int $warehouseId,
        array $items,
        int $userId,
        ?string $idempotencyKey = null
    ): int {
        $db = Database::getInstance();

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $dup = $db->prepare(
                "SELECT id FROM agent_stock_transfers WHERE company_id = ? AND idempotency_key = ? LIMIT 1"
            );
            $dup->execute([$companyId, $idempotencyKey]);
            if ($existing = $dup->fetchColumn()) {
                return (int)$existing;
            }
        }

        $items = self::normalizeItems($db, $companyId, $items);
        if (empty($items)) {
            throw new \RuntimeException('Добавьте хотя бы один товар для возврата.');
        }

        $wh = $db->prepare('SELECT id FROM warehouses WHERE id = ? AND company_id = ? LIMIT 1');
        $wh->execute([$warehouseId, $companyId]);
        if (!$wh->fetchColumn()) {
            throw new \RuntimeException('Склад не найден.');
        }

        $db->beginTransaction();
        try {
            $docNumber = AgentStockTransfer::reserveDocNumber($db, $companyId);
            $db->prepare(
                'INSERT INTO agent_stock_transfers (company_id, agent_id, warehouse_id, direction, status, doc_number, idempotency_key, created_by, confirmed_by, confirmed_at)
                 VALUES (?, ?, ?, \'return\', \'confirmed\', ?, ?, ?, ?, NOW())'
            )->execute([$companyId, $agentId, $warehouseId, $docNumber, $idempotencyKey ?: null, $userId, $userId]);
            $transferId = (int)$db->lastInsertId();

            $insItem = $db->prepare(
                'INSERT INTO agent_stock_transfer_items (transfer_id, product_id, quantity) VALUES (?, ?, ?)'
            );

            foreach ($items as $it) {
                $productId = $it['product_id'];
                $qty = $it['quantity'];

                // Insufficient agent balance throws (ERR via RuntimeException), rolling back the whole return.
                AgentStock::applyDelta(
                    $db, $companyId, $agentId, $productId, bcmul($qty, '-1', 3), 'return_out', $userId,
                    'agent_transfer', $transferId
                );

                \App\Services\StockService::move(
                    $companyId, $warehouseId, $productId, $qty, 'transfer_in', 'intact', $userId,
                    'agent_transfer', $transferId
                );

                $insItem->execute([$transferId, $productId, $qty]);
            }

            $db->commit();
            return $transferId;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private static function normalizeItems(\PDO $db, int $companyId, array $rawItems): array
    {
        $items = [];
        foreach ($rawItems as $raw) {
            $productId = (int)($raw['product_id'] ?? 0);
            $qty = round((float)($raw['quantity'] ?? 0), 3);
            if ($productId <= 0 || $qty <= 0) {
                continue;
            }
            $check = $db->prepare("SELECT id FROM products WHERE id = ? AND company_id = ? AND status = 'active' LIMIT 1");
            $check->execute([$productId, $companyId]);
            if (!$check->fetchColumn()) {
                throw new \RuntimeException('Один из товаров не найден.');
            }
            $items[] = ['product_id' => $productId, 'quantity' => number_format($qty, 3, '.', '')];
        }
        return $items;
    }

    private static function recomputeAvg(string $oldQty, ?string $oldAvg, string $addQty, string $unitCost): string
    {
        if ($oldAvg === null || bccomp($oldQty, '0', 3) <= 0) {
            return bcadd($unitCost, '0', 2);
        }
        $num = bcadd(bcmul($oldQty, $oldAvg, 6), bcmul($addQty, $unitCost, 6), 6);
        $den = bcadd($oldQty, $addQty, 3);
        return bcdiv($num, $den, 2);
    }
}
