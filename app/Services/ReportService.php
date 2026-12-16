<?php

namespace App\Services;

use App\Core\Database;

/**
 * Phase 07.5 — Sales, Debt & Advance reports + per-client reconciliation
 * (акт сверки).
 *
 * Cash-accounting rule, enforced everywhere in this file:
 *   cash_in       = Σ payments.amount  WHERE source NOT IN ('return_credit','advance_use','reversal','cash_refund')
 *   cash_out      = Σ ABS(amount)      WHERE source IN ('reversal','cash_refund') AND amount < 0
 *   return_credit = Σ payments.amount  WHERE source = 'return_credit'   (ledger adjustment, not cash)
 *   advance_use   = Σ payments.amount  WHERE source = 'advance_use'     (ledger adjustment, not cash)
 *   net_cash      = cash_in - cash_out
 * No bucket is counted twice: every `payments` row has exactly one `source`,
 * so the five sums above partition the table (reversal/cash_refund rows are
 * negative-amount and counted once, in cash_out, not in cash_in).
 */
class ReportService
{
    /**
     * Sales & cash report for a date range, optional client, optional invoice status.
     */
    public static function salesReport(int $companyId, array $filters): array
    {
        $db = Database::getInstance();
        $from = self::dateOrNull($filters['date_from'] ?? null) ?? date('Y-m-d', strtotime('-30 days'));
        $to   = self::dateOrNull($filters['date_to']   ?? null) ?? date('Y-m-d');
        $clientId = (int)($filters['client_id'] ?? 0);
        $status   = (string)($filters['status'] ?? '');

        $where = "i.company_id = ? AND i.deleted_at IS NULL AND i.invoice_date BETWEEN ? AND ?";
        $params = [$companyId, $from, $to];
        if ($clientId > 0) { $where .= " AND i.client_id = ?"; $params[] = $clientId; }
        if ($status !== '' && in_array($status, ['draft','unpaid','partial','paid','returned','cancelled'], true)) {
            $where .= " AND i.status = ?"; $params[] = $status;
        } else {
            $where .= " AND i.status != 'cancelled'";
        }

        $invSt = $db->prepare(
            "SELECT i.id, i.invoice_number, i.invoice_date, i.client_id, c.name AS client_name,
                    i.total, i.paid_amount, i.debt_amount, i.status
             FROM invoices i LEFT JOIN clients c ON c.id = i.client_id
             WHERE {$where}
             ORDER BY i.invoice_date DESC, i.id DESC"
        );
        $invSt->execute($params);
        $invoices = $invSt->fetchAll();
        $invoiceIds = array_map(static fn($r) => (int)$r['id'], $invoices);

        $totals = [
            'invoice_count' => count($invoices),
            'total_sales'   => '0.00',
            'total_debt'    => '0.00',
            'cash_in'       => '0.00',
            'cash_out'      => '0.00',
            'net_cash'      => '0.00',
            'return_credit' => '0.00',
            'advance_use'   => '0.00',
        ];
        foreach ($invoices as $r) {
            $totals['total_sales'] = bcadd($totals['total_sales'], self::dec($r['total']), 2);
            $totals['total_debt']  = bcadd($totals['total_debt'], self::dec($r['debt_amount']), 2);
        }

        if ($invoiceIds) {
            $in = implode(',', array_fill(0, count($invoiceIds), '?'));
            $payWhere = "p.company_id = ? AND p.invoice_id IN ({$in})";
            $payParams = array_merge([$companyId], $invoiceIds);

            $buckets = $db->prepare(
                "SELECT
                   COALESCE(SUM(CASE WHEN p.source NOT IN ('return_credit','advance_use','reversal','cash_refund') THEN p.amount ELSE 0 END), 0) AS cash_in,
                   COALESCE(SUM(CASE WHEN p.source IN ('reversal','cash_refund') AND p.amount < 0 THEN -p.amount ELSE 0 END), 0) AS cash_out,
                   COALESCE(SUM(CASE WHEN p.source = 'return_credit' THEN p.amount ELSE 0 END), 0) AS return_credit,
                   COALESCE(SUM(CASE WHEN p.source = 'advance_use' THEN p.amount ELSE 0 END), 0) AS advance_use
                 FROM payments p WHERE {$payWhere}"
            );
            $buckets->execute($payParams);
            $b = $buckets->fetch() ?: [];
            $totals['cash_in']       = self::dec($b['cash_in'] ?? 0);
            $totals['cash_out']      = self::dec($b['cash_out'] ?? 0);
            $totals['return_credit'] = self::dec($b['return_credit'] ?? 0);
            $totals['advance_use']   = self::dec($b['advance_use'] ?? 0);
            $totals['net_cash']      = bcsub($totals['cash_in'], $totals['cash_out'], 2);
        }

        return ['from' => $from, 'to' => $to, 'invoices' => $invoices, 'totals' => $totals];
    }

