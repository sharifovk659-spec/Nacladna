<?php

use App\Core\Router;
use App\Controllers\HomeController;
use App\Controllers\HealthController;
use App\Controllers\AuthController;
use App\Controllers\OnboardingController;
use App\Controllers\DashboardController;
use App\Controllers\ClientController;
use App\Controllers\ProductController;
use App\Controllers\CategoryController;
use App\Controllers\WarehouseController;
use App\Controllers\SupplierController;
use App\Controllers\PurchaseController;
use App\Controllers\StockController;
use App\Controllers\InventoryController;
use App\Controllers\InvoiceController;
use App\Controllers\DebtController;
use App\Controllers\ReturnController;
use App\Controllers\AdvanceController;
use App\Controllers\CashRefundController;
use App\Controllers\ReportController;
use App\Controllers\SubscriptionController;
use App\Controllers\ProfileController;
use App\Controllers\SettingsController;
use App\Controllers\EmployeeController;
use App\Controllers\AgentController;
use App\Controllers\AgentCabinetController;
use App\Controllers\FinanceController;
use App\Controllers\ExpenseController;
use App\Controllers\FinanceReportController;
use App\Controllers\JoinController;
use App\Controllers\MediaController;
use App\Controllers\Admin\AdminAuthController;
use App\Controllers\Admin\PlatformController;
use App\Controllers\Admin\PlatformOpsController;
use App\Controllers\SupportController;
use App\Controllers\SiteController;
use App\Controllers\TelegramBotController;

/** @var Router $router */

// Health
$router->get('/health', [HealthController::class, 'index']);

// Public company logos (served from app storage; safe HTTPS URL)
$router->get('/media/company-logo/{companyId}', [MediaController::class, 'companyLogo']);

// Public invoice QR view (no auth)
$router->get('/invoice/public/{uuid}', [InvoiceController::class, 'publicShow']);

// Foundation home
$router->get('/', SiteController::isMarketingHost() ? [SiteController::class, 'home'] : [HomeController::class, 'index']);

// Public marketing website (PHASE 14)
foreach (SiteController::PAGES as $page => $path) {
    $router->get($path, [SiteController::class, $page]);
}
$router->get('/features/{slug}', [SiteController::class, 'feature']);
$router->post('/register', [SiteController::class, 'submitRegister']);
$router->post('/recover',  [SiteController::class, 'submitRecover']);
$router->post('/contacts', [SiteController::class, 'submitContacts']);
$router->get('/sitemap.xml', [SiteController::class, 'sitemap']);
$router->get('/robots.txt',  [SiteController::class, 'robots']);

// Mini App entry + Auth
$router->get('/mini-app',         [AuthController::class, 'miniApp']);
$router->get('/auth/login',       [AuthController::class, 'loginPage']);
$router->post('/api/auth/telegram',[AuthController::class, 'telegramLogin']);
$router->post('/auth/telegram',   [AuthController::class, 'telegramLogin']); // legacy alias
$router->get('/auth/status',      [AuthController::class, 'status']);
$router->post('/auth/mock-login', [AuthController::class, 'mockLogin']);
$router->post('/auth/switch-company', [AuthController::class, 'switchCompany']);
$router->post('/logout',          [AuthController::class, 'logout']);
$router->post('/auth/logout',     [AuthController::class, 'logout']); // legacy alias

// Onboarding
$router->get('/onboarding',          [OnboardingController::class, 'index']);
$router->post('/onboarding/company', [OnboardingController::class, 'store']);
$router->post('/onboarding',         [OnboardingController::class, 'store']); // legacy alias
$router->get('/onboarding/success',  [OnboardingController::class, 'success']);

// Dashboard
$router->get('/dashboard',               [DashboardController::class, 'index']);
$router->get('/api/dashboard/summary',   [DashboardController::class, 'summary']);

// Clients
$router->get('/clients',             [ClientController::class, 'index']);
$router->get('/clients/create',      [ClientController::class, 'create']);
$router->post('/clients',            [ClientController::class, 'store']);
$router->get('/clients/{id}',        [ClientController::class, 'show']);
$router->get('/clients/{id}/edit',   [ClientController::class, 'edit']);
$router->post('/clients/{id}',       [ClientController::class, 'update']);

