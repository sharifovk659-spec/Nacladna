<?php

namespace App\Services;

use App\Core\Database;

/** PHASE 10.4 — financial result, debtors aging, sales breakdown. Read-only; reuses ReportService::profitReport. */
class FinanceReportService
{
    public static function today(): string
    {
        return (new \DateTime('now', new \DateTimeZone('Asia/Dushanbe')))->format('Y-m-d');
    }

    public static function range(array $q): array
    {
        $ok = static fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        $to = $ok($q['to'] ?? null) ?? self::today();
        $from = $ok($q['from'] ?? null) ?? (new \DateTime($to))->modify('first day of this month')->format('Y-m-d');
        if ($from > $to) { [$from, $to] = [$to, $from]; }
        return [$from, $to];
    }

    /** K10: net sales − COGS = gross profit; − expenses = operating profit. */
    public static function result(int $companyId, string $from, string $to): array
    {
        $p = ReportService::profitReport($companyId, ['date_from' => $from, 'date_to' => $to]);
        $expenses = FinanceService::expenseTotal($companyId, $from, $to);
        return $p + ['expenses' => $expenses, 'operating_profit' => bcsub($p['gross_profit'], $expenses, 2)];
    }

    /** Open debt grouped by age of the invoice (BUSINESS-LOGIC §2.7: 0-30, 31-60, 61-90, 90+). */
    public static function aging(int $companyId): array
    {
        $db = Database::getInstance();
        $st = $db->prepare(
            "SELECT i.client_id, c.name AS client_name, i.invoice_number, i.invoice_date, i.debt_amount,
                    DATEDIFF(?, i.invoice_date) AS age
             FROM invoices i LEFT JOIN clients c ON c.id = i.client_id
             WHERE i.company_id = ? AND i.deleted_at IS NULL AND i.status IN ('unpaid','partial') AND i.debt_amount > 0
             ORDER BY i.invoice_date ASC, i.id ASC"
        );
        $st->execute([self::today(), $companyId]);
        $buckets = ['0-30' => '0.00', '31-60' => '0.00', '61-90' => '0.00', '90+' => '0.00'];
        $clients = [];
        foreach ($st->fetchAll() as $r) {
            $age = max(0, (int)$r['age']);
            $b = $age <= 30 ? '0-30' : ($age <= 60 ? '31-60' : ($age <= 90 ? '61-90' : '90+'));
            $debt = number_format((float)$r['debt_amount'], 2, '.', '');
            $buckets[$b] = bcadd($buckets[$b], $debt, 2);
            $cid = (int)$r['client_id'];
            $clients[$cid] ??= ['client_id' => $cid, 'client_name' => $r['client_name'] ?? '—', '0-30' => '0.00', '31-60' => '0.00', '61-90' => '0.00', '90+' => '0.00', 'total' => '0.00', 'oldest_days' => 0];
            $clients[$cid][$b] = bcadd($clients[$cid][$b], $debt, 2);
            $clients[$cid]['total'] = bcadd($clients[$cid]['total'], $debt, 2);
            $clients[$cid]['oldest_days'] = max($clients[$cid]['oldest_days'], $age);
        }
        usort($clients, static fn($a, $b) => bccomp($b['total'], $a['total'], 2));
        $total = '0.00';
        foreach ($buckets as $v) { $total = bcadd($total, $v, 2); }
        return ['buckets' => $buckets, 'clients' => $clients, 'total' => $total];
    }