    /** Returns report — list + credit total, scoped by date/client. */
    public static function returnsReport(int $companyId, array $filters): array
    {
        $db = Database::getInstance();
        $from = self::dateOrNull($filters['date_from'] ?? null) ?? date('Y-m-d', strtotime('-30 days'));
        $to   = self::dateOrNull($filters['date_to']   ?? null) ?? date('Y-m-d');
        $clientId = (int)($filters['client_id'] ?? 0);

        $where = "r.company_id = ? AND r.return_date BETWEEN ? AND ? AND r.status != 'cancelled'";
        $params = [$companyId, $from, $to];
        if ($clientId > 0) { $where .= " AND i.client_id = ?"; $params[] = $clientId; }

        $st = $db->prepare(
            "SELECT r.id, r.return_number, r.return_date, r.total_credit, r.source_invoice_id,
                    i.invoice_number, i.client_id, c.name AS client_name
             FROM returns r
             JOIN invoices i ON i.id = r.source_invoice_id
             LEFT JOIN clients c ON c.id = i.client_id
             WHERE {$where}
             ORDER BY r.return_date DESC, r.id DESC"
        );
        $st->execute($params);
        $rows = $st->fetchAll();
        $total = '0.00';
        foreach ($rows as $r) { $total = bcadd($total, self::dec($r['total_credit']), 2); }
        return ['from' => $from, 'to' => $to, 'returns' => $rows, 'total_credit' => $total];
    }

    /** Debt report — reuses the same open-debt aggregation as /debts, filterable by client. */
    public static function debtReport(int $companyId, array $filters): array
    {
        $db = Database::getInstance();
        $clientId = (int)($filters['client_id'] ?? 0);
        $where = "c.company_id = ? AND c.status = 'active'";
        $params = [$companyId];
        if ($clientId > 0) { $where .= " AND c.id = ?"; $params[] = $clientId; }

        $st = $db->prepare(
            "SELECT c.id AS client_id, c.name, c.phone,
                    COALESCE(SUM(i.debt_amount), 0) + c.opening_debt AS total_debt
             FROM clients c
             LEFT JOIN invoices i ON i.client_id = c.id AND i.deleted_at IS NULL
                AND i.status IN ('unpaid','partial') AND i.debt_amount > 0
             WHERE {$where}
             GROUP BY c.id
             HAVING total_debt > 0
             ORDER BY total_debt DESC"
        );
        $st->execute($params);
        $rows = $st->fetchAll();
        $total = '0.00';
        foreach ($rows as $r) { $total = bcadd($total, self::dec($r['total_debt']), 2); }
        return ['debtors' => $rows, 'total_debt' => $total];
    }

    /** Advance report — all advance rows, filterable by client/status. */
    public static function advanceReport(int $companyId, array $filters): array
    {
        $db = Database::getInstance();
        $clientId = (int)($filters['client_id'] ?? 0);
        $status   = (string)($filters['status'] ?? '');
        $where = "a.company_id = ?";
        $params = [$companyId];
        if ($clientId > 0) { $where .= " AND a.client_id = ?"; $params[] = $clientId; }
        if (in_array($status, ['active','exhausted','refunded','reversed'], true)) {
            $where .= " AND a.status = ?"; $params[] = $status;
        }
        $st = $db->prepare(
            "SELECT a.*, c.name AS client_name
             FROM client_advances a LEFT JOIN clients c ON c.id = a.client_id
             WHERE {$where} ORDER BY a.id DESC"
        );
        $st->execute($params);
        $rows = $st->fetchAll();
        $totalRemaining = '0.00';
        foreach ($rows as $r) {
            if ($r['status'] === 'active') { $totalRemaining = bcadd($totalRemaining, self::dec($r['remaining']), 2); }
        }
        return ['advances' => $rows, 'total_remaining_active' => $totalRemaining];
    }