// Products
$router->get('/products',            [ProductController::class, 'index']);
$router->get('/products/create',     [ProductController::class, 'create']);
$router->post('/products',           [ProductController::class, 'store']);
$router->get('/products/{id}/edit',  [ProductController::class, 'edit']);
$router->post('/products/{id}',      [ProductController::class, 'update']);

// Categories (Phase 08.1)
$router->get('/categories',           [CategoryController::class, 'index']);
$router->get('/categories/create',    [CategoryController::class, 'create']);
$router->post('/categories',          [CategoryController::class, 'store']);
$router->get('/categories/{id}/edit', [CategoryController::class, 'edit']);
$router->post('/categories/{id}',     [CategoryController::class, 'update']);

// Warehouses (Phase 08.1)
$router->get('/warehouses',           [WarehouseController::class, 'index']);
$router->get('/warehouses/create',    [WarehouseController::class, 'create']);
$router->post('/warehouses',          [WarehouseController::class, 'store']);
$router->get('/warehouses/{id}/edit', [WarehouseController::class, 'edit']);
$router->post('/warehouses/{id}',     [WarehouseController::class, 'update']);

// Suppliers & Purchases (Phase 08.2)
$router->get('/suppliers',           [SupplierController::class, 'index']);
$router->get('/suppliers/create',    [SupplierController::class, 'create']);
$router->post('/suppliers',          [SupplierController::class, 'store']);
$router->get('/suppliers/{id}',      [SupplierController::class, 'show']);
$router->get('/suppliers/{id}/edit', [SupplierController::class, 'edit']);
$router->post('/suppliers/{id}/pay', [SupplierController::class, 'pay']);
$router->post('/suppliers/{id}/payments/{paymentId}/reverse', [SupplierController::class, 'reversePayment']);
$router->post('/suppliers/{id}',     [SupplierController::class, 'update']);

$router->get('/purchases',           [PurchaseController::class, 'index']);
$router->get('/purchases/create',    [PurchaseController::class, 'create']);
$router->get('/purchases/{id}',      [PurchaseController::class, 'show']);
$router->get('/purchases/{id}/pdf',  [PurchaseController::class, 'pdf']);
$router->post('/purchases/{id}/send-telegram', [PurchaseController::class, 'sendTelegram']);

$router->get('/stock',                           [StockController::class, 'index']);
$router->get('/stock/products/{id}/movements',   [StockController::class, 'productMovements']);
$router->get('/stock/transfer/create',           [StockController::class, 'transferCreate']);
$router->get('/stock/adjust/create',             [StockController::class, 'adjustCreate']);

// Stocktaking (Phase 08.5)
$router->get('/inventory',                       [InventoryController::class, 'index']);
$router->get('/inventory/create',                [InventoryController::class, 'create']);
$router->get('/inventory/{id}',                  [InventoryController::class, 'show']);
$router->get('/inventory/{id}/confirm',          [InventoryController::class, 'confirmPage']);
$router->get('/inventory/{id}/items/{itemId}',   [InventoryController::class, 'itemEdit']);

// Invoices
$router->get('/invoices',            [InvoiceController::class, 'index']);
$router->get('/invoices/create',     [InvoiceController::class, 'create']);
$router->post('/invoices',           [InvoiceController::class, 'store']);
$router->get('/invoices/{id}',       [InvoiceController::class, 'show']);
$router->get('/invoices/{id}/edit',  [InvoiceController::class, 'edit']);
$router->post('/invoices/{id}',      [InvoiceController::class, 'update']);
$router->get('/invoices/{id}/pdf',   [InvoiceController::class, 'pdf']);
$router->get('/invoices/{id}/pdf/download', [InvoiceController::class, 'downloadPdf']);
$router->get('/invoices/{id}/print', [InvoiceController::class, 'print']);
$router->post('/invoices/{id}/send-telegram', [InvoiceController::class, 'sendTelegram']);
$router->post('/invoices/{id}/duplicate', [InvoiceController::class, 'duplicate']);
$router->post('/invoices/{id}/cancel',    [InvoiceController::class, 'cancel']);
$router->post('/invoices/{id}/delete',    [InvoiceController::class, 'destroy']);

