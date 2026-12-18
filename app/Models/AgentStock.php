<?php

namespace App\Models;

use App\Core\Database;

class AgentStock
{
    /** Balance rows for one agent, joined with product name/unit, zero-stock products excluded. */
    public static function listForAgent(int $agentId, int $companyId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT s.*, p.name AS product_name, p.unit
             FROM agent_stock s
             JOIN products p ON p.id = s.product_id
             WHERE s.agent_id = ? AND s.company_id = ? AND s.quantity > 0
             ORDER BY p.name'
        );
        $st->execute([$agentId, $companyId]);
        return $st->fetchAll();
    }

    /** All agents' balances for a company (owner monitoring view). */
    public static function listForCompany(int $companyId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT s.*, p.name AS product_name, p.unit, cu.id AS agent_id,
                    cu.display_name AS agent_name
             FROM agent_stock s
             JOIN products p ON p.id = s.product_id
             JOIN company_users cu ON cu.id = s.agent_id
             WHERE s.company_id = ? AND s.quantity > 0
             ORDER BY cu.display_name, p.name'
        );
        $st->execute([$companyId]);
        return $st->fetchAll();
    }

    public static function balance(int $companyId, int $agentId, int $productId): string
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT quantity FROM agent_stock WHERE company_id = ? AND agent_id = ? AND product_id = ? LIMIT 1'
        );
        $st->execute([$companyId, $agentId, $productId]);
        $v = $st->fetchColumn();
        return $v === false ? '0.000' : (string)$v;
    }

    public static function movements(int $companyId, int $agentId, int $limit = 50): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT m.*, p.name AS product_name, p.unit
             FROM agent_stock_movements m
             JOIN products p ON p.id = m.product_id
             WHERE m.company_id = ? AND m.agent_id = ?
             ORDER BY m.id DESC
             LIMIT ?'
        );
        $st->bindValue(1, $companyId, \PDO::PARAM_INT);
        $st->bindValue(2, $agentId, \PDO::PARAM_INT);
        $st->bindValue(3, $limit, \PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    /**
     * Row-lock + apply a signed delta to one (agent, product) balance and
     * append an immutable movement row. Refuses to go negative. Must be
     * called inside the caller's own transaction.
     *
     * @throws \RuntimeException on insufficient balance.
     */
    public static function applyDelta(
        \PDO $db,
        int $companyId,
        int $agentId,
        int $productId,
        string $qtySigned,
        string $movementType,
        int $userId,
        ?string $refType = null,
        ?int $refId = null,
        ?string $newAvgCost = null
    ): string {
        $db->prepare(
            'INSERT INTO agent_stock (company_id, agent_id, product_id, quantity) VALUES (?, ?, ?, 0)
             ON DUPLICATE KEY UPDATE quantity = quantity'
        )->execute([$companyId, $agentId, $productId]);

        $lock = $db->prepare(
            'SELECT quantity, avg_cost FROM agent_stock WHERE company_id = ? AND agent_id = ? AND product_id = ? LIMIT 1 FOR UPDATE'
        );
        $lock->execute([$companyId, $agentId, $productId]);
        $row = $lock->fetch();
        $current = (string)($row['quantity'] ?? '0');
        $new = bcadd($current, $qtySigned, 3);
        if (bccomp($new, '0', 3) < 0) {
            throw new \RuntimeException('Недостаточно остатка у агента.');
        }

        if ($newAvgCost !== null) {
            $db->prepare('UPDATE agent_stock SET quantity = ?, avg_cost = ?, updated_at = NOW() WHERE company_id = ? AND agent_id = ? AND product_id = ?')
                ->execute([$new, $newAvgCost, $companyId, $agentId, $productId]);
        } else {
            $db->prepare('UPDATE agent_stock SET quantity = ?, updated_at = NOW() WHERE company_id = ? AND agent_id = ? AND product_id = ?')
                ->execute([$new, $companyId, $agentId, $productId]);
        }

        $db->prepare(
            'INSERT INTO agent_stock_movements
             (company_id, agent_id, product_id, movement_type, qty_signed, balance_after, reference_type, reference_id, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$companyId, $agentId, $productId, $movementType, $qtySigned, $new, $refType, $refId, $userId]);

        return $new;
    }

    public static function currentAvgCost(\PDO $db, int $companyId, int $agentId, int $productId): ?string
    {
        $st = $db->prepare('SELECT avg_cost FROM agent_stock WHERE company_id = ? AND agent_id = ? AND product_id = ? LIMIT 1');
        $st->execute([$companyId, $agentId, $productId]);
        $v = $st->fetchColumn();
        return ($v === false || $v === null) ? null : (string)$v;
    }
}