    /**
     * Phase 08.4 — gross profit report (G02 "Отчёт по прибыли").
     * net_sales = Σ invoice.total (qualifying invoices) − Σ return_items.line_credit (qualifying returns);
     * net_cogs  = Σ invoice_items.qty×cost_price − Σ return_items.qty×cost_price.
     * ASSUMED (see PROJECT-STATUS.md): if ANY line of an invoice/return has an
     * unknown cost_price (product never priced via a WAC-bearing purchase),
     * that WHOLE document is excluded from the profit totals and counted in
     * `excluded_sales`/`excluded_count` instead — never treated as cost=0.
     * This is a stricter, safer simplification than per-line proration.
     */
    public static function profitReport(int $companyId, array $filters): array
    {
        $db = Database::getInstance();
        $from = self::dateOrNull($filters['date_from'] ?? null) ?? date('Y-m-d', strtotime('-30 days'));
        $to   = self::dateOrNull($filters['date_to']   ?? null) ?? date('Y-m-d');
        $clientId = (int)($filters['client_id'] ?? 0);

        $where = "i.company_id = ? AND i.deleted_at IS NULL AND i.invoice_date BETWEEN ? AND ? AND i.status NOT IN ('draft','cancelled')";
        $params = [$companyId, $from, $to];
        if ($clientId > 0) { $where .= " AND i.client_id = ?"; $params[] = $clientId; }

        $invSt = $db->prepare(
            "SELECT i.id, i.total,
                    SUM(CASE WHEN ii.product_id IS NOT NULL AND ii.cost_price IS NULL THEN 1 ELSE 0 END) AS unknown_lines,
                    COALESCE(SUM(ii.quantity * ii.cost_price), 0) AS item_cogs
             FROM invoices i
             JOIN invoice_items ii ON ii.invoice_id = i.id
             WHERE {$where}
             GROUP BY i.id, i.total"
        );
        $invSt->execute($params);

        $netSales = '0.00'; $netCogs = '0.00'; $excludedSales = '0.00'; $excludedCount = 0;
        foreach ($invSt->fetchAll() as $r) {
            if ((int)$r['unknown_lines'] > 0) {
                $excludedSales = bcadd($excludedSales, self::dec($r['total']), 2);
                $excludedCount++;
                continue;
            }
            $netSales = bcadd($netSales, self::dec($r['total']), 2);
            $netCogs  = bcadd($netCogs, self::dec($r['item_cogs']), 2);
        }

        $retWhere = "r.company_id = ? AND r.return_date BETWEEN ? AND ? AND r.status != 'cancelled'";
        $retParams = [$companyId, $from, $to];
        if ($clientId > 0) { $retWhere .= " AND i.client_id = ?"; $retParams[] = $clientId; }

        $retSt = $db->prepare(
            "SELECT r.id, r.total_credit,
                    SUM(CASE WHEN ri.product_id IS NOT NULL AND ri.cost_price IS NULL THEN 1 ELSE 0 END) AS unknown_lines,
                    COALESCE(SUM(ri.quantity * ri.cost_price), 0) AS item_cogs
             FROM returns r
             JOIN invoices i ON i.id = r.source_invoice_id
             JOIN return_items ri ON ri.return_id = r.id
             WHERE {$retWhere}
             GROUP BY r.id, r.total_credit"
        );
        $retSt->execute($retParams);
        foreach ($retSt->fetchAll() as $r) {
            if ((int)$r['unknown_lines'] > 0) {
                $excludedSales = bcsub($excludedSales, self::dec($r['total_credit']), 2);
                $excludedCount++;
                continue;
            }
            $netSales = bcsub($netSales, self::dec($r['total_credit']), 2);
            $netCogs  = bcsub($netCogs, self::dec($r['item_cogs']), 2);
        }

        $grossProfit = bcsub($netSales, $netCogs, 2);
        $marginPct = bccomp($netSales, '0', 2) > 0 ? round((float)bcdiv($grossProfit, $netSales, 6) * 100, 1) : 0.0;

        return [
            'from' => $from, 'to' => $to,
            'net_sales'      => $netSales,
            'net_cogs'       => $netCogs,
            'gross_profit'   => $grossProfit,
            'gross_margin_pct' => $marginPct,
            'excluded_sales' => $excludedSales,
            'excluded_count' => $excludedCount,
            'has_unknown_cost' => $excludedCount > 0,
        ];
    }

