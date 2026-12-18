<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Helpers\Validator;
use App\Middleware\CompanyMiddleware;
use App\Middleware\CurrentCompanyMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SubscriptionMiddleware;
use App\Models\AgentCash;
use App\Models\AgentCashHandover;
use App\Models\AgentClient;
use App\Models\AgentCommission;
use App\Models\AgentOrder;
use App\Models\AgentRoute;
use App\Models\AgentStock;
use App\Models\AgentStockTransfer;
use App\Models\Client;
use App\Models\CompanyUser;
use App\Models\EmployeeInvite;
use App\Models\Warehouse;
use App\Services\ActivityLogger;
use App\Services\AgentCashService;
use App\Services\AgentReportService;
use App\Services\AgentStockService;

/**
 * PHASE 09.1 — owner/admin-side agent management (list, invite, card,
 * activate/block). An agent is a company_users row with role='sales_agent',
 * reusing the same Telegram-invite mechanism as Employees. No money, stock,
 * route or settlement data here — that belongs to a later Phase 09 sub-phase.
 */
class AgentController
{
    public function index(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agents.view');

        $companyId = CompanyMiddleware::companyId();
        $agents = CompanyUser::listForCompany($companyId, 'sales_agent');
        $invites = EmployeeInvite::listPendingForCompany($companyId, 'sales_agent');
        $canCreate = PermissionMiddleware::can('agents.create');
        $flash = $_SESSION['flash_success'] ?? null;
        $error = $_SESSION['agent_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['agent_error']);

        $pageTitle = 'Агенты';
        ob_start();
        require ROOT_DIR . '/views/agents/index.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function create(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agents.create');

        $pageTitle = 'Добавить агента';
        $agent = null;
        $mode = 'create';
        ob_start();
        require ROOT_DIR . '/views/agents/form.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function store(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agents.create');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $actorRole = CurrentCompanyMiddleware::role();
        $userId = (int)$_SESSION['user_id'];

        $v = Validator::make($_POST)
            ->required('display_name', 'Имя агента')
            ->maxLen('display_name', 200, 'Имя агента');

        if (!$v->isValid()) {
            $_SESSION['agent_error'] = $v->firstError();
            Response::redirect('/agents/create');
        }

        $name = trim((string)$_POST['display_name']);

        try {
            $invite = EmployeeInvite::create($companyId, $userId, $name, 'sales_agent', $actorRole);
            $base = rtrim($_ENV['APP_URL'] ?? '', '/');
            $link = ($base !== '' ? $base : '') . '/join/' . $invite['token'];
            $_SESSION['flash_success'] = 'Приглашение создано. Отправьте ссылку агенту в Telegram.';
            $_SESSION['agent_invite_link'] = $link;
            ActivityLogger::log('agent_invite_created', $companyId, $userId, 'employee_invite', (int)$invite['id']);
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
            Response::redirect('/agents/create');
        }

