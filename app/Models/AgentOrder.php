<?php

namespace App\Models;

use App\Core\Database;

class AgentOrder
{
    public static function listForAgent(int $agentId, int $companyId, int $limit = 30): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT o.*, c.name AS client_name
             FROM agent_orders o
             JOIN clients c ON c.id = o.client_id
             WHERE o.agent_id = ? AND o.company_id = ?
             ORDER BY o.id DESC LIMIT ?'
        );
        $st->bindValue(1, $agentId, \PDO::PARAM_INT);
        $st->bindValue(2, $companyId, \PDO::PARAM_INT);
        $st->bindValue(3, $limit, \PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    public static function listForCompany(int $companyId, int $limit = 100): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT o.*, c.name AS client_name, cu.display_name AS agent_name
             FROM agent_orders o
             JOIN clients c ON c.id = o.client_id
             JOIN company_users cu ON cu.id = o.agent_id
             WHERE o.company_id = ?
             ORDER BY o.id DESC LIMIT ?'
        );
        $st->bindValue(1, $companyId, \PDO::PARAM_INT);
        $st->bindValue(2, $limit, \PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    public static function findForAgent(int $orderId, int $agentId, int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT * FROM agent_orders WHERE id = ? AND agent_id = ? AND company_id = ? LIMIT 1');
        $st->execute([$orderId, $agentId, $companyId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function findForCompany(int $orderId, int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT * FROM agent_orders WHERE id = ? AND company_id = ? LIMIT 1');
        $st->execute([$orderId, $companyId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function items(int $orderId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT i.*, p.name AS live_product_name FROM agent_order_items i
             JOIN products p ON p.id = i.product_id
             WHERE i.order_id = ? ORDER BY i.id'
        );
        $st->execute([$orderId]);
        return $st->fetchAll();
    }

    public static function reserveOrderNumber(\PDO $db, int $companyId): string
    {
        $lock = $db->prepare('SELECT next_agent_order_number FROM companies WHERE id = ? FOR UPDATE');
        $lock->execute([$companyId]);
        $next = (int)$lock->fetchColumn();
        if ($next <= 0) {
            $next = 1;
        }
        $number = 'AO-' . str_pad((string)$next, 6, '0', STR_PAD_LEFT);
        $db->prepare('UPDATE companies SET next_agent_order_number = next_agent_order_number + 1 WHERE id = ?')
            ->execute([$companyId]);
        return $number;
    }
}