    /**
     * Акт сверки — chronological ledger for one client: opening balance,
     * every sale (+debt), every real payment (-debt), every return credit
     * (-debt, no cash), every advance_use (-debt, no cash), every cash
     * refund (cash out, no debt effect). Running balance per row + closing.
     */
    public static function reconciliation(int $companyId, int $clientId, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $db = Database::getInstance();
        $from = self::dateOrNull($dateFrom) ?? '1970-01-01';
        $to   = self::dateOrNull($dateTo)   ?? date('Y-m-d');

        $client = $db->prepare("SELECT * FROM clients WHERE id = ? AND company_id = ? LIMIT 1");
        $client->execute([$clientId, $companyId]);
        $client = $client->fetch();
        if (!$client) {
            throw new \RuntimeException('Client not found');
        }

        // Opening balance = client.opening_debt + debt from invoices dated before $from
        // (approximated via Σ(total) - Σ(cash+adjustments) for invoices strictly before range).
        $openingSt = $db->prepare(
            "SELECT COALESCE(SUM(i.total), 0) AS total, COALESCE(SUM(i.paid_amount), 0) AS paid
             FROM invoices i WHERE i.company_id = ? AND i.client_id = ? AND i.deleted_at IS NULL
               AND i.status != 'cancelled' AND i.invoice_date < ?"
        );
        $openingSt->execute([$companyId, $clientId, $from]);
        $o = $openingSt->fetch() ?: ['total' => 0, 'paid' => 0];
        $openingBalance = bcadd((string)$client['opening_debt'], bcsub(self::dec($o['total']), self::dec($o['paid']), 2), 2);

        // Sales rows in range.
        $salesSt = $db->prepare(
            "SELECT id, invoice_number, invoice_date AS doc_date, total AS amount
             FROM invoices WHERE company_id = ? AND client_id = ? AND deleted_at IS NULL
               AND status != 'cancelled' AND invoice_date BETWEEN ? AND ?"
        );
        $salesSt->execute([$companyId, $clientId, $from, $to]);
        $entries = [];
        foreach ($salesSt->fetchAll() as $r) {
            $entries[] = [
                'date' => $r['doc_date'], 'type' => 'sale', 'doc' => $r['invoice_number'],
                'debit' => self::dec($r['amount']), 'credit' => '0.00',
                'sort' => strtotime($r['doc_date']) . '0',
            ];
        }

        // Payments (real cash), return_credit, advance_use, cash_refund — all tied to this client's invoices.
        $paySt = $db->prepare(
            "SELECT p.id, p.created_at, p.amount, p.source, i.invoice_number,
                    cr.refund_number
             FROM payments p
             JOIN invoices i ON i.id = p.invoice_id
             LEFT JOIN cash_refunds cr ON cr.id = p.cash_refund_id
             WHERE p.company_id = ? AND p.client_id = ? AND DATE(p.created_at) BETWEEN ? AND ?
             ORDER BY p.created_at ASC"
        );
        $paySt->execute([$companyId, $clientId, $from, $to]);
        foreach ($paySt->fetchAll() as $r) {
            $amt = self::dec($r['amount']);
            $label = match ($r['source']) {
                'return_credit' => 'Возврат (кредит)',
                'advance_use'   => 'Оплата авансом',
                'cash_refund'   => 'Возврат наличными' . ($r['refund_number'] ? ' ' . $r['refund_number'] : ''),
                'reversal'      => 'Сторнирование платежа',
                default         => 'Оплата',
            };
            // cash_refund does NOT reduce invoice debt (it is a post-zero-debt payout); everything else does.
            $credit = $r['source'] === 'cash_refund' ? '0.00' : $amt;
            $entries[] = [
                'date' => date('Y-m-d', strtotime($r['created_at'])), 'type' => $label, 'doc' => $r['invoice_number'],
                'debit' => '0.00', 'credit' => $credit,
                'sort' => strtotime($r['created_at']) . '1',
            ];
        }

        usort($entries, static fn($a, $b) => $a['sort'] <=> $b['sort']);

        $running = $openingBalance;
        foreach ($entries as &$e) {
            $running = bcadd(bcsub($running, $e['credit'], 2), $e['debit'], 2);
            $e['balance'] = $running;
            unset($e['sort']);
        }
        unset($e);

        return [
            'client' => ['id' => (int)$client['id'], 'name' => $client['name'], 'phone' => $client['phone']],
            'from' => $from, 'to' => $to,
            'opening_balance' => $openingBalance,
            'entries' => $entries,
            'closing_balance' => $running,
        ];
    }

    private static function dateOrNull(?string $v): ?string
    {
        if (!$v) { return null; }
        $dt = \DateTime::createFromFormat('Y-m-d', $v);
        return ($dt && $dt->format('Y-m-d') === $v) ? $v : null;
    }

    private static function dec(mixed $v, int $scale = 2): string
    {
        if (is_string($v)) {
            $v = trim(str_replace([' ', ','], ['', '.'], $v));
            if ($v === '' || !preg_match('/^-?\d+(\.\d+)?$/', $v)) { return number_format(0, $scale, '.', ''); }
            return bcadd($v, '0', $scale);
        }
        return number_format((float)$v, $scale, '.', '');
    }
}