        Response::redirect('/agents');
    }

    public function show(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agents.view');

        $companyId = CompanyMiddleware::companyId();
        $agent = $this->findAgent((int)$id, $companyId);

        $pageTitle = 'Карточка агента';
        $canEdit = PermissionMiddleware::can('agents.edit');
        $canBlock = PermissionMiddleware::can('agents.block');
        ob_start();
        require ROOT_DIR . '/views/agents/show.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function edit(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agents.edit');

        $companyId = CompanyMiddleware::companyId();
        $agent = $this->findAgent((int)$id, $companyId);

        $pageTitle = 'Агент';
        $mode = 'edit';
        ob_start();
        require ROOT_DIR . '/views/agents/form.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function update(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agents.edit');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $actorRole = CurrentCompanyMiddleware::role();
        $actorUserId = (int)$_SESSION['user_id'];
        $agentId = (int)$id;

        $this->findAgent($agentId, $companyId);
        $displayName = trim((string)($_POST['display_name'] ?? ''));

        try {
            CompanyUser::updateEmployee($agentId, $companyId, $actorRole, $actorUserId, $displayName, null, null);
            ActivityLogger::log('agent_updated', $companyId, $actorUserId, 'company_user', $agentId);
            $_SESSION['flash_success'] = 'Данные агента сохранены.';
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
        }

        Response::redirect('/agents/' . $agentId . '/edit');
    }

    public function setStatus(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agents.block');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $actorRole = CurrentCompanyMiddleware::role();
        $actorUserId = (int)$_SESSION['user_id'];
        $agentId = (int)$id;
        $this->findAgent($agentId, $companyId);

        $status = (string)($_POST['status'] ?? '');

        try {
            CompanyUser::setStatus($agentId, $companyId, $status, $actorRole);
            ActivityLogger::log($status === 'active' ? 'agent_activated' : 'agent_blocked', $companyId, $actorUserId, 'company_user', $agentId);
            $_SESSION['flash_success'] = $status === 'active' ? 'Агент активирован.' : 'Агент заблокирован.';
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
        }

        Response::redirect('/agents/' . $agentId);
    }

    public function revokeInvite(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agents.edit');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        EmployeeInvite::revoke((int)$id, CompanyMiddleware::companyId());
        $_SESSION['flash_success'] = 'Приглашение отменено.';
        Response::redirect('/agents');
    }

    // ---- PHASE 09.2: clients assigned to the agent ----

    public function clients(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('routes.view');

        $companyId = CompanyMiddleware::companyId();
        $agent = $this->findAgent((int)$id, $companyId);
        $assigned = AgentClient::listForAgent((int)$id, $companyId);
        $canManage = PermissionMiddleware::can('routes.manage');
        $flash = $_SESSION['flash_success'] ?? null;
        unset($_SESSION['flash_success']);

        $pageTitle = 'Клиенты агента';
        ob_start();
        require ROOT_DIR . '/views/agents/clients.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function searchUnassignedClients(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('routes.manage');

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $this->findAgent($agentId, $companyId);
        $q = trim((string)($_GET['q'] ?? ''));

        Response::json(AgentClient::listUnassigned($agentId, $companyId, $q));
    }

    public function assignClient(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('routes.manage');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $this->findAgent($agentId, $companyId);
        $clientId = (int)($_POST['client_id'] ?? 0);
        $client = Client::findForCompany($clientId, $companyId);

        if ($client) {
            AgentClient::assign($companyId, $agentId, $clientId, (int)$_SESSION['user_id']);
            ActivityLogger::log('agent_client_assigned', $companyId, (int)$_SESSION['user_id'], 'company_user', $agentId);
            $_SESSION['flash_success'] = 'Клиент назначен агенту.';
        }

        Response::redirect('/agents/' . $agentId . '/clients');
    }

    public function unassignClient(string $id, string $clientId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('routes.manage');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $this->findAgent($agentId, $companyId);

        AgentClient::unassign($companyId, $agentId, (int)$clientId);
        ActivityLogger::log('agent_client_unassigned', $companyId, (int)$_SESSION['user_id'], 'company_user', $agentId);
        $_SESSION['flash_success'] = 'Клиент откреплён от агента.';
        Response::redirect('/agents/' . $agentId . '/clients');
    }

    // ---- PHASE 09.2: routes ----

    public function routes(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('routes.view');

        $companyId = CompanyMiddleware::companyId();
        $agent = $this->findAgent((int)$id, $companyId);
        $routeList = AgentRoute::listForAgent((int)$id, $companyId);
        $canManage = PermissionMiddleware::can('routes.manage');
        $flash = $_SESSION['flash_success'] ?? null;
        $error = $_SESSION['agent_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['agent_error']);

        $pageTitle = 'Маршруты агента';
        ob_start();
        require ROOT_DIR . '/views/agents/routes.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function createRoute(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('routes.manage');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $this->findAgent($agentId, $companyId);
        $date = trim((string)($_POST['route_date'] ?? ''));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $_SESSION['agent_error'] = 'Укажите корректную дату маршрута.';
            Response::redirect('/agents/' . $agentId . '/routes');
        }

        $existing = AgentRoute::findByDateForAgent($date, $agentId, $companyId);
        $routeId = $existing ? (int)$existing['id'] : AgentRoute::create($companyId, $agentId, $date, (int)$_SESSION['user_id']);
        Response::redirect('/agents/' . $agentId . '/routes/' . $routeId);
    }

    public function showRoute(string $id, string $routeId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('routes.view');

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $agent = $this->findAgent($agentId, $companyId);
        $route = AgentRoute::findForAgent((int)$routeId, $agentId, $companyId);
        if (!$route) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }
        $visits = AgentRoute::visits((int)$routeId);
        $assignedClients = AgentClient::listForAgent($agentId, $companyId);
        $canManage = PermissionMiddleware::can('routes.manage');
        $flash = $_SESSION['flash_success'] ?? null;
        unset($_SESSION['flash_success']);

        $pageTitle = 'Маршрут на ' . $route['route_date'];
        ob_start();
        require ROOT_DIR . '/views/agents/route_show.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function addRouteVisit(string $id, string $routeId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('routes.manage');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $this->findAgent($agentId, $companyId);
        $route = AgentRoute::findForAgent((int)$routeId, $agentId, $companyId);
        if (!$route) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $clientId = (int)($_POST['client_id'] ?? 0);
        if (AgentClient::isAssigned($companyId, $agentId, $clientId)) {
            $time = trim((string)($_POST['planned_time'] ?? ''));
            AgentRoute::addVisit((int)$routeId, $clientId, $time !== '' ? $time : null);
            $_SESSION['flash_success'] = 'Визит добавлен в маршрут.';
        }

        Response::redirect('/agents/' . $agentId . '/routes/' . $routeId);
    }

    public function removeRouteVisit(string $id, string $routeId, string $visitId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('routes.manage');
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $this->findAgent($agentId, $companyId);
        $route = AgentRoute::findForAgent((int)$routeId, $agentId, $companyId);
        if ($route) {
            AgentRoute::removeVisit((int)$visitId, (int)$routeId);
            $_SESSION['flash_success'] = 'Визит удалён из маршрута.';
        }

        Response::redirect('/agents/' . $agentId . '/routes/' . $routeId);
    }

    // ---- PHASE 09.3: stock handover / return ----

    public function stock(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agent_stock.view');

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $agent = $this->findAgent($agentId, $companyId);
        $balances = AgentStock::listForAgent($agentId, $companyId);
        $movements = AgentStock::movements($companyId, $agentId, 50);
        $transfers = AgentStockTransfer::listForAgent($agentId, $companyId);
        $warehouses = Warehouse::allForCompany($companyId);
        $canManage = PermissionMiddleware::can('agent_stock.manage');
        $flash = $_SESSION['flash_success'] ?? null;
        $error = $_SESSION['agent_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['agent_error']);

        $pageTitle = 'Товар у агента';
        ob_start();
        require ROOT_DIR . '/views/agents/stock.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function createHandover(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agent_stock.manage');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $this->findAgent($agentId, $companyId);
        $warehouseId = (int)($_POST['warehouse_id'] ?? 0);
        $items = json_decode((string)($_POST['items_json'] ?? '[]'), true) ?: [];
        $idemKey = trim((string)($_POST['idempotency_key'] ?? ''));

        try {
            AgentStockService::createHandover($companyId, $agentId, $warehouseId, $items, (int)$_SESSION['user_id'], $idemKey ?: null);
            ActivityLogger::log('agent_handover_created', $companyId, (int)$_SESSION['user_id'], 'company_user', $agentId);
            $_SESSION['flash_success'] = 'Документ передачи создан. Ожидает подтверждения агентом.';
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
        }

        Response::redirect('/agents/' . $agentId . '/stock');
    }

    public function createReturn(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agent_stock.manage');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $this->findAgent($agentId, $companyId);
        $warehouseId = (int)($_POST['warehouse_id'] ?? 0);
        $items = json_decode((string)($_POST['items_json'] ?? '[]'), true) ?: [];
        $idemKey = trim((string)($_POST['idempotency_key'] ?? ''));

        try {
            AgentStockService::createReturn($companyId, $agentId, $warehouseId, $items, (int)$_SESSION['user_id'], $idemKey ?: null);
            ActivityLogger::log('agent_return_created', $companyId, (int)$_SESSION['user_id'], 'company_user', $agentId);
            $_SESSION['flash_success'] = 'Возврат товара на склад оформлен.';
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
        }

        Response::redirect('/agents/' . $agentId . '/stock');
    }

    // ---- PHASE 09.4: owner-side monitoring ----

    public function allStock(): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agent_stock.view');

        $companyId = CompanyMiddleware::companyId();
        $balances = AgentStock::listForCompany($companyId);
        $orders = AgentOrder::listForCompany($companyId, 100);
        $cashBalances = AgentCash::listForCompany($companyId);
        $commissions = PermissionMiddleware::can('agent_commission.view') ? AgentCommission::summaryForCompany($companyId) : [];

        $pageTitle = 'Контроль агентов';
        ob_start();
        require ROOT_DIR . '/views/agents/control.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    // ---- PHASE 09.5+09.6: agent cash (collection + handover to owner) ----

    public function cash(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agent_cash.view');

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $agent = $this->findAgent($agentId, $companyId);
        $balance = AgentCash::balance($companyId, $agentId);
        $movements = AgentCash::movements($companyId, $agentId, 50);
        $handovers = AgentCashHandover::listForAgent($agentId, $companyId);
        $canManage = PermissionMiddleware::can('agent_cash.manage');
        $flash = $_SESSION['flash_success'] ?? null;
        $error = $_SESSION['agent_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['agent_error']);

        $pageTitle = 'Касса агента';
        ob_start();
        require ROOT_DIR . '/views/agents/cash.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function confirmCashHandover(string $id, string $handoverId): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agent_cash.manage');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $this->findAgent($agentId, $companyId);

        try {
            AgentCashService::confirmHandover($companyId, (int)$handoverId, (int)$_SESSION['user_id']);
            ActivityLogger::log('agent_cash_handover_confirmed', $companyId, (int)$_SESSION['user_id'], 'company_user', $agentId);
            $_SESSION['flash_success'] = 'Сдача денег подтверждена.';
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
        }

        Response::redirect('/agents/' . $agentId . '/cash');
    }

    // ---- PHASE 09.7: agent commission (flat % of net sales, owner-set rate) ----

    public function commission(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agent_commission.view');

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $agent = $this->findAgent($agentId, $companyId);
        $rate = AgentCommission::rate($companyId, $agentId);
        $netSales = AgentCommission::netSales($companyId, $agentId);
        $accrued = AgentCommission::accrued($companyId, $agentId);
        $paid = AgentCommission::paidTotal($companyId, $agentId);
        $outstanding = AgentCommission::outstanding($companyId, $agentId);
        $payouts = AgentCommission::payouts($companyId, $agentId, 30);
        $canManage = PermissionMiddleware::can('agent_commission.manage');
        $flash = $_SESSION['flash_success'] ?? null;
        $error = $_SESSION['agent_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['agent_error']);

        $pageTitle = 'Комиссия агента';
        ob_start();
        require ROOT_DIR . '/views/agents/commission.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function setCommissionRate(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agent_commission.manage');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $this->findAgent($agentId, $companyId);

        $rateRaw = trim((string)($_POST['commission_rate'] ?? ''));
        $rate = $rateRaw === '' ? null : $rateRaw;
        if ($rate !== null && (!is_numeric($rate) || (float)$rate < 0 || (float)$rate > 100)) {
            $_SESSION['agent_error'] = 'Ставка должна быть числом от 0 до 100.';
        } else {
            AgentCommission::setRate($companyId, $agentId, $rate !== null ? number_format((float)$rate, 2, '.', '') : null);
            ActivityLogger::log('agent_commission_rate_set', $companyId, (int)$_SESSION['user_id'], 'company_user', $agentId);
            $_SESSION['flash_success'] = 'Ставка комиссии обновлена.';
        }

        Response::redirect('/agents/' . $agentId . '/commission');
    }

    public function recordCommissionPayout(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agent_commission.manage');
        SubscriptionMiddleware::requireWrite();
        Csrf::verifyRequest();

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $this->findAgent($agentId, $companyId);

        $amount = trim((string)($_POST['amount'] ?? ''));
        $note = trim((string)($_POST['note'] ?? '')) ?: null;
        $idemKey = trim((string)($_POST['idempotency_key'] ?? ''));

        try {
            AgentCommission::recordPayout($companyId, $agentId, $amount, (int)$_SESSION['user_id'], $note, $idemKey ?: null);
            ActivityLogger::log('agent_commission_payout', $companyId, (int)$_SESSION['user_id'], 'company_user', $agentId);
            $_SESSION['flash_success'] = 'Выплата комиссии записана.';
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
        }

        Response::redirect('/agents/' . $agentId . '/commission');
    }

    // ---- PHASE 09.8: agent report (owner view, period-filtered) ----

    public function report(string $id): void
    {
        CompanyMiddleware::check();
        PermissionMiddleware::require('agent_reports.view');

        $companyId = CompanyMiddleware::companyId();
        $agentId = (int)$id;
        $agent = $this->findAgent($agentId, $companyId);
        $from = trim((string)($_GET['from'] ?? '')) ?: null;
        $to = trim((string)($_GET['to'] ?? '')) ?: null;
        $report = AgentReportService::build($companyId, $agentId, $from, $to);

        $pageTitle = 'Отчёт агента';
        ob_start();
        require ROOT_DIR . '/views/agents/report.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    private function findAgent(int $id, int $companyId): array
    {
        $agent = CompanyUser::findForCompany($id, $companyId);
        if (!$agent || (string)$agent['role'] !== 'sales_agent') {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            exit;
        }
        return $agent;
    }
}
