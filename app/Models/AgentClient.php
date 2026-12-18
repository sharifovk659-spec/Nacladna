<?php

namespace App\Models;

use App\Core\Database;

class AgentClient
{
    public static function listForAgent(int $agentId, int $companyId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT ac.id AS assignment_id, c.id, c.name, c.phone, c.address,
               (c.opening_debt + COALESCE((
                  SELECT SUM(i.debt_amount) FROM invoices i
                  WHERE i.client_id = c.id AND i.company_id = c.company_id
                    AND i.deleted_at IS NULL AND i.status IN (\'unpaid\', \'partial\')
               ), 0)) AS current_debt
             FROM agent_clients ac
             INNER JOIN clients c ON c.id = ac.client_id
             WHERE ac.agent_id = ? AND ac.company_id = ?
             ORDER BY c.name ASC'
        );
        $st->execute([$agentId, $companyId]);
        return $st->fetchAll();
    }

    public static function listUnassigned(int $agentId, int $companyId, string $q = '', int $limit = 20): array
    {
        $db = Database::getInstance();
        $like = '%' . $q . '%';
        $st = $db->prepare(
            'SELECT c.id, c.name, c.phone
             FROM clients c
             WHERE c.company_id = ?
               AND c.status = \'active\'
               AND (? = \'\' OR c.name LIKE ? OR c.phone LIKE ?)
               AND NOT EXISTS (
                 SELECT 1 FROM agent_clients ac
                 WHERE ac.company_id = c.company_id AND ac.client_id = c.id AND ac.agent_id = ?
               )
             ORDER BY c.name ASC
             LIMIT ?'
        );
        $st->bindValue(1, $companyId, \PDO::PARAM_INT);
        $st->bindValue(2, $q, \PDO::PARAM_STR);
        $st->bindValue(3, $like, \PDO::PARAM_STR);
        $st->bindValue(4, $like, \PDO::PARAM_STR);
        $st->bindValue(5, $agentId, \PDO::PARAM_INT);
        $st->bindValue(6, $limit, \PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    public static function assign(int $companyId, int $agentId, int $clientId, int $assignedBy): bool
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'INSERT IGNORE INTO agent_clients (company_id, agent_id, client_id, assigned_by) VALUES (?, ?, ?, ?)'
        );
        return $st->execute([$companyId, $agentId, $clientId, $assignedBy]);
    }

    public static function unassign(int $companyId, int $agentId, int $clientId): bool
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'DELETE FROM agent_clients WHERE company_id = ? AND agent_id = ? AND client_id = ?'
        );
        return $st->execute([$companyId, $agentId, $clientId]);
    }

    public static function isAssigned(int $companyId, int $agentId, int $clientId): bool
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT 1 FROM agent_clients WHERE company_id = ? AND agent_id = ? AND client_id = ? LIMIT 1'
        );
        $st->execute([$companyId, $agentId, $clientId]);
        return (bool) $st->fetchColumn();
    }
}
