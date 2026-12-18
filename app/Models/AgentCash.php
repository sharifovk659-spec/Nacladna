<?php

namespace App\Models;

use App\Core\Database;

class AgentCash
{
    public static function balance(int $companyId, int $agentId): string
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT balance FROM agent_cash WHERE company_id = ? AND agent_id = ? LIMIT 1');
        $st->execute([$companyId, $agentId]);
        $v = $st->fetchColumn();
        return $v === false ? '0.00' : (string)$v;
    }

    /** All agents' cash balances for a company (owner monitoring view). */
    public static function listForCompany(int $companyId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT ac.agent_id, ac.balance, cu.display_name AS agent_name
             FROM agent_cash ac
             JOIN company_users cu ON cu.id = ac.agent_id
             WHERE ac.company_id = ? AND ac.balance > 0
             ORDER BY cu.display_name'
        );
        $st->execute([$companyId]);
        return $st->fetchAll();
    }

    /** Sum of absolute amounts for one movement type within an optional date range (for period reports). */
    public static function sumByType(int $companyId, int $agentId, string $movementType, ?string $from = null, ?string $to = null): string
    {
        $db = Database::getInstance();
        $params = [$companyId, $agentId, $movementType];
        $dateSql = '';
        if ($from !== null) { $dateSql .= ' AND created_at >= ?'; $params[] = $from . ' 00:00:00'; }
        if ($to !== null) { $dateSql .= ' AND created_at <= ?'; $params[] = $to . ' 23:59:59'; }
        $st = $db->prepare(
            "SELECT COALESCE(SUM(ABS(amount_signed)), 0) FROM agent_cash_movements
             WHERE company_id = ? AND agent_id = ? AND movement_type = ?{$dateSql}"
        );
        $st->execute($params);
        return (string)$st->fetchColumn();
    }

    public static function movements(int $companyId, int $agentId, int $limit = 50): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT * FROM agent_cash_movements WHERE company_id = ? AND agent_id = ? ORDER BY id DESC LIMIT ?'
        );
        $st->bindValue(1, $companyId, \PDO::PARAM_INT);
        $st->bindValue(2, $agentId, \PDO::PARAM_INT);
        $st->bindValue(3, $limit, \PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    /**
     * Row-lock + apply a signed delta to one agent's cash balance and append
     * an immutable movement row. Refuses to go negative. Must run inside the
     * caller's own transaction.
     */
    public static function applyDelta(
        \PDO $db,
        int $companyId,
        int $agentId,
        string $amountSigned,
        string $movementType,
        int $userId,
        ?string $refType = null,
        ?int $refId = null,
        ?string $idempotencyKey = null
    ): string {
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $dup = $db->prepare(
                'SELECT balance_after FROM agent_cash_movements WHERE company_id = ? AND agent_id = ? AND idempotency_key = ? LIMIT 1'
            );
            $dup->execute([$companyId, $agentId, $idempotencyKey]);
            if (($existing = $dup->fetchColumn()) !== false) {
                return (string)$existing;
            }
        }

        $db->prepare(
            'INSERT INTO agent_cash (company_id, agent_id, balance) VALUES (?, ?, 0)
             ON DUPLICATE KEY UPDATE balance = balance'
        )->execute([$companyId, $agentId]);

        $lock = $db->prepare('SELECT balance FROM agent_cash WHERE company_id = ? AND agent_id = ? LIMIT 1 FOR UPDATE');
        $lock->execute([$companyId, $agentId]);
        $current = (string)$lock->fetchColumn();
        $new = bcadd($current, $amountSigned, 2);
        if (bccomp($new, '0', 2) < 0) {
            throw new \RuntimeException('Недостаточно денег у агента для этой операции.');
        }

        $db->prepare('UPDATE agent_cash SET balance = ?, updated_at = NOW() WHERE company_id = ? AND agent_id = ?')
            ->execute([$new, $companyId, $agentId]);

        $db->prepare(
            'INSERT INTO agent_cash_movements
             (company_id, agent_id, movement_type, amount_signed, balance_after, reference_type, reference_id, idempotency_key, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$companyId, $agentId, $movementType, $amountSigned, $new, $refType, $refId, $idempotencyKey ?: null, $userId]);

        return $new;
    }
}
