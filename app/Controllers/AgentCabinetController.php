<?php

namespace App\Controllers;

use App\Core\Response;
use App\Helpers\Csrf;
use App\Middleware\CurrentCompanyMiddleware;
use App\Models\AgentClient;
use App\Models\AgentOrder;
use App\Models\AgentRoute;
use App\Models\AgentCash;
use App\Models\AgentCashHandover;
use App\Models\AgentCommission;
use App\Models\AgentStock;
use App\Models\AgentStockTransfer;
use App\Models\CompanyUser;
use App\Models\Invoice;
use App\Models\Product;
use App\Core\Database;
use App\Services\AgentCashService;
use App\Services\AgentOrderService;
use App\Services\AgentReportService;
use App\Services\AgentStockService;

/**
 * PHASE 09.1/09.2 — the agent's own mobile cabinet: identity/status, the
 * clients assigned to this agent, and their route/visit list for the day
 * (AG01/AG02/AG03/AG04 mockups). Order-taking, van-sales, cash collection
 * and returns are later Phase 09 sub-phases and stay out of this cabinet;
 * showing placeholder numbers for them would be fabricated data.
 */
class AgentCabinetController
{
    private function requireAgent(): array
    {
        CurrentCompanyMiddleware::check();
        if (CurrentCompanyMiddleware::role() !== 'sales_agent') {
            Response::redirect('/dashboard');
        }
        $companyId = CurrentCompanyMiddleware::companyId();
        $membership = CompanyUser::findMembershipByUser((int)$_SESSION['user_id'], $companyId);
        if (!$membership) {
            Response::redirect('/dashboard');
        }
        return $membership;
    }

    public function home(): void
    {
        $membership = $this->requireAgent();

        $companyName = $_SESSION['company_name'] ?? '';
        $user = $_SESSION['user'] ?? [];
        $displayName = trim((string)($membership['display_name'] ?? ''))
            ?: trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
        $statusActive = ($membership['status'] ?? 'active') === 'active';
        $joinedAt = $membership['created_at'] ?? null;

        $pageTitle = 'Кабинет агента';
        $hideNav = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/agents/cabinet.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function clients(): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $items = AgentClient::listForAgent((int)$membership['id'], $companyId);

        $pageTitle = 'Мои клиенты';
        $hideNav = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/agents/cab_clients.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function route(): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        $route = AgentRoute::todayForAgent($agentId, $companyId);
        $visits = $route ? AgentRoute::visits((int)$route['id']) : [];

        $pageTitle = 'Маршрут на сегодня';
        $hideNav = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/agents/cab_route.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function visit(string $visitId): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        $visit = AgentRoute::findVisitForAgent((int)$visitId, $agentId, $companyId);
        if (!$visit) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $pageTitle = 'Визит к клиенту';
        $hideNav = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/agents/cab_visit.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function setVisitStatus(string $visitId): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        Csrf::verifyRequest();

        $visit = AgentRoute::findVisitForAgent((int)$visitId, $agentId, $companyId);
        if (!$visit) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $status = (string)($_POST['status'] ?? '');
        if (in_array($status, ['done', 'skipped'], true)) {
            AgentRoute::setVisitStatus((int)$visitId, $status);
            $_SESSION['flash_success'] = $status === 'done' ? 'Визит завершён.' : 'Визит пропущен.';
        }

        Response::redirect('/agent/route');
    }

    // ---- PHASE 09.3: my stock ----

