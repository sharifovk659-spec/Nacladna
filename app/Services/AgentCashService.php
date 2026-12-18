<?php

namespace App\Services;

use App\Core\Database;
use App\Models\AgentCash;
use App\Models\AgentCashHandover;
use App\Models\AgentClient;
use App\Models\AgentStock;
use App\Models\Invoice;
use App\Models\Warehouse;

/**
 * PHASE 09.5 — agent payment collection + client returns against a
 * delivered agent order. PHASE 09.6 — cash handover to the owner.
 *
 * Money is never fabricated here: payment collection reuses
 * `PaymentService::applyMulti` unchanged (the exact FIFO debt-settlement
 * logic already used by the office `/debts/pay` flow) and returns reuse
 * `ReturnService::create` unchanged (debt recompute, discount proration,
 * synthetic `return_credit` payment row, overflow refusal). Neither
 * financial engine is forked or duplicated — this service only adds the
 * agent-side cash/stock ledger on top, so the agent's own money and goods
 * stay accounted separately from company cash until handover (09.6).
 */
class AgentCashService
{
    /**
     * Collect a payment from a client the agent is responsible for, against
     * that client's open invoices (FIFO, exactly like the office flow), and
     * credit the collected amount into the agent's own cash balance.
     */
    public static function collectPayment(
        int $companyId,
        int $agentId,
        int $clientId,
        string $amount,
        string $method,
        int $userId,
        ?string $idempotencyKey = null
    ): array {
        if (!AgentClient::isAssigned($companyId, $agentId, $clientId)) {
            throw new \RuntimeException('Этот клиент не закреплён за вами.');
        }

        $db = Database::getInstance();

        // PaymentService::applyMulti() accepts an idempotency_key parameter
        // but does not currently enforce it (pre-existing gap, out of this
        // phase's scope to change in a shared financial service). Guard the
        // replay here instead: a DB named lock serializes concurrent
        // double-submits of the same key so the dedupe check below cannot
        // race, then the check itself makes a retried submit a true no-op.
        $lockName = null;
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $lockName = 'agent_cash_collect:' . $companyId . ':' . $agentId . ':' . $idempotencyKey;
            $gotLock = $db->query("SELECT GET_LOCK(" . $db->quote($lockName) . ", 10)")->fetchColumn();
            if (!$gotLock) {
                throw new \RuntimeException('Повторите попытку — приём оплаты уже обрабатывается.');
            }
        }

