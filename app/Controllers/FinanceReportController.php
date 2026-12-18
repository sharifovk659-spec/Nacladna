<?php

namespace App\Controllers;

use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Services\FinanceReportService as FRS;

class FinanceReportController
{
    public function result(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('reports.profit.view');
        $companyId = CompanyMiddleware::companyId();
        [$from, $to] = FRS::range($_GET);
        $r = FRS::result($companyId, $from, $to);
        if (($_GET['format'] ?? '') === 'csv') {
            FRS::csv("financial-result-{$from}_{$to}.csv", ['Показатель', 'Сумма, с.'], [
                ['Чистые продажи', $r['net_sales']], ['Себестоимость', $r['net_cogs']], ['Валовая прибыль', $r['gross_profit']],
                ['Расходы', $r['expenses']], ['Операционная прибыль', $r['operating_profit']],
            ]);
        }
        $pageTitle = 'Финансовый результат';
        ob_start();
        require ROOT_DIR . '/views/finance/result.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function aging(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('reports.view');
        $a = FRS::aging(CompanyMiddleware::companyId());
        if (($_GET['format'] ?? '') === 'csv') {
            $rows = [];
            foreach ($a['clients'] as $c) { $rows[] = [$c['client_name'], $c['0-30'], $c['31-60'], $c['61-90'], $c['90+'], $c['total']]; }
            FRS::csv('debtors-aging-' . FRS::today() . '.csv', ['Клиент', '0-30', '31-60', '61-90', '90+', 'Итого'], $rows);
        }
        $pageTitle = 'Возраст долгов';
        ob_start();
        require ROOT_DIR . '/views/reports/aging.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function breakdown(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('reports.view');
        $by = in_array($_GET['by'] ?? '', ['channel', 'agent', 'product'], true) ? $_GET['by'] : 'channel';
        [$from, $to] = FRS::range($_GET);
        $b = FRS::breakdown(CompanyMiddleware::companyId(), $by, $from, $to);
        $labels = ['channel' => 'Канал', 'agent' => 'Агент', 'product' => 'Товар'];
        if (($_GET['format'] ?? '') === 'csv') {
            $rows = [];
            foreach ($b['rows'] as $r) { $rows[] = [$r['label'], $r['qty'], $r['amount']]; }
            FRS::csv("sales-by-{$by}-{$from}_{$to}.csv", [$labels[$by], $by === 'product' ? 'Кол-во' : 'Накладных', 'Чистые продажи, с.'], $rows);
        }
        $pageTitle = 'Продажи по разрезам';
        ob_start();
        require ROOT_DIR . '/views/reports/breakdown.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }
}
