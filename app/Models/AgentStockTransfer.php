<?php

namespace App\Models;

use App\Core\Database;

class AgentStockTransfer
{
    public static function listForAgent(int $agentId, int $companyId, int $limit = 30): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT t.*, w.name AS warehouse_name
             FROM agent_stock_transfers t
             JOIN warehouses w ON w.id = t.warehouse_id
             WHERE t.agent_id = ? AND t.company_id = ?
             ORDER BY t.id DESC LIMIT ?'
        );
        $st->bindValue(1, $agentId, \PDO::PARAM_INT);
        $st->bindValue(2, $companyId, \PDO::PARAM_INT);
        $st->bindValue(3, $limit, \PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    public static function pendingForAgent(int $agentId, int $companyId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT t.*, w.name AS warehouse_name
             FROM agent_stock_transfers t
             JOIN warehouses w ON w.id = t.warehouse_id
             WHERE t.agent_id = ? AND t.company_id = ? AND t.direction = 'handover' AND t.status = 'pending'
             ORDER BY t.id DESC"
        );
        $st->execute([$agentId, $companyId]);
        return $st->fetchAll();
    }

    public static function findForAgent(int $transferId, int $agentId, int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT * FROM agent_stock_transfers WHERE id = ? AND agent_id = ? AND company_id = ? LIMIT 1');
        $st->execute([$transferId, $agentId, $companyId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function findForCompany(int $transferId, int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT * FROM agent_stock_transfers WHERE id = ? AND company_id = ? LIMIT 1');
        $st->execute([$transferId, $companyId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function items(int $transferId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT i.*, p.name AS product_name, p.unit
             FROM agent_stock_transfer_items i
             JOIN products p ON p.id = i.product_id
             WHERE i.transfer_id = ?'
        );
        $st->execute([$transferId]);
        return $st->fetchAll();
    }

    public static function reserveDocNumber(\PDO $db, int $companyId): string
    {
        $lock = $db->prepare('SELECT next_agent_transfer_number FROM companies WHERE id = ? FOR UPDATE');
        $lock->execute([$companyId]);
        $next = (int)$lock->fetchColumn();
        if ($next <= 0) {
            $next = 1;
        }
        $number = 'AT-' . str_pad((string)$next, 6, '0', STR_PAD_LEFT);
        $db->prepare('UPDATE companies SET next_agent_transfer_number = next_agent_transfer_number + 1 WHERE id = ?')
            ->execute([$companyId]);
        return $number;
    }
}