        try {
            if ($idempotencyKey !== null && $idempotencyKey !== '') {
                $dup = $db->prepare(
                    'SELECT id FROM agent_cash_movements WHERE company_id = ? AND agent_id = ? AND idempotency_key = ? LIMIT 1'
                );
                $dup->execute([$companyId, $agentId, $idempotencyKey]);
                if ($dup->fetchColumn()) {
                    return ['duplicate' => true, 'allocated' => '0.00', 'leftover' => '0.00', 'allocations' => []];
                }
            }

            $result = \App\Services\PaymentService::applyMulti($companyId, $clientId, $amount, $method, $userId, $idempotencyKey, false);
            $allocated = $result['allocated'];

            if (bccomp($allocated, '0', 2) > 0) {
                $db->beginTransaction();
                try {
                    AgentCash::applyDelta(
                        $db, $companyId, $agentId, $allocated, 'collected_in', $userId,
                        'payment_batch', null, $idempotencyKey
                    );
                    $db->commit();
                } catch (\Throwable $e) {
                    if ($db->inTransaction()) { $db->rollBack(); }
                    throw $e;
                }
            }

            return $result;
        } finally {
            if ($lockName !== null) {
                $db->query("SELECT RELEASE_LOCK(" . $db->quote($lockName) . ")");
            }
        }
    }

    /**
     * A client returns goods against an invoice that THIS agent personally
     * delivered (invoices.source_type='agent_order', agent matches) — the
     * goods go back into the agent's own stock, not the warehouse, since
     * they never left it in the first place at sale time (Phase 09.4).
     * ReturnService::create() still owns all debt/payment/discount logic
     * unchanged; this wrapper only redirects the stock side.
     */
    public static function createReturn(
        int $companyId,
        int $agentId,
        int $invoiceId,
        array $items,
        int $userId,
        ?string $idempotencyKey = null
    ): array {
        $db = Database::getInstance();
        $invoice = Invoice::findForCompany($invoiceId, $companyId);
        if (!$invoice || (string)($invoice['source_type'] ?? '') !== 'agent_order') {
            throw new \RuntimeException('Накладная не найдена или не относится к заказу агента.');
        }
        $orderCheck = $db->prepare('SELECT agent_id FROM agent_orders WHERE id = ? AND company_id = ? LIMIT 1');
        $orderCheck->execute([(int)$invoice['source_id'], $companyId]);
        $orderAgentId = (int)$orderCheck->fetchColumn();
        if ($orderAgentId !== $agentId) {
            throw new \RuntimeException('Этот заказ доставлял не вы.');
        }

        $payload = [
            'source_invoice_id' => $invoiceId,
            'items' => array_map(static fn ($it) => [
                'source_invoice_item_id' => (int)($it['source_invoice_item_id'] ?? 0),
                'quantity' => $it['quantity'] ?? 0,
                'condition' => 'intact',
            ], $items),
            'idempotency_key' => $idempotencyKey,
            'overflow_strategy' => 'refuse',
        ];
        $result = \App\Services\ReturnService::create($companyId, $userId, $payload);

        if (empty($result['duplicate'])) {
            $linesSt = $db->prepare(
                "SELECT product_id, quantity FROM return_items WHERE return_id = ? AND `condition` = 'intact' AND product_id IS NOT NULL"
            );
            $linesSt->execute([(int)$result['id']]);
            $lines = $linesSt->fetchAll();

            if (!empty($lines)) {
                $warehouse = Warehouse::defaultForCompany($companyId);
                $warehouseId = $warehouse['id'] ?? null;
                $db->beginTransaction();
                try {
                    foreach ($lines as $ln) {
                        $productId = (int)$ln['product_id'];
                        $qty = (string)$ln['quantity'];
                        // ReturnService already restocked the warehouse ledger (returnIntact)
                        // and products.stock_quantity. Reroute the warehouse-level portion to
                        // the agent: move it back out of the warehouse ledger (net zero there)
                        // and into agent_stock — products.stock_quantity is correctly left as
                        // ReturnService set it (the company owns these goods again, just via
                        // the agent, not the shelf).
                        if ($warehouseId !== null) {
                            \App\Services\StockService::move(
                                $companyId, (int)$warehouseId, $productId, bcmul($qty, '-1', 3),
                                'transfer_out', 'intact', $userId, 'agent_client_return', (int)$result['id']
                            );
                        }
                        $oldQty = AgentStock::balance($companyId, $agentId, $productId);
                        $oldAvg = AgentStock::currentAvgCost($db, $companyId, $agentId, $productId);
                        AgentStock::applyDelta(
                            $db, $companyId, $agentId, $productId, $qty, 'client_return_in', $userId,
                            'return', (int)$result['id'], $oldAvg
                        );
                    }
                    $db->commit();
                } catch (\Throwable $e) {
                    if ($db->inTransaction()) { $db->rollBack(); }
                    throw $e;
                }
            }
        }

        return $result;
    }

    public static function createHandover(int $companyId, int $agentId, string $amount, int $userId, ?string $idempotencyKey = null): int
    {
        $db = Database::getInstance();
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $dup = $db->prepare('SELECT id FROM agent_cash_handovers WHERE company_id = ? AND idempotency_key = ? LIMIT 1');
            $dup->execute([$companyId, $idempotencyKey]);
            if ($existing = $dup->fetchColumn()) {
                return (int)$existing;
            }
        }
        if (bccomp($amount, '0', 2) <= 0) {
            throw new \RuntimeException('Сумма сдачи должна быть больше 0.');
        }
        $balance = AgentCash::balance($companyId, $agentId);
        if (bccomp($amount, $balance, 2) > 0) {
            throw new \RuntimeException('Сумма сдачи превышает остаток кассы агента.');
        }

        $db->beginTransaction();
        try {
            $docNumber = AgentCashHandover::reserveDocNumber($db, $companyId);
            $db->prepare(
                'INSERT INTO agent_cash_handovers (company_id, agent_id, doc_number, amount, status, idempotency_key, created_by)
                 VALUES (?, ?, ?, ?, \'pending\', ?, ?)'
            )->execute([$companyId, $agentId, $docNumber, $amount, $idempotencyKey ?: null, $userId]);
            $id = (int)$db->lastInsertId();
            $db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }
    }

    /** Owner confirms receipt of the physical cash — the only point the agent's balance actually drops. */
    public static function confirmHandover(int $companyId, int $handoverId, int $userId): array
    {
        $db = Database::getInstance();
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT * FROM agent_cash_handovers WHERE id = ? AND company_id = ? FOR UPDATE');
            $lock->execute([$handoverId, $companyId]);
            $handover = $lock->fetch();
            if (!$handover) {
                throw new \RuntimeException('Документ сдачи не найден.');
            }
            if ($handover['status'] !== 'pending') {
                $db->commit();
                return $handover;
            }

            AgentCash::applyDelta(
                $db, $companyId, (int)$handover['agent_id'], bcmul((string)$handover['amount'], '-1', 2),
                'handover_out', $userId, 'agent_cash_handover', $handoverId
            );

            // PHASE 10.1: the same confirmed amount lands in company cash, in the same transaction.
            FinanceService::creditHandover($db, $companyId, (string)$handover['amount'], $userId, $handoverId);

            $db->prepare("UPDATE agent_cash_handovers SET status = 'confirmed', confirmed_by = ?, confirmed_at = NOW() WHERE id = ?")
                ->execute([$userId, $handoverId]);

            $db->commit();
            $handover['status'] = 'confirmed';
            return $handover;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            throw $e;
        }
    }
}
