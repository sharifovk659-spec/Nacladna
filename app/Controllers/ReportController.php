<?php

namespace App\Controllers;

use App\Core\Response;
use App\Middleware\CompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Services\PdfService;
use App\Services\ReportService;

/**
 * Phase 07.5 — Sales / Returns / Debt / Advance reports + per-client
 * reconciliation (акт сверки). Read-only: no SubscriptionMiddleware write
 * gate needed (reports.view is enough even on a frozen subscription).
 */
class ReportController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('reports.view');
        $companyId = CompanyMiddleware::companyId();

        $filters = [
            'date_from' => $_GET['date_from'] ?? '',
            'date_to'   => $_GET['date_to'] ?? '',
            'client_id' => $_GET['client_id'] ?? '',
            'status'    => $_GET['status'] ?? '',
        ];

        $sales   = ReportService::salesReport($companyId, $filters);
        $returns = ReportService::returnsReport($companyId, $filters);
        $debts   = ReportService::debtReport($companyId, $filters);
        $advances = ReportService::advanceReport($companyId, $filters);
        // Phase 08.4: cost/profit figures are RBAC-gated separately from the
        // general reports.view — a role without reports.profit.view gets no
        // profit data at all, not just a hidden tab (defense in depth).
        $canViewProfit = PermissionMiddleware::can('reports.profit.view');
        $profit = $canViewProfit ? ReportService::profitReport($companyId, $filters) : null;

        $db = \App\Core\Database::getInstance();
        $clients = $db->prepare("SELECT id, name FROM clients WHERE company_id = ? AND status = 'active' ORDER BY name ASC");
        $clients->execute([$companyId]);
        $clients = $clients->fetchAll();

        $pageTitle = 'Отчёты';
        ob_start();
        require ROOT_DIR . '/views/reports/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function apiSummary(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('reports.view');
        $companyId = CompanyMiddleware::companyId();

        $filters = [
            'date_from' => $_GET['date_from'] ?? '',
            'date_to'   => $_GET['date_to'] ?? '',
            'client_id' => $_GET['client_id'] ?? '',
            'status'    => $_GET['status'] ?? '',
        ];

        $data = [
            'sales'    => ReportService::salesReport($companyId, $filters),
            'returns'  => ReportService::returnsReport($companyId, $filters),
            'debts'    => ReportService::debtReport($companyId, $filters),
            'advances' => ReportService::advanceReport($companyId, $filters),
        ];
        if (PermissionMiddleware::can('reports.profit.view')) {
            $data['profit'] = ReportService::profitReport($companyId, $filters);
        }
        Response::json($data);
    }

    public function apiReconciliation(string $clientId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('reports.view');
        $companyId = CompanyMiddleware::companyId();

        try {
            $r = ReportService::reconciliation($companyId, (int)$clientId, $_GET['date_from'] ?? null, $_GET['date_to'] ?? null);
            Response::json($r);
        } catch (\Throwable $e) {
            Response::json(['error' => 'CLIENT_NOT_FOUND'], 404);
        }
    }

    public function pdfReconciliation(string $clientId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('reports.view');
        $companyId = CompanyMiddleware::companyId();

        try {
            $r = ReportService::reconciliation($companyId, (int)$clientId, $_GET['date_from'] ?? null, $_GET['date_to'] ?? null);
        } catch (\Throwable $e) {
            http_response_code(404);
            echo 'Клиент не найден.';
            return;
        }
        $db = \App\Core\Database::getInstance();
        $companySt = $db->prepare('SELECT * FROM companies WHERE id = ? LIMIT 1');
        $companySt->execute([$companyId]);
        $company = $companySt->fetch() ?: [];

        (new PdfService())->generateReconciliation($r, $company);
    }
}
