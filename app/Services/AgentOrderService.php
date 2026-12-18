<?php

namespace App\Services;

use App\Core\Database;
use App\Models\AgentOrder;
use App\Models\AgentStock;
use App\Models\Client;
use App\Models\InvoiceQrCode;

/**
 * PHASE 09.4 — order, sale and delivery from the agent's own stock.
 *
 * Delivery is modelled as one single event per order: the agent records the
 * actually-delivered quantity (<= ordered) for each line, in one action,
 * which immediately produces exactly one invoice and flips the order to
 * `delivered`. This keeps "no duplicate confirm" simple: the order's own
 * status is the idempotency guard (delivery only runs from `in_delivery`,
 * and flips away from it inside the same transaction that writes the
 * invoice), so a repeated click just sees the already-`delivered` state and
 * no-ops instead of creating a second invoice or re-touching stock.
 *
 * Stock is debited exactly once in the whole handover -> order -> delivery
 * lifecycle: goods already left the company warehouse at PHASE 09.3
 * handover time (StockService::move, 'transfer_out'). Delivery only debits
 * the agent's own balance (`agent_stock`) and the company-wide cached total
 * (`products.stock_quantity`) — the warehouse ledger is never touched here,
 * so nothing is subtracted from the warehouse a second time.
 */
class AgentOrderService
{
    public static function createOrder(
        int $companyId,
        int $agentId,
        int $clientId,
        array $items,
        int $userId,
        ?string $idempotencyKey = null
    ): int {
        $db = Database::getInstance();

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $dup = $db->prepare('SELECT id FROM agent_orders WHERE company_id = ? AND idempotency_key = ? LIMIT 1');
            $dup->execute([$companyId, $idempotencyKey]);
            if ($existing = $dup->fetchColumn()) {
                return (int)$existing;
            }
        }

        if (!Client::findForCompany($clientId, $companyId)) {
            throw new \RuntimeException('Клиент не найден.');
        }

        $normItems = [];
        foreach ($items as $raw) {
            $productId = (int)($raw['product_id'] ?? 0);
            $qty = round((float)($raw['quantity'] ?? 0), 3);
            $price = round((float)($raw['unit_price'] ?? 0), 2);
            if ($productId <= 0 || $qty <= 0 || $price < 0) {
                continue;
            }
            $prod = $db->prepare("SELECT name, unit FROM products WHERE id = ? AND company_id = ? AND status = 'active' LIMIT 1");
            $prod->execute([$productId, $companyId]);
            $p = $prod->fetch();
            if (!$p) {
                throw new \RuntimeException('Один из товаров не найден.');
            }
            $lineTotal = round($qty * $price, 2);
            $normItems[] = [
                'product_id' => $productId,
                'product_name' => $p['name'],
                'unit' => $p['unit'],
                'quantity' => number_format($qty, 3, '.', ''),
                'unit_price' => number_format($price, 2, '.', ''),
                'line_total' => number_format($lineTotal, 2, '.', ''),
            ];
        }
        if (empty($normItems)) {
            throw new \RuntimeException('Добавьте хотя бы один товар в заказ.');
        }