// Debts
$router->get('/debts',               [DebtController::class, 'index']);
$router->get('/debts/{clientId}',    [DebtController::class, 'show']);
$router->post('/debts/pay',          [DebtController::class, 'pay']);
$router->post('/api/debts/apply',    [DebtController::class, 'apiApplyMulti']);
$router->post('/api/payments/{paymentId}/reverse', [DebtController::class, 'apiReverse']);

// Subscription
$router->get('/subscription',         [SubscriptionController::class, 'index']);
$router->get('/subscription/expired', [SubscriptionController::class, 'expired']);
$router->post('/subscription/request',[SubscriptionController::class, 'request']);
$router->post('/subscription/enterprise',[SubscriptionController::class, 'enterprise']);
$router->get('/suspended',            [SubscriptionController::class, 'suspended']);

// Profile
$router->get('/profile',             [ProfileController::class, 'index']);
$router->post('/profile',            [ProfileController::class, 'update']);
$router->post('/profile/company',    [SettingsController::class, 'update']);

$router->get('/settings',            [SettingsController::class, 'index']);
$router->post('/settings',           [SettingsController::class, 'update']);

// Employee invites (public token link)
$router->get('/join/{token}',        [JoinController::class, 'show']);
$router->get('/welcome/{token}',     [JoinController::class, 'welcome']);

// Employees
$router->get('/employees',                    [EmployeeController::class, 'index']);
$router->get('/employees/create',             [EmployeeController::class, 'create']);
$router->post('/employees',                   [EmployeeController::class, 'store']);
$router->get('/employees/{id}/edit',          [EmployeeController::class, 'edit']);
$router->post('/employees/{id}',            [EmployeeController::class, 'update']);
$router->post('/employees/invites/{id}/revoke', [EmployeeController::class, 'revokeInvite']);

// Finance (Phase 10) — cash register, expenses
$router->get('/finance',                 [FinanceController::class, 'index']);
$router->get('/finance/ledger',          [FinanceController::class, 'ledger']);
$router->get('/finance/deposit',         [FinanceController::class, 'depositForm']);
$router->post('/finance/deposit',        [FinanceController::class, 'deposit']);
$router->get('/finance/withdraw',        [FinanceController::class, 'withdrawForm']);
$router->post('/finance/withdraw',       [FinanceController::class, 'withdraw']);
$router->get('/finance/reconcile',       [FinanceController::class, 'reconcileForm']);
$router->post('/finance/reconcile',      [FinanceController::class, 'reconcile']);
$router->get('/finance/result',          [FinanceReportController::class, 'result']);
$router->get('/reports/aging',           [FinanceReportController::class, 'aging']);
$router->get('/reports/breakdown',       [FinanceReportController::class, 'breakdown']);
$router->get('/expenses',                [ExpenseController::class, 'index']);
$router->get('/expenses/create',         [ExpenseController::class, 'create']);
$router->post('/expenses',               [ExpenseController::class, 'store']);
$router->get('/expenses/{id}',           [ExpenseController::class, 'show']);
$router->post('/expenses/{id}/reverse',  [ExpenseController::class, 'reverse']);

