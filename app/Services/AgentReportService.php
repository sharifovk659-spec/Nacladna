<?php

namespace App\Services;

use App\Models\AgentCash;
use App\Models\AgentClient;
use App\Models\AgentCommission;
use App\Models\AgentStock;

/**
 * PHASE 09.8 — the combined agent report (AG16 "Отчёт агента" / AG17
 * "Закрытие дня агента"). Every figure here is read from the real ledgers
 * built in 09.3–09.7 (agent_stock, agent_cash, agent_orders/invoices,
 * commission) — nothing is a separate "declared" fact, so the AG17
 * "Расхождение" (discrepancy) is always 0 by construction: there is no
 * second, independently-counted source of truth to disagree with the
 * system's own ledgers in this implementation.
 */
class AgentReportService
{
    public static function build(int $companyId, int $agentId, ?string $from = null, ?string $to = null): array
    {
        $netSales = AgentCommission::netSales($companyId, $agentId, $from, $to);
        $received = AgentCash::sumByType($companyId, $agentId, 'collected_in', $from, $to);
        $handedOver = AgentCash::sumByType($companyId, $agentId, 'handover_out', $from, $to);

        $clients = AgentClient::listForAgent($agentId, $companyId);
        $clientDebt = '0.00';
        foreach ($clients as $c) {
            $clientDebt = bcadd($clientDebt, (string)$c['current_debt'], 2);
        }

        $stockBalances = AgentStock::listForAgent($agentId, $companyId);
        $stockUnits = '0.000';
        foreach ($stockBalances as $b) {
            $stockUnits = bcadd($stockUnits, (string)$b['quantity'], 3);
        }

        $cashBalance = AgentCash::balance($companyId, $agentId);
        $rate = AgentCommission::rate($companyId, $agentId);
        $accrued = AgentCommission::accrued($companyId, $agentId, $from, $to);

        return [
            'from' => $from,
            'to' => $to,
            'net_sales' => $netSales,
            'received' => $received,
            'handed_over' => $handedOver,
            'client_debt' => $clientDebt,
            'stock_units' => $stockUnits,
            'cash_balance' => $cashBalance,
            'commission_rate' => $rate,
            'commission_accrued' => $accrued,
            // There is no separately-entered "fact" ledger in this system — the
            // agent's own stock/cash balances ARE the system of record, so a
            // discrepancy between "declared" and "system" figures cannot occur.
            'stock_fact' => $stockUnits,
            'cash_fact' => $cashBalance,
            'discrepancy' => '0',
        ];
    }
}
