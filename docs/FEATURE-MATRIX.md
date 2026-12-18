# FEATURE MATRIX

Maps every FR to its backend module, data store, UI surface, verification, and current status. One row per FR.

Legend: **I** = IMPLEMENTED, **P** = PARTIAL, **PL** = PLANNED, **NV** = NOT VERIFIED.

| ID | Feature | Backend | Tables / cols | Web CRM | Mini App | Admin | Tests present | Status |
|---|---|---|---|---|---|---|---|---|
| FR-01 | Authorization | `AuthController`, `TelegramAuth` | `users` | `/mini-app`, `/auth/*` | yes (initData) | — | `TelegramAuthTest`, `MockLoginGuardTest` | **I** |
| FR-02 | Companies & multi-tenancy | `OnboardingController`, `CompanyMiddleware` | `companies`, `company_users` | `/onboarding` | — | yes | smoke_mvp | **I** |
| FR-03 | Dashboard | `DashboardController` | reads invoices/clients/products/subscriptions | `/dashboard` | partial | — | smoke_mvp | **P** (view parity pending Phase 06) |
| FR-04 | Clients | `ClientController`, `Client` | `clients` | `/clients*` | partial | — | smoke_mvp | **I** |
| FR-05 | Products / categories / units | `ProductController`, `Product`, `CategoryController`, `Category` | `products` (+`category_id`), `categories` | `/products*`, `/categories*` | — | — | smoke_mvp, `phase08_1_catalog_verify` 16/16 | **P** (units still free-text, no `product_units` table) |
| FR-06 | Warehouses & stock movements | `WarehouseController`, `Warehouse`, `StockController`, `StockService` | `warehouses`, `product_stocks` (real per-warehouse source of truth from 08.3, mutated only via `StockService::move()`), `stock_movements` (incl. `inventory_surplus`/`inventory_shortfall`, 08.5), `stock_transfers`, `product_stock_damaged` | `/warehouses*`, `/stock*`, `/api/stock/*` | — | — | `phase08_1_catalog_verify` 16/16, `phase08_3_stock_verify` 33/33 | **P** (приход/расход/перемещение/остатки/история/инвентаризация (08.5, see FR-15) done, wired into purchases/sales/returns; no WAC/landed-cost here (see FR-08), sales still single-default-warehouse) |
| FR-07 | Suppliers | `SupplierController`, `Supplier` | `suppliers` | `/suppliers*` | — | — | `phase08_2_purchases_verify` 21/21 | **P** (CRUD + payable read-model done; no supplier-payments ledger) |
| FR-08 | Purchases / inbound | `PurchaseController`, `PurchaseService`, `PurchaseException` | `purchases`, `purchase_items`, `companies.next_purchase_number` | `/purchases*` | — | — | `phase08_2_purchases_verify` 21/21, RBAC check 4/4, `phase08_4_wac_verify` 26/26 | **P** (draft/confirm/cancel + default-warehouse stock receipt + WAC recompute on confirm (08.4) done; no landed-cost allocation, no multi-warehouse receiving, no returns-to-supplier) |
| FR-09 | Orders / pre-orders | — | — | — | — | — | — | **PL** |
| FR-10 | Invoices | `InvoiceController`, `Invoice`, `PdfService`, `InvoiceQrCode`, `TelegramDocumentSender`, `ReturnController::pdf`, `PurchaseController::pdf` | `invoices`, `invoice_items` (+`cost_price` WAC snapshot, 08.4), `invoice_qr_codes` | `/invoices*`, `/returns/{id}/pdf`, `/purchases/{id}/pdf`, `*/send-telegram` | partial | aggregate | smoke_invoice, smoke_qr, S-DEBT-01 E2E, `phase08_4_wac_verify` 26/26, `sale_lifecycle_verify` 17/17, `returns_lifecycle_verify` 13/13 (Print Documents A4, 2026-12-16) | **P** (idempotency_key column exists but unused; stock now linked via StockService since 08.3; cancel reverses stock since 08.3; Print Documents A4 added 3 document PDFs + Telegram-send, see `D-055`; purchase document shows payment terms as a declared flag only — no supplier-payments ledger exists yet, FR-16 gap below) |
| FR-11 | Debt | `DebtController` | `invoices` + `clients.opening_debt` | `/debts*` | — | — | S-DEBT-01 E2E | **I** |
| FR-12 | Payments & advances | `DebtController::pay` | `payments` | `/debts/{id}` | — | — | S-DEBT-01, overpay-reject | **P** (standalone advances PL) |
| FR-13 | Returns | — | — | — | — | — | — | **PL** |
| FR-14 | Transfers | — | — | — | — | — | — | **PL** |
| FR-15 | Inventory & write-offs | `InventoryController`, `InventoryService` | `inventory_sessions`, `inventory_items`, `companies.next_inventory_number` | `/inventory*` | — | — | `phase08_5_inventory_verify` 25/25 | **P** (draft/confirm/cancel stocktaking with version-snapshot conflict detection, full/partial scope, RBAC-gated confirm done; no scheduled/recurring stocktaking, no write-off-without-stocktake flow) |
| FR-16 | Sales agents | `AgentController`, `AgentCabinetController`, `AgentStockService`, `AgentOrderService`, `AgentCashService`, `AgentReportService`, `AgentCommission` (entity/access + client assignment + routes/visits + stock handover/return + orders/sale/delivery + cash collection/client returns/handover-to-owner + commission + reports — all of this session's own 09.x sub-phases now **P**; the fuller `AGENT-LOGIC.md` `agent_day` state machine with explicit open/settling/closed transitions, shortage/surplus adjustment and `overnight_carry` setting was never built — this feature's agent_stock/agent_cash/agent_orders architecture is a documented, functionally-equivalent but simpler design, not that state machine) | `company_users.role='sales_agent'`, `company_users.commission_rate`, `employee_invites`, `agent_clients`, `agent_routes`, `agent_route_visits`, `agent_stock`, `agent_stock_transfers(_items)`, `agent_stock_movements`, `agent_orders`, `agent_order_items`, `agent_cash`, `agent_cash_movements`, `agent_cash_handovers`, `agent_commission_payouts`, `invoices.source_type/source_id`, `permissions`/`role_permissions` `agents.*`/`routes.*`/`agent_stock.*`/`agent_orders.view`/`agent_cash.*`/`agent_commission.*`/`agent_reports.view` | `/agents*`, `/agents/{id}/clients`, `/agents/{id}/routes*`, `/agents/{id}/stock`, `/agents/{id}/cash`, `/agents/{id}/commission`, `/agents/{id}/report`, `/agents/stock` (owner/admin) | `/agent`, `/agent/clients`, `/agent/route`, `/agent/visits/{id}`, `/agent/stock`, `/agent/orders*`, `/agent/cash*`, `/agent/commission`, `/agent/report` (money shown only where it is real: the delivered order's own invoice total/status, the agent's own cash ledger, commission computed live from real sales — never fabricated) | — | `phase09_1_agents_verify.js` 27/27, `phase09_2_routes_verify.js` 35/35, `phase09_3_4_agent_stock_orders_verify.js` 41/41, `phase09_5_6_agent_cash_verify.js` 34/34, `phase09_7_8_agent_commission_report_verify.js` 36/36 | **P** |
| FR-17 | Finance & cash movement | `FinanceService`, `CashAccount`, `FinanceController`, `SupplierController::pay/reversePayment` (10.1 + supplier-payment half of 10.2) | `cash_accounts`, `cash_movements` (append-only), `supplier_payments`, permissions `finance.view/manage`, `supplier_payments.create` | `/finance`, `/finance/ledger`, `/finance/deposit`, `/finance/withdraw`, `/suppliers/{id}/pay`, `/suppliers/{id}/payments/{pid}/reverse` | partial | — | `phase10_1_2_finance_verify` 63/63, `phase10_3_4_reports_verify` 30/30, `FinanceServiceIntegrationTest` 14/14 | **P** (single company till; cash only; reconciliation K09 done (10.3); opening balance 0; bank accounts/transfers dropped — D-058) |
| FR-18 | Expenses | `FinanceService`, `ExpenseController` | `expenses` (append-only, storno via `adjustment_of`), permissions `expenses.view/create` | `/expenses`, `/expenses/create`, `/expenses/{id}`, `/expenses/{id}/reverse` | partial | — | `phase10_1_2_finance_verify` 63/63 | **P** (fixed category list, one till; no attachments/recurring expenses; P&L consumption of expenses is 10.3+) |
| FR-19 | Reports | `ReportController`, `ReportService` | reads invoices/returns/payments/advances + `invoice_items.cost_price`/`return_items.cost_price` (08.4) | `/reports`, `/api/reports/*` | partial | — | `reports_verify` 16/16, `phase08_4_wac_verify` 26/26 | **P** (sales/returns/debt/advance/reconciliation + WAC-based gross profit (08.4, `reports.profit.view`-gated) done; K10 result, aging, breakdown by channel/agent/product and CSV exports done (10.4); no PDF export) |
| FR-20 | Employees / roles / permissions | `EmployeeController`, `PermissionMiddleware`, `PermissionRegistry` | `permissions`, `role_permissions`, `company_user_permissions`, `employee_invites`, `company_users.role` | `/employees*`, `/join/{token}` | — | — | smoke_roles | **I** (UI redesign pending — uncommitted pre-stabilization work) |
| FR-21 | Notifications | — | — | — | — | — | — | **PL** |
| FR-22 | Subscriptions | `SubscriptionController`, `Subscription` | `subscriptions`, `subscription_history` | `/subscription*` | — | yes | smoke_subscription | **I** |
| FR-23 | Company settings | `SettingsController`, `ProfileController` | `companies` incl. logo & language | `/settings`, `/profile` | — | — | smoke_settings, smoke_logo | **I** |
| FR-24 | Audit Log | `ActivityLogger` | `activity_logs` | admin view | — | yes | — | **P** (coverage incomplete) |
| FR-25 | Import / Export | — | — | — | — | — | — | **PL** |
| FR-26 | Super Admin | `AdminAuthController`, `AdminDashboardController`, `AdminCompanyController` | reads all tenant tables | `/admin*` | — | main | smoke_mvp (indirectly) | **P** |
| FR-27 | Marketing website | — | — | — | — | — | — | **PL** |

## Counts

- Total FRs: **27**.
- **IMPLEMENTED (I): 7** — FR-01, FR-02, FR-04, FR-11, FR-20, FR-22, FR-23.
- **PARTIAL (P): 14** — FR-03, FR-05, FR-06, FR-07, FR-08, FR-10, FR-12, FR-15, FR-16, FR-17, FR-18, FR-19, FR-24, FR-26.
- **PLANNED (PL): 6** — FR-09, FR-13, FR-14, FR-21, FR-25, FR-27.

7 + 14 + 6 = 27. ✅

- Real-browser E2E on IMPLEMENTED rows: still **NOT VERIFIED** — tracked as a cross-cutting dimension, not a status downgrade.
- Sub-flow statuses (e.g., FR-05 "products IMPLEMENTED, categories PLANNED") stay inside the per-FR description in `PRODUCT-REQUIREMENTS.md`; the headline status above is the single source of truth for counting.

Keep this matrix updated whenever a module changes status.