// Sales agents (Phase 09.1 — owner/admin management)
$router->get('/agents',                      [AgentController::class, 'index']);
$router->get('/agents/create',               [AgentController::class, 'create']);
$router->post('/agents',                     [AgentController::class, 'store']);
$router->get('/agents/stock',                [AgentController::class, 'allStock']);
$router->get('/agents/{id}',                 [AgentController::class, 'show']);
$router->get('/agents/{id}/edit',            [AgentController::class, 'edit']);
$router->post('/agents/{id}',                [AgentController::class, 'update']);
$router->post('/agents/{id}/status',         [AgentController::class, 'setStatus']);
$router->post('/agents/invites/{id}/revoke', [AgentController::class, 'revokeInvite']);
$router->get('/agents/{id}/clients',                 [AgentController::class, 'clients']);
$router->get('/agents/{id}/clients/search',          [AgentController::class, 'searchUnassignedClients']);
$router->post('/agents/{id}/clients',                [AgentController::class, 'assignClient']);
$router->post('/agents/{id}/clients/{clientId}/remove', [AgentController::class, 'unassignClient']);
$router->get('/agents/{id}/routes',                  [AgentController::class, 'routes']);
$router->post('/agents/{id}/routes',                 [AgentController::class, 'createRoute']);
$router->get('/agents/{id}/routes/{routeId}',         [AgentController::class, 'showRoute']);
$router->post('/agents/{id}/routes/{routeId}/visits', [AgentController::class, 'addRouteVisit']);
$router->post('/agents/{id}/routes/{routeId}/visits/{visitId}/remove', [AgentController::class, 'removeRouteVisit']);
$router->get('/agents/{id}/stock',           [AgentController::class, 'stock']);
$router->post('/agents/{id}/stock/handover', [AgentController::class, 'createHandover']);
$router->post('/agents/{id}/stock/return',   [AgentController::class, 'createReturn']);
$router->get('/agents/{id}/cash',            [AgentController::class, 'cash']);
$router->post('/agents/{id}/cash/handovers/{handoverId}/confirm', [AgentController::class, 'confirmCashHandover']);
$router->get('/agents/{id}/commission',      [AgentController::class, 'commission']);
$router->post('/agents/{id}/commission/rate', [AgentController::class, 'setCommissionRate']);
$router->post('/agents/{id}/commission/payout', [AgentController::class, 'recordCommissionPayout']);
$router->get('/agents/{id}/report',          [AgentController::class, 'report']);

// Agent's own mobile cabinet (Phase 09.1)
$router->get('/agent',                       [AgentCabinetController::class, 'home']);
$router->get('/agent/clients',               [AgentCabinetController::class, 'clients']);
$router->get('/agent/route',                 [AgentCabinetController::class, 'route']);
$router->get('/agent/visits/{visitId}',      [AgentCabinetController::class, 'visit']);
$router->post('/agent/visits/{visitId}/status', [AgentCabinetController::class, 'setVisitStatus']);

// Agent's own mobile cabinet (Phase 09.3 — stock; Phase 09.4 — orders)
$router->get('/agent/stock',                 [AgentCabinetController::class, 'stock']);
$router->post('/agent/handovers/{transferId}/confirm', [AgentCabinetController::class, 'confirmHandover']);
$router->get('/agent/orders',                [AgentCabinetController::class, 'orders']);
$router->get('/agent/orders/new',            [AgentCabinetController::class, 'newOrder']);
$router->post('/agent/orders',               [AgentCabinetController::class, 'createOrder']);
$router->get('/agent/orders/search-products', [AgentCabinetController::class, 'searchMyProducts']);
$router->get('/agent/orders/{orderId}',      [AgentCabinetController::class, 'showOrder']);
$router->post('/agent/orders/{orderId}/confirm', [AgentCabinetController::class, 'confirmOrder']);
$router->post('/agent/orders/{orderId}/start-delivery', [AgentCabinetController::class, 'startDeliveryOrder']);
$router->post('/agent/orders/{orderId}/deliver', [AgentCabinetController::class, 'deliverOrder']);
$router->post('/agent/orders/{orderId}/cancel', [AgentCabinetController::class, 'cancelOrder']);
$router->get('/agent/orders/{orderId}/return', [AgentCabinetController::class, 'returnForm']);
$router->post('/agent/orders/{orderId}/return', [AgentCabinetController::class, 'submitReturn']);

$router->get('/agent/cash',                  [AgentCabinetController::class, 'cash']);
$router->post('/agent/cash/collect',         [AgentCabinetController::class, 'collectPayment']);
$router->post('/agent/cash/handover',        [AgentCabinetController::class, 'requestHandover']);

$router->get('/agent/commission',            [AgentCabinetController::class, 'commission']);
$router->get('/agent/report',                [AgentCabinetController::class, 'report']);

