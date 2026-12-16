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
use App\Controllers\JoinController;
use App\Controllers\MediaController;
use App\Controllers\Admin\AdminAuthController;
use App\Controllers\Admin\AdminDashboardController;
use App\Controllers\Admin\AdminCompanyController;
use App\Controllers\TelegramBotController;

/** @var Router $router */

// Health
$router->get('/health', [HealthController::class, 'index']);

// Public company logos (served from app storage; safe HTTPS URL)
$router->get('/media/company-logo/{companyId}', [MediaController::class, 'companyLogo']);

// Public invoice QR view (no auth)
$router->get('/invoice/public/{uuid}', [InvoiceController::class, 'publicShow']);

// Foundation home
$router->get('/', [HomeController::class, 'index']);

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
$router->post('/suppliers/{id}',     [SupplierController::class, 'update']);

$router->get('/purchases',           [PurchaseController::class, 'index']);
$router->get('/purchases/create',    [PurchaseController::class, 'create']);
$router->get('/purchases/{id}',      [PurchaseController::class, 'show']);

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
$router->get('/invoices/{id}/print', [InvoiceController::class, 'print']);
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

// Profile
$router->get('/profile',             [ProfileController::class, 'index']);
$router->post('/profile',            [ProfileController::class, 'update']);
$router->post('/profile/company',    [SettingsController::class, 'update']);

$router->get('/settings',            [SettingsController::class, 'index']);
$router->post('/settings',           [SettingsController::class, 'update']);

// Employee invites (public token link)
$router->get('/join/{token}',        [JoinController::class, 'show']);

// Employees
$router->get('/employees',                    [EmployeeController::class, 'index']);
$router->get('/employees/create',             [EmployeeController::class, 'create']);
$router->post('/employees',                   [EmployeeController::class, 'store']);
$router->get('/employees/{id}/edit',          [EmployeeController::class, 'edit']);
$router->post('/employees/{id}',            [EmployeeController::class, 'update']);
$router->post('/employees/invites/{id}/revoke', [EmployeeController::class, 'revokeInvite']);

// Admin
$router->get('/admin',               [AdminAuthController::class, 'loginPage']);
$router->post('/admin/login',        [AdminAuthController::class, 'login']);
$router->post('/admin/logout',       [AdminAuthController::class, 'logout']);
$router->get('/admin/dashboard',     [AdminDashboardController::class, 'index']);
$router->get('/admin/companies',     [AdminCompanyController::class, 'index']);
$router->get('/admin/companies/{id}', [AdminCompanyController::class, 'show']);
$router->post('/admin/companies/{id}/activate',  [AdminCompanyController::class, 'activate']);
$router->post('/admin/companies/{id}/suspend',   [AdminCompanyController::class, 'suspend']);
$router->post('/admin/companies/{id}/extend',    [AdminCompanyController::class, 'extend']);

// Telegram Bot Webhook
$router->post('/bot/webhook',        [TelegramBotController::class, 'handle']);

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