    /**
     * Net sales by channel (office / agent order), by agent, or by product. Channel and agent use
     * confirmed invoice totals minus return credits; product uses line totals (after line discount,
     * before any invoice-level discount) minus returned line credits.
     * @return array{rows:array,total:string}
     */
    public static function breakdown(int $companyId, string $by, string $from, string $to): array
    {
        $db = Database::getInstance();
        $rows = [];
        if ($by === 'product') {
            $sold = $db->prepare(
                "SELECT COALESCE(ii.product_id, 0) AS k, MAX(ii.product_name) AS label, SUM(ii.quantity) AS qty, SUM(ii.line_total) AS amount
                 FROM invoice_items ii JOIN invoices i ON i.id = ii.invoice_id
                 WHERE i.company_id = ? AND i.deleted_at IS NULL AND i.status NOT IN ('draft','cancelled') AND i.invoice_date BETWEEN ? AND ?
                 GROUP BY COALESCE(ii.product_id, 0)"
            );
            $sold->execute([$companyId, $from, $to]);
            foreach ($sold->fetchAll() as $r) { $rows[$r['k']] = ['label' => $r['label'], 'qty' => $r['qty'], 'amount' => $r['amount']]; }
            $ret = $db->prepare(
                "SELECT COALESCE(ri.product_id, 0) AS k, MAX(ri.product_name) AS label, SUM(ri.quantity) AS qty, SUM(ri.line_credit) AS amount
                 FROM return_items ri JOIN returns r ON r.id = ri.return_id
                 WHERE r.company_id = ? AND r.status <> 'cancelled' AND r.return_date BETWEEN ? AND ?
                 GROUP BY COALESCE(ri.product_id, 0)"
            );
            $ret->execute([$companyId, $from, $to]);
            foreach ($ret->fetchAll() as $r) {
                $rows[$r['k']] ??= ['label' => $r['label'], 'qty' => '0', 'amount' => '0'];
                $rows[$r['k']]['qty'] = bcsub((string)$rows[$r['k']]['qty'], (string)$r['qty'], 3);
                $rows[$r['k']]['amount'] = bcsub((string)$rows[$r['k']]['amount'], (string)$r['amount'], 2);
            }
        } else {
            $join = $by === 'agent'
                ? "LEFT JOIN agent_orders ao ON ao.id = i.source_id AND i.source_type = 'agent_order' LEFT JOIN company_users cu ON cu.id = ao.agent_id"
                : '';
            $key = $by === 'agent' ? "COALESCE(cu.id, 0)" : "IF(i.source_type = 'agent_order', 1, 0)";
            $label = $by === 'agent' ? "COALESCE(cu.display_name, 'Без агента (офис)')" : "IF(i.source_type = 'agent_order', 'Через агента', 'Офис')";
            $sql = "SELECT {$key} AS k, MAX({$label}) AS label, COUNT(DISTINCT i.id) AS cnt, SUM(i.total) AS amount FROM invoices i {$join}
                    WHERE i.company_id = ? AND i.deleted_at IS NULL AND i.status NOT IN ('draft','cancelled') AND i.invoice_date BETWEEN ? AND ?
                    GROUP BY {$key}";
            $st = $db->prepare($sql);
            $st->execute([$companyId, $from, $to]);
            foreach ($st->fetchAll() as $r) { $rows[$r['k']] = ['label' => $r['label'], 'qty' => (string)$r['cnt'], 'amount' => $r['amount']]; }
            $sql = "SELECT {$key} AS k, MAX({$label}) AS label, SUM(r.total_credit) AS amount FROM returns r
                    JOIN invoices i ON i.id = r.source_invoice_id {$join}
                    WHERE r.company_id = ? AND r.status <> 'cancelled' AND r.return_date BETWEEN ? AND ?
                    GROUP BY {$key}";
            $st = $db->prepare($sql);
            $st->execute([$companyId, $from, $to]);
            foreach ($st->fetchAll() as $r) {
                $rows[$r['k']] ??= ['label' => $r['label'], 'qty' => '0', 'amount' => '0'];
                $rows[$r['k']]['amount'] = bcsub((string)$rows[$r['k']]['amount'], (string)$r['amount'], 2);
            }
        }
        $out = []; $total = '0.00';
        foreach ($rows as $r) {
            $amount = number_format((float)$r['amount'], 2, '.', '');
            if (bccomp($amount, '0', 2) === 0 && (float)$r['qty'] == 0.0) { continue; }
            $out[] = ['label' => (string)$r['label'], 'qty' => rtrim(rtrim((string)$r['qty'], '0'), '.') ?: '0', 'amount' => $amount];
            $total = bcadd($total, $amount, 2);
        }
        usort($out, static fn($a, $b) => bccomp($b['amount'], $a['amount'], 2));
        return ['rows' => $out, 'total' => $total];
    }

    public static function csv(string $filename, array $header, array $rows): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $f = fopen('php://output', 'w');
        fwrite($f, "\xEF\xBB\xBF");
        $clean = static fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) && !is_numeric($v) ? "'" . $v : $v;
        fputcsv($f, $header, ';');
        foreach ($rows as $r) { fputcsv($f, array_map($clean, $r), ';'); }
        fclose($f);
        exit;
    }
}