// Admin
$router->get('/admin',               [AdminAuthController::class, 'loginPage']);
$router->post('/admin/login',        [AdminAuthController::class, 'login']);
$router->post('/admin/logout',       [AdminAuthController::class, 'logout']);
$router->get('/admin/mfa',            [AdminAuthController::class, 'mfaPage']);
$router->post('/admin/mfa',           [AdminAuthController::class, 'mfaVerify']);
$router->get('/admin/dashboard', [PlatformController::class, 'dashboard']);
$router->get('/admin/companies', [PlatformController::class, 'companies']);
$router->get('/admin/companies/{id}', [PlatformController::class, 'companyShow']);
$router->post('/admin/companies/{id}/activate', [PlatformController::class, 'activate']);
$router->post('/admin/companies/{id}/extend', [PlatformController::class, 'extend']);
$router->post('/admin/companies/{id}/suspend', [PlatformController::class, 'suspend']);
$router->post('/admin/companies/{id}/restore', [PlatformController::class, 'restore']);
$router->post('/admin/companies/{id}/payments', [PlatformController::class, 'addPayment']);
$router->post('/admin/companies/{id}/members/{memberId}', [PlatformController::class, 'memberStatus']);
$router->get('/admin/users', [PlatformController::class, 'users']);
$router->get('/admin/plans', [PlatformController::class, 'plans']);
$router->post('/admin/plans', [PlatformController::class, 'savePlan']);
$router->get('/admin/payments', [PlatformController::class, 'payments']);
$router->post('/admin/payments/{id}/confirm', [PlatformController::class, 'confirmPayment']);
$router->post('/admin/payments/{id}/reject', [PlatformController::class, 'rejectPayment']);
$router->get('/admin/revenue', [PlatformController::class, 'revenue']);
$router->get('/admin/notifications', [PlatformController::class, 'notifications']);
$router->get('/admin/logs', [PlatformController::class, 'logs']);
$router->get('/admin/settings', [PlatformController::class, 'settings']);
$router->post('/admin/settings', [PlatformController::class, 'saveSettings']);
$router->post('/admin/settings/widget', [PlatformController::class, 'saveWidget']);
$router->get('/admin/settings/widget-preview', [PlatformController::class, 'widgetPreview']);
$router->post('/admin/admins', [PlatformController::class, 'saveAdmin']);
$router->get('/admin/subscriptions', [PlatformOpsController::class, 'subscriptions']);
$router->get('/admin/promos', [PlatformOpsController::class, 'promos']);
$router->post('/admin/promos', [PlatformOpsController::class, 'savePromo']);
$router->post('/admin/promos/{id}/toggle', [PlatformOpsController::class, 'togglePromo']);
$router->get('/admin/support', [\App\Controllers\Admin\SupportCenterController::class, 'index']);
$router->get('/admin/support/poll', [\App\Controllers\Admin\SupportCenterController::class, 'poll']);
$router->get('/admin/support/unread', [\App\Controllers\Admin\SupportCenterController::class, 'unread']);
$router->get('/admin/support/file/{id}', [\App\Controllers\Admin\SupportCenterController::class, 'file']);
$router->post('/admin/support/telegram/{action}', [\App\Controllers\Admin\SupportCenterController::class, 'telegram']);
$router->get('/admin/support/{id}', [\App\Controllers\Admin\SupportCenterController::class, 'show']);
$router->post('/admin/support/{id}/reply', [\App\Controllers\Admin\SupportCenterController::class, 'reply']);
$router->post('/admin/support/{id}/status', [\App\Controllers\Admin\SupportCenterController::class, 'status']);
$router->post('/admin/support/{id}/close', [\App\Controllers\Admin\SupportCenterController::class, 'close']);
$router->post('/admin/support/{id}/access', [\App\Controllers\Admin\SupportCenterController::class, 'access']);
$router->post('/admin/support/{id}/retry/{mid}', [\App\Controllers\Admin\SupportCenterController::class, 'retry']);
$router->get('/admin/leads', [PlatformOpsController::class, 'leads']);
$router->post('/admin/leads/{id}', [PlatformOpsController::class, 'updateLead']);
$router->post('/admin/leads/{id}/delete', [PlatformOpsController::class, 'deleteLead']);
$router->get('/admin/register', [PlatformOpsController::class, 'registerForm']);
$router->post('/admin/invites', [PlatformOpsController::class, 'createInvite']);
$router->get('/admin/backups', [PlatformOpsController::class, 'backups']);
$router->get('/admin/security', [PlatformOpsController::class, 'security']);
$router->post('/admin/security/mfa-reset', [PlatformOpsController::class, 'resetMfa']);
$router->post('/admin/maintenance', [PlatformOpsController::class, 'maintenance']);

