<?php

namespace App\Models;

use App\Core\Database;

class AgentCashHandover
{
    public static function listForAgent(int $agentId, int $companyId, int $limit = 30): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            'SELECT * FROM agent_cash_handovers WHERE agent_id = ? AND company_id = ? ORDER BY id DESC LIMIT ?'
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
            "SELECT * FROM agent_cash_handovers WHERE agent_id = ? AND company_id = ? AND status = 'pending' ORDER BY id DESC"
        );
        $st->execute([$agentId, $companyId]);
        return $st->fetchAll();
    }

    public static function findForAgent(int $id, int $agentId, int $companyId): ?array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT * FROM agent_cash_handovers WHERE id = ? AND agent_id = ? AND company_id = ? LIMIT 1');
        $st->execute([$id, $agentId, $companyId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function reserveDocNumber(\PDO $db, int $companyId): string
    {
        $lock = $db->prepare('SELECT next_agent_cash_handover_number FROM companies WHERE id = ? FOR UPDATE');
        $lock->execute([$companyId]);
        $next = (int)$lock->fetchColumn();
        if ($next <= 0) { $next = 1; }
        $number = 'AH-' . str_pad((string)$next, 6, '0', STR_PAD_LEFT);
        $db->prepare('UPDATE companies SET next_agent_cash_handover_number = next_agent_cash_handover_number + 1 WHERE id = ?')
            ->execute([$companyId]);
        return $number;
    }
}