        $db->beginTransaction();
        try {
            $orderNumber = AgentOrder::reserveOrderNumber($db, $companyId);
            $db->prepare(
                'INSERT INTO agent_orders (company_id, agent_id, client_id, order_number, status, idempotency_key, created_by)
                 VALUES (?, ?, ?, ?, \'new\', ?, ?)'
            )->execute([$companyId, $agentId, $clientId, $orderNumber, $idempotencyKey ?: null, $userId]);
            $orderId = (int)$db->lastInsertId();

            $insItem = $db->prepare(
                'INSERT INTO agent_order_items (order_id, product_id, product_name, unit, quantity, unit_price, line_total)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($normItems as $it) {
                $insItem->execute([$orderId, $it['product_id'], $it['product_name'], $it['unit'], $it['quantity'], $it['unit_price'], $it['line_total']]);
            }

            $db->commit();
            return $orderId;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private static function lockOrder(\PDO $db, int $orderId, int $agentId, int $companyId): array
    {
        $lock = $db->prepare('SELECT * FROM agent_orders WHERE id = ? AND agent_id = ? AND company_id = ? FOR UPDATE');
        $lock->execute([$orderId, $agentId, $companyId]);
        $order = $lock->fetch();
        if (!$order) {
            throw new \RuntimeException('Заказ не найден.');
        }
        return $order;
    }

    public static function confirm(int $orderId, int $agentId, int $companyId): array
    {
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $order = self::lockOrder($db, $orderId, $agentId, $companyId);
            if ($order['status'] === 'new') {
                $db->prepare("UPDATE agent_orders SET status = 'confirmed', confirmed_at = NOW() WHERE id = ?")->execute([$orderId]);
                $order['status'] = 'confirmed';
            }
            $db->commit();
            return $order;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }
    }

    public static function startDelivery(int $orderId, int $agentId, int $companyId): array
    {
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $order = self::lockOrder($db, $orderId, $agentId, $companyId);
            if ($order['status'] === 'confirmed') {
                $db->prepare("UPDATE agent_orders SET status = 'in_delivery' WHERE id = ?")->execute([$orderId]);
                $order['status'] = 'in_delivery';
            }
            $db->commit();
            return $order;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }
    }