// Support (tenant side, PHASE 13)
$router->get('/support', [SupportController::class, 'index']);
$router->post('/support', [SupportController::class, 'store']);
$router->get('/support/unread', [SupportController::class, 'unread']);
$router->get('/support/file/{id}', [SupportController::class, 'file']);
$router->get('/support/{id}', [SupportController::class, 'show']);
$router->post('/support/{id}/reply', [SupportController::class, 'reply']);
$router->post('/support/access/{id}/{action}', [SupportController::class, 'decideAccess']);

// Telegram Bot Webhook
$router->post('/bot/webhook',        [TelegramBotController::class, 'handle']);
$router->post('/bot/support-webhook', [\App\Controllers\SupportWebhookController::class, 'handle']);

// API endpoints
$router->get('/api/clients/search',  [ClientController::class, 'search']);
$router->get('/api/products/search', [ProductController::class, 'search']);
$router->get('/api/suppliers/search', [SupplierController::class, 'search']);
$router->post('/api/purchases',               [PurchaseController::class, 'apiStore']);
$router->post('/api/purchases/{id}/confirm',  [PurchaseController::class, 'apiConfirm']);
$router->post('/api/purchases/{id}/cancel',   [PurchaseController::class, 'apiCancel']);
$router->get('/api/stock/products/{id}/balances', [StockController::class, 'apiBalances']);
$router->post('/api/stock/transfers',         [StockController::class, 'apiTransfer']);
$router->post('/api/stock/adjust',            [StockController::class, 'apiAdjust']);
$router->post('/api/inventory',                        [InventoryController::class, 'apiStore']);
$router->post('/api/inventory/{id}/items/{itemId}',    [InventoryController::class, 'apiRecount']);
$router->post('/api/inventory/{id}/confirm',            [InventoryController::class, 'apiConfirm']);
$router->post('/api/inventory/{id}/cancel',             [InventoryController::class, 'apiCancel']);
$router->get('/api/invoices',        [InvoiceController::class, 'apiIndex']);
$router->get('/api/invoices/{id}',   [InvoiceController::class, 'apiShow']);
$router->post('/api/invoices',       [InvoiceController::class, 'apiStore']);
$router->put('/api/invoices/{id}',   [InvoiceController::class, 'apiUpdate']);
$router->delete('/api/invoices/{id}', [InvoiceController::class, 'apiDelete']);
$router->post('/api/invoices/{id}/cancel',    [InvoiceController::class, 'apiCancel']);
$router->post('/api/invoices/{id}/duplicate', [InvoiceController::class, 'apiDuplicate']);
$router->get('/api/invoices/{id}/share',      [InvoiceController::class, 'apiShare']);
$router->get('/api/invoices/{id}/returns',    [ReturnController::class, 'invoiceReturns']);
$router->get('/api/returns/{id}',             [ReturnController::class, 'show']);
$router->get('/returns/{id}/pdf',             [ReturnController::class, 'pdf']);
$router->post('/returns/{id}/send-telegram',  [ReturnController::class, 'sendTelegram']);
$router->post('/api/returns',                 [ReturnController::class, 'apiStore']);

// Phase 07.4 — Advances & Cash Refunds
$router->post('/api/advances',                 [AdvanceController::class, 'apiDeposit']);
$router->post('/api/advances/{id}/allocate',   [AdvanceController::class, 'apiAllocate']);
$router->get('/api/clients/{clientId}/advances', [AdvanceController::class, 'apiForClient']);
$router->post('/api/cash-refunds',              [CashRefundController::class, 'apiIssue']);

// Phase 07.5 — Reports & Reconciliation
$router->get('/reports',                             [ReportController::class, 'index']);
$router->get('/api/reports/summary',                 [ReportController::class, 'apiSummary']);
$router->get('/api/reports/reconciliation/{clientId}', [ReportController::class, 'apiReconciliation']);
$router->get('/reports/reconciliation/{clientId}/pdf', [ReportController::class, 'pdfReconciliation']);
$router->post('/api/invoice-clients',         [InvoiceController::class, 'apiCreateClient']);
