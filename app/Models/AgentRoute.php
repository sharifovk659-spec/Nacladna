<?php

namespace App\Models;

use App\Core\Database;

class AgentRoute
{
    public static function listForAgent(int $agentId, int $companyId, int $limit = 20): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT r.*, (SELECT COUNT(*) FROM agent_route_visits v WHERE v.route_id = r.id) AS visits_count,
               (SELECT COUNT(*) FROM agent_route_visits v WHERE v.route_id = r.id AND v.status = \'done\') AS visits_done
             FROM agent_routes r
             WHERE r.agent_id = ? AND r.company_id = ?
             ORDER BY r.route_date DESC
             LIMIT ?'
        );
        $st->bindValue(1, $agentId, \PDO::PARAM_INT);
        $st->bindValue(2, $companyId, \PDO::PARAM_INT);
        $st->bindValue(3, $limit, \PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    public static function findForAgent(int $routeId, int $agentId, int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT * FROM agent_routes WHERE id = ? AND agent_id = ? AND company_id = ? LIMIT 1'
        );
        $st->execute([$routeId, $agentId, $companyId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function findByDateForAgent(string $date, int $agentId, int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT * FROM agent_routes WHERE route_date = ? AND agent_id = ? AND company_id = ? LIMIT 1'
        );
        $st->execute([$date, $agentId, $companyId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function create(int $companyId, int $agentId, string $date, int $createdBy): int
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'INSERT INTO agent_routes (company_id, agent_id, route_date, created_by) VALUES (?, ?, ?, ?)'
        );
        $st->execute([$companyId, $agentId, $date, $createdBy]);
        return (int) $db->lastInsertId();
    }

    public static function visits(int $routeId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT v.*, c.name AS client_name, c.phone AS client_phone, c.address AS client_address
             FROM agent_route_visits v
             INNER JOIN clients c ON c.id = v.client_id
             WHERE v.route_id = ?
             ORDER BY v.visit_order ASC'
        );
        $st->execute([$routeId]);
        return $st->fetchAll();
    }

    public static function addVisit(int $routeId, int $clientId, ?string $plannedTime): int
    {
        $db = Database::getInstance();
        $countSt = $db->prepare('SELECT COUNT(*) FROM agent_route_visits WHERE route_id = ?');
        $countSt->execute([$routeId]);
        $nextOrder = ((int) $countSt->fetchColumn()) + 1;
        $st = $db->prepare(
            'INSERT INTO agent_route_visits (route_id, client_id, visit_order, planned_time) VALUES (?, ?, ?, ?)'
        );
        $st->execute([$routeId, $clientId, $nextOrder, $plannedTime ?: null]);
        return (int) $db->lastInsertId();
    }

    public static function removeVisit(int $visitId, int $routeId): bool
    {
        $db = Database::getInstance();
        $st = $db->prepare('DELETE FROM agent_route_visits WHERE id = ? AND route_id = ?');
        return $st->execute([$visitId, $routeId]);
    }

    public static function findVisitForAgent(int $visitId, int $agentId, int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT v.*, c.name AS client_name, c.phone AS client_phone, c.address AS client_address,
               (c.opening_debt + COALESCE((
                  SELECT SUM(i.debt_amount) FROM invoices i
                  WHERE i.client_id = c.id AND i.company_id = c.company_id
                    AND i.deleted_at IS NULL AND i.status IN (\'unpaid\', \'partial\')
               ), 0)) AS client_debt
             FROM agent_route_visits v
             INNER JOIN agent_routes r ON r.id = v.route_id
             INNER JOIN clients c ON c.id = v.client_id
             WHERE v.id = ? AND r.agent_id = ? AND r.company_id = ?
             LIMIT 1'
        );
        $st->execute([$visitId, $agentId, $companyId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function setVisitStatus(int $visitId, string $status): bool
    {
        $db = Database::getInstance();
        $completedAt = in_array($status, ['done', 'skipped'], true) ? date('Y-m-d H:i:s') : null;
        $st = $db->prepare('UPDATE agent_route_visits SET status = ?, completed_at = ? WHERE id = ?');
        return $st->execute([$status, $completedAt, $visitId]);
    }

    public static function todayForAgent(int $agentId, int $companyId): ?array
    {
        return self::findByDateForAgent(date('Y-m-d'), $agentId, $companyId);
    }
}