    public static function cancel(int $orderId, int $agentId, int $companyId): array
    {
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $order = self::lockOrder($db, $orderId, $agentId, $companyId);
            if (in_array($order['status'], ['delivered', 'cancelled'], true)) {
                $db->commit();
                return $order;
            }
            $db->prepare("UPDATE agent_orders SET status = 'cancelled', cancelled_at = NOW() WHERE id = ?")->execute([$orderId]);
            $order['status'] = 'cancelled';
            $db->commit();
            return $order;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }
    }

    /**
     * Deliver (fully or partially): $delivered = [product_id => qty, ...].
     * Idempotent — a repeated call on an already-`delivered` order is a
     * no-op and returns the existing result, never a second invoice.
     */
    public static function deliver(int $orderId, int $agentId, int $companyId, array $delivered, int $userId): array
    {
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $order = self::lockOrder($db, $orderId, $agentId, $companyId);

            if ($order['status'] === 'delivered') {
                $db->commit();
                return ['order' => $order, 'invoice_id' => $order['invoice_id'], 'duplicate' => true];
            }
            if ($order['status'] !== 'in_delivery') {
                throw new \RuntimeException('Заказ должен быть в статусе "В доставке".');
            }

            $itemsSt = $db->prepare('SELECT * FROM agent_order_items WHERE order_id = ?');
            $itemsSt->execute([$orderId]);
            $orderItems = $itemsSt->fetchAll();

            $invoiceItems = [];
            $subtotal = '0.00';
            foreach ($orderItems as $row) {
                $productId = (int)$row['product_id'];
                $qty = round((float)($delivered[$productId] ?? 0), 3);
                if ($qty <= 0) {
                    continue;
                }
                if ($qty > (float)$row['quantity'] - (float)$row['delivered_quantity'] + 1e-9) {
                    throw new \RuntimeException('Нельзя доставить больше заказанного: ' . $row['product_name']);
                }

                $balance = AgentStock::balance($companyId, $agentId, $productId);
                if (bccomp($balance, number_format($qty, 3, '.', ''), 3) < 0) {
                    throw new \RuntimeException('Недостаточно остатка у агента для товара: ' . $row['product_name']);
                }

                $avgCost = AgentStock::currentAvgCost($db, $companyId, $agentId, $productId);
                AgentStock::applyDelta(
                    $db, $companyId, $agentId, $productId, number_format(-$qty, 3, '.', ''), 'sale_out', $userId,
                    'agent_order', $orderId
                );

                $db->prepare('UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND company_id = ? AND stock_quantity >= ?')
                    ->execute([$qty, $productId, $companyId, $qty]);

                $newDelivered = round((float)$row['delivered_quantity'] + $qty, 3);
                $db->prepare('UPDATE agent_order_items SET delivered_quantity = ? WHERE id = ?')
                    ->execute([$newDelivered, $row['id']]);

                $unitPrice = (string)$row['unit_price'];
                $lineTotal = bcmul(number_format($qty, 3, '.', ''), $unitPrice, 2);
                $subtotal = bcadd($subtotal, $lineTotal, 2);

                $invoiceItems[] = [
                    'product_id' => $productId,
                    'product_name' => $row['product_name'],
                    'unit' => $row['unit'],
                    'quantity' => number_format($qty, 3, '.', ''),
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                    'cost_price' => $avgCost,
                ];
            }

            if (empty($invoiceItems)) {
                throw new \RuntimeException('Укажите доставленное количество хотя бы для одного товара.');
            }

            $lockCo = $db->prepare('SELECT next_invoice_number FROM companies WHERE id = ? FOR UPDATE');
            $lockCo->execute([$companyId]);
            $nextNum = (int)$lockCo->fetchColumn();
            if ($nextNum <= 0) { $nextNum = 1; }
            $invoiceNumber = 'NK-' . str_pad((string)$nextNum, 6, '0', STR_PAD_LEFT);
            $db->prepare('UPDATE companies SET next_invoice_number = next_invoice_number + 1 WHERE id = ?')->execute([$companyId]);

            $db->prepare(
                "INSERT INTO invoices
                 (company_id, client_id, created_by, invoice_number, invoice_date, subtotal, discount, total,
                  paid_amount, debt_amount, payment_status, status, notes, source_type, source_id)
                 VALUES (?, ?, ?, ?, CURDATE(), ?, 0.00, ?, 0.00, ?, 'unpaid', 'unpaid', ?, 'agent_order', ?)"
            )->execute([
                $companyId, $order['client_id'], $userId, $invoiceNumber, $subtotal, $subtotal, $subtotal,
                'Заказ агента ' . $order['order_number'], $orderId,
            ]);
            $invoiceId = (int)$db->lastInsertId();

            $insInvItem = $db->prepare(
                'INSERT INTO invoice_items (invoice_id, product_id, product_name, unit, quantity, unit_price, discount, line_total, cost_price)
                 VALUES (?, ?, ?, ?, ?, ?, 0.00, ?, ?)'
            );
            foreach ($invoiceItems as $it) {
                $insInvItem->execute([
                    $invoiceId, $it['product_id'], $it['product_name'], $it['unit'],
                    $it['quantity'], $it['unit_price'], $it['line_total'], $it['cost_price'],
                ]);
            }

            $allDelivered = true;
            $recheck = $db->prepare('SELECT quantity, delivered_quantity FROM agent_order_items WHERE order_id = ?');
            $recheck->execute([$orderId]);
            foreach ($recheck->fetchAll() as $r) {
                if (bccomp((string)$r['delivered_quantity'], (string)$r['quantity'], 3) < 0) {
                    $allDelivered = false;
                    break;
                }
            }

            $db->prepare(
                "UPDATE agent_orders SET status = 'delivered', invoice_id = ?, delivered_at = NOW() WHERE id = ?"
            )->execute([$invoiceId, $orderId]);

            $db->commit();

            InvoiceQrCode::syncForInvoice($invoiceId, $companyId);
            ActivityLogger::log('agent_order_delivered', $companyId, $userId, 'agent_order', $orderId, [
                'invoice_id' => $invoiceId,
                'full' => $allDelivered,
            ]);

            $order['status'] = 'delivered';
            return ['order' => $order, 'invoice_id' => $invoiceId, 'duplicate' => false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