    public function stock(): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];

        $balances = AgentStock::listForAgent($agentId, $companyId);
        $pending = AgentStockTransfer::pendingForAgent($agentId, $companyId);
        $movements = AgentStock::movements($companyId, $agentId, 30);
        $flash = $_SESSION['flash_success'] ?? null;
        $error = $_SESSION['agent_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['agent_error']);

        $pageTitle = 'Товар у меня';
        $hideNav = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/agents/cab_stock.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function confirmHandover(string $transferId): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        Csrf::verifyRequest();

        try {
            AgentStockService::confirmReceipt($companyId, (int)$transferId, $agentId, (int)$_SESSION['user_id']);
            $_SESSION['flash_success'] = 'Получение товара подтверждено.';
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
        }

        Response::redirect('/agent/stock');
    }

    // ---- PHASE 09.4: orders ----

    public function orders(): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        $list = AgentOrder::listForAgent($agentId, $companyId);

        $pageTitle = 'Мои заказы';
        $hideNav = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/agents/cab_orders.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function newOrder(): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        $clients = AgentClient::listForAgent($agentId, $companyId);
        $error = $_SESSION['agent_error'] ?? null;
        unset($_SESSION['agent_error']);

        $pageTitle = 'Новый заказ';
        $hideNav = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/agents/cab_order_new.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function createOrder(): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        Csrf::verifyRequest();

        $clientId = (int)($_POST['client_id'] ?? 0);
        $items = json_decode((string)($_POST['items_json'] ?? '[]'), true) ?: [];
        $idemKey = trim((string)($_POST['idempotency_key'] ?? ''));

        try {
            $orderId = AgentOrderService::createOrder($companyId, $agentId, $clientId, $items, (int)$_SESSION['user_id'], $idemKey ?: null);
            Response::redirect('/agent/orders/' . $orderId);
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
            Response::redirect('/agent/orders/new');
        }
    }

    public function showOrder(string $orderId): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        $order = AgentOrder::findForAgent((int)$orderId, $agentId, $companyId);
        if (!$order) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }
        $items = AgentOrder::items((int)$orderId);
        $balances = [];
        foreach ($items as $it) {
            $balances[(int)$it['product_id']] = AgentStock::balance($companyId, $agentId, (int)$it['product_id']);
        }
        $flash = $_SESSION['flash_success'] ?? null;
        $error = $_SESSION['agent_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['agent_error']);

        $pageTitle = 'Заказ ' . $order['order_number'];
        $hideNav = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/agents/cab_order_show.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function confirmOrder(string $orderId): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        Csrf::verifyRequest();

        try {
            AgentOrderService::confirm((int)$orderId, $agentId, $companyId);
            $_SESSION['flash_success'] = 'Заказ подтверждён.';
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
        }
        Response::redirect('/agent/orders/' . $orderId);
    }

    public function startDeliveryOrder(string $orderId): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        Csrf::verifyRequest();

        try {
            AgentOrderService::startDelivery((int)$orderId, $agentId, $companyId);
            $_SESSION['flash_success'] = 'Доставка начата.';
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
        }
        Response::redirect('/agent/orders/' . $orderId);
    }

    public function deliverOrder(string $orderId): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        Csrf::verifyRequest();

        $delivered = [];
        foreach (($_POST['delivered'] ?? []) as $productId => $qty) {
            $delivered[(int)$productId] = (float)$qty;
        }

        try {
            AgentOrderService::deliver((int)$orderId, $agentId, $companyId, $delivered, (int)$_SESSION['user_id']);
            $_SESSION['flash_success'] = 'Доставка подтверждена, накладная создана.';
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
        }
        Response::redirect('/agent/orders/' . $orderId);
    }

    public function cancelOrder(string $orderId): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        Csrf::verifyRequest();

        try {
            AgentOrderService::cancel((int)$orderId, $agentId, $companyId);
            $_SESSION['flash_success'] = 'Заказ отменён.';
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
        }
        Response::redirect('/agent/orders/' . $orderId);
    }

    // ---- PHASE 09.5+09.6: cash collection, client returns, handover ----

    public function cash(): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];

        $balance = AgentCash::balance($companyId, $agentId);
        $clients = AgentClient::listForAgent($agentId, $companyId);
        $movements = AgentCash::movements($companyId, $agentId, 30);
        $handovers = AgentCashHandover::listForAgent($agentId, $companyId);
        $flash = $_SESSION['flash_success'] ?? null;
        $error = $_SESSION['agent_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['agent_error']);

        $pageTitle = 'Моя касса';
        $hideNav = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/agents/cab_cash.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function collectPayment(): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        Csrf::verifyRequest();

        $clientId = (int)($_POST['client_id'] ?? 0);
        $amount = trim((string)($_POST['amount'] ?? ''));
        $method = trim((string)($_POST['method'] ?? 'cash')) ?: 'cash';
        $idemKey = trim((string)($_POST['idempotency_key'] ?? ''));

        try {
            AgentCashService::collectPayment($companyId, $agentId, $clientId, $amount, $method, (int)$_SESSION['user_id'], $idemKey ?: null);
            $_SESSION['flash_success'] = 'Оплата принята.';
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
        }
        Response::redirect('/agent/cash');
    }

    public function requestHandover(): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        Csrf::verifyRequest();

        $amount = trim((string)($_POST['amount'] ?? ''));
        $idemKey = trim((string)($_POST['idempotency_key'] ?? ''));

        try {
            AgentCashService::createHandover($companyId, $agentId, $amount, (int)$_SESSION['user_id'], $idemKey ?: null);
            $_SESSION['flash_success'] = 'Запрос на сдачу денег создан.';
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
        }
        Response::redirect('/agent/cash');
    }

    public function returnForm(string $orderId): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        $order = AgentOrder::findForAgent((int)$orderId, $agentId, $companyId);
        if (!$order || $order['status'] !== 'delivered' || empty($order['invoice_id'])) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $invoice = Invoice::findForCompany((int)$order['invoice_id'], $companyId);
        $items = Invoice::getItems((int)$order['invoice_id']);

        $db = Database::getInstance();
        $returnedSt = $db->prepare(
            "SELECT ri.source_invoice_item_id, SUM(ri.quantity) AS qty
             FROM return_items ri
             JOIN returns r ON r.id = ri.return_id
             WHERE r.source_invoice_id = ? AND r.status <> 'cancelled'
             GROUP BY ri.source_invoice_item_id"
        );
        $returnedSt->execute([(int)$order['invoice_id']]);
        $returnedByItem = [];
        foreach ($returnedSt->fetchAll() as $row) {
            $returnedByItem[(int)$row['source_invoice_item_id']] = (string)$row['qty'];
        }
        foreach ($items as &$it) {
            $already = $returnedByItem[(int)$it['id']] ?? '0';
            $it['already_returned'] = $already;
            $it['returnable'] = bcsub((string)$it['quantity'], $already, 3);
        }
        unset($it);

        $error = $_SESSION['agent_error'] ?? null;
        unset($_SESSION['agent_error']);

        $pageTitle = 'Возврат товара';
        $hideNav = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/agents/cab_return_new.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function submitReturn(string $orderId): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        Csrf::verifyRequest();

        $order = AgentOrder::findForAgent((int)$orderId, $agentId, $companyId);
        if (!$order || empty($order['invoice_id'])) {
            http_response_code(404);
            require ROOT_DIR . '/views/errors/404.php';
            return;
        }

        $items = [];
        foreach (($_POST['qty'] ?? []) as $invoiceItemId => $qty) {
            $qty = (float)$qty;
            if ($qty > 0) {
                $items[] = ['source_invoice_item_id' => (int)$invoiceItemId, 'quantity' => $qty];
            }
        }
        $idemKey = trim((string)($_POST['idempotency_key'] ?? ''));

        try {
            if (empty($items)) {
                throw new \RuntimeException('Укажите количество для возврата.');
            }
            AgentCashService::createReturn($companyId, $agentId, (int)$order['invoice_id'], $items, (int)$_SESSION['user_id'], $idemKey ?: null);
            $_SESSION['flash_success'] = 'Возврат оформлен.';
            Response::redirect('/agent/orders/' . $orderId);
        } catch (\Throwable $e) {
            $_SESSION['agent_error'] = $e->getMessage();
            Response::redirect('/agent/orders/' . $orderId . '/return');
        }
    }

    // ---- PHASE 09.7+09.8: commission (read-only) + report (read-only) ----

    public function commission(): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];

        $rate = AgentCommission::rate($companyId, $agentId);
        $netSales = AgentCommission::netSales($companyId, $agentId);
        $accrued = AgentCommission::accrued($companyId, $agentId);
        $paid = AgentCommission::paidTotal($companyId, $agentId);
        $outstanding = AgentCommission::outstanding($companyId, $agentId);
        $payouts = AgentCommission::payouts($companyId, $agentId, 30);

        $pageTitle = 'Моя комиссия';
        $hideNav = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/agents/cab_commission.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function report(): void
    {
        $membership = $this->requireAgent();
        $companyId = CurrentCompanyMiddleware::companyId();
        $agentId = (int)$membership['id'];
        $from = trim((string)($_GET['from'] ?? '')) ?: null;
        $to = trim((string)($_GET['to'] ?? '')) ?: null;
        $report = AgentReportService::build($companyId, $agentId, $from, $to);

        $pageTitle = 'Мой отчёт';
        $hideNav = true;
        $hideBottomNav = true;
        ob_start();
        require ROOT_DIR . '/views/agents/cab_report.php';
        $content = ob_get_clean();
        require ROOT_DIR . '/views/layouts/app.php';
    }

    public function searchMyProducts(): void
    {
        $this->requireAgent();
        $q = trim((string)($_GET['q'] ?? ''));
        $companyId = CurrentCompanyMiddleware::companyId();
        Response::json(Product::search($companyId, $q, 20, 0));
    }
}
