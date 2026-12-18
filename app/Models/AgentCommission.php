<?php

namespace App\Models;

use App\Core\Database;

/**
 * PHASE 09.7 — agent commission. The accrued amount is never stored or
 * incremented: it is always recomputed live from real invoices/returns, so
 * there is no ledger row to double-post to. Only the payout (money actually
 * given to the agent outside the agent's own cash balance — commission is
 * never paid from the agent's collected cash, per the task's "не смешивать
 * выручку, прибыль, комиссию и деньги на руках агента") is persisted.
 */
class AgentCommission
{
    public static function rate(int $companyId, int $agentId): ?string
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT commission_rate FROM company_users WHERE id = ? AND company_id = ? LIMIT 1');
        $st->execute([$agentId, $companyId]);
        $v = $st->fetchColumn();
        return $v === false || $v === null ? null : (string)$v;
    }

    public static function setRate(int $companyId, int $agentId, ?string $rate): void
    {
        $db = Database::getInstance();
        $db->prepare('UPDATE company_users SET commission_rate = ? WHERE id = ? AND company_id = ?')
            ->execute([$rate, $agentId, $companyId]);
    }

    /** Gross invoiced (agent_order-sourced, not cancelled) minus returns against those invoices. */
    public static function netSales(int $companyId, int $agentId, ?string $from = null, ?string $to = null): string
    {
        $db = Database::getInstance();
        $params = [$companyId, $agentId];
        $dateSql = '';
        if ($from !== null) { $dateSql .= ' AND i.invoice_date >= ?'; $params[] = $from; }
        if ($to !== null) { $dateSql .= ' AND i.invoice_date <= ?'; $params[] = $to; }
        $grossSt = $db->prepare(
            "SELECT COALESCE(SUM(i.total), 0) FROM invoices i
             JOIN agent_orders o ON o.id = i.source_id AND i.source_type = 'agent_order'
             WHERE i.company_id = ? AND o.agent_id = ? AND i.deleted_at IS NULL AND i.status <> 'cancelled'{$dateSql}"
        );
        $grossSt->execute($params);
        $gross = (string)$grossSt->fetchColumn();

        $params2 = [$companyId, $agentId];
        $dateSql2 = '';
        if ($from !== null) { $dateSql2 .= ' AND r.return_date >= ?'; $params2[] = $from; }
        if ($to !== null) { $dateSql2 .= ' AND r.return_date <= ?'; $params2[] = $to; }
        $retSt = $db->prepare(
            "SELECT COALESCE(SUM(r.total_credit), 0) FROM returns r
             JOIN invoices i ON i.id = r.source_invoice_id
             JOIN agent_orders o ON o.id = i.source_id AND i.source_type = 'agent_order'
             WHERE r.company_id = ? AND o.agent_id = ? AND r.status <> 'cancelled'{$dateSql2}"
        );
        $retSt->execute($params2);
        $returns = (string)$retSt->fetchColumn();

        return bcsub($gross, $returns, 2);
    }

    public static function accrued(int $companyId, int $agentId, ?string $from = null, ?string $to = null): string
    {
        $rate = self::rate($companyId, $agentId);
        if ($rate === null) { return '0.00'; }
        $net = self::netSales($companyId, $agentId, $from, $to);
        if (bccomp($net, '0', 2) <= 0) { return '0.00'; }
        return bcdiv(bcmul($net, $rate, 4), '100', 2);
    }

    public static function paidTotal(int $companyId, int $agentId): string
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT COALESCE(SUM(amount), 0) FROM agent_commission_payouts WHERE company_id = ? AND agent_id = ?');
        $st->execute([$companyId, $agentId]);
        return (string)$st->fetchColumn();
    }

    public static function outstanding(int $companyId, int $agentId): string
    {
        $accrued = self::accrued($companyId, $agentId);
        $paid = self::paidTotal($companyId, $agentId);
        $out = bcsub($accrued, $paid, 2);
        return bccomp($out, '0', 2) < 0 ? '0.00' : $out;
    }

    public static function payouts(int $companyId, int $agentId, int $limit = 30): array
    {
        $db = Database::getInstance();
        $st = $db->prepare('SELECT * FROM agent_commission_payouts WHERE company_id = ? AND agent_id = ? ORDER BY id DESC LIMIT ?');
        $st->bindValue(1, $companyId, \PDO::PARAM_INT);
        $st->bindValue(2, $agentId, \PDO::PARAM_INT);
        $st->bindValue(3, $limit, \PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    public static function recordPayout(int $companyId, int $agentId, string $amount, int $userId, ?string $note = null, ?string $idempotencyKey = null): array
    {
        $db = Database::getInstance();

        // There is no persisted, lockable balance row here (outstanding is a
        // live SUM, not a stored counter), so a named lock closes the race
        // window between the duplicate-key check and the insert — same
        // pattern as AgentCashService::collectPayment().
        $lockName = null;
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $lockName = 'agent_commission_payout:' . $companyId . ':' . $agentId . ':' . $idempotencyKey;
            $gotLock = $db->query('SELECT GET_LOCK(' . $db->quote($lockName) . ', 10)')->fetchColumn();
            if (!$gotLock) {
                throw new \RuntimeException('Повторите попытку — выплата уже обрабатывается.');
            }
        }

        try {
            if ($idempotencyKey !== null && $idempotencyKey !== '') {
                $dup = $db->prepare('SELECT id FROM agent_commission_payouts WHERE company_id = ? AND agent_id = ? AND idempotency_key = ? LIMIT 1');
                $dup->execute([$companyId, $agentId, $idempotencyKey]);
                if ($dup->fetchColumn()) {
                    return ['duplicate' => true];
                }
            }
            if (bccomp($amount, '0', 2) <= 0) {
                throw new \RuntimeException('Сумма выплаты должна быть больше 0.');
            }
            $outstanding = self::outstanding($companyId, $agentId);
            if (bccomp($amount, $outstanding, 2) > 0) {
                throw new \RuntimeException('Сумма выплаты превышает начисленную и ещё не выплаченную комиссию.');
            }
            $db->prepare(
                'INSERT INTO agent_commission_payouts (company_id, agent_id, amount, note, idempotency_key, created_by)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$companyId, $agentId, $amount, $note, $idempotencyKey ?: null, $userId]);
            return ['duplicate' => false, 'id' => (int)$db->lastInsertId()];
        } finally {
            if ($lockName !== null) {
                $db->query('SELECT RELEASE_LOCK(' . $db->quote($lockName) . ')');
            }
        }
    }

    /** Owner-side summary across all agents with a nonzero rate or history — for the control/efficiency view. */
    public static function summaryForCompany(int $companyId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT cu.id AS agent_id, cu.display_name AS agent_name, cu.commission_rate
             FROM company_users cu
             WHERE cu.company_id = ? AND cu.role = 'sales_agent'
             ORDER BY cu.display_name"
        );
        $st->execute([$companyId]);
        $agents = $st->fetchAll();
        $out = [];
        foreach ($agents as $a) {
            $agentId = (int)$a['agent_id'];
            $out[] = [
                'agent_id' => $agentId,
                'agent_name' => $a['agent_name'],
                'commission_rate' => $a['commission_rate'],
                'net_sales' => self::netSales($companyId, $agentId),
                'accrued' => self::accrued($companyId, $agentId),
                'paid' => self::paidTotal($companyId, $agentId),
                'outstanding' => self::outstanding($companyId, $agentId),
            ];
        }
        return $out;
    }
}
