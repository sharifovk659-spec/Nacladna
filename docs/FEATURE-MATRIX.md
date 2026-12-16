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
| FR-10 | Invoices | `InvoiceController`, `Invoice`, `PdfService`, `InvoiceQrCode` | `invoices`, `invoice_items` (+`cost_price` WAC snapshot, 08.4), `invoice_qr_codes` | `/invoices*` | partial | aggregate | smoke_invoice, smoke_qr, S-DEBT-01 E2E, `phase08_4_wac_verify` 26/26 | **P** (idempotency_key column exists but unused; stock now linked via StockService since 08.3; cancel reverses stock since 08.3) |
| FR-11 | Debt | `DebtController` | `invoices` + `clients.opening_debt` | `/debts*` | — | — | S-DEBT-01 E2E | **I** |
| FR-12 | Payments & advances | `DebtController::pay` | `payments` | `/debts/{id}` | — | — | S-DEBT-01, overpay-reject | **P** (standalone advances PL) |
| FR-13 | Returns | — | — | — | — | — | — | **PL** |
| FR-14 | Transfers | — | — | — | — | — | — | **PL** |
| FR-15 | Inventory & write-offs | `InventoryController`, `InventoryService` | `inventory_sessions`, `inventory_items`, `companies.next_inventory_number` | `/inventory*` | — | — | `phase08_5_inventory_verify` 25/25 | **P** (draft/confirm/cancel stocktaking with version-snapshot conflict detection, full/partial scope, RBAC-gated confirm done; no scheduled/recurring stocktaking, no write-off-without-stocktake flow) |
| FR-16 | Sales agents | — | — | — | — | — | — | **PL** |
| FR-17 | Finance & cash movement | — | — | — | — | — | — | **PL** |
| FR-18 | Expenses | — | — | — | — | — | — | **PL** |
| FR-19 | Reports | `ReportController`, `ReportService` | reads invoices/returns/payments/advances + `invoice_items.cost_price`/`return_items.cost_price` (08.4) | `/reports`, `/api/reports/*` | partial | — | `reports_verify` 16/16, `phase08_4_wac_verify` 26/26 | **P** (sales/returns/debt/advance/reconciliation + WAC-based gross profit (08.4, `reports.profit.view`-gated) done; no cash-account ledger report, no export/PDF for profit) |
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
- **PARTIAL (P): 11** — FR-03, FR-05, FR-06, FR-07, FR-08, FR-10, FR-12, FR-15, FR-19, FR-24, FR-26.
- **PLANNED (PL): 9** — FR-09, FR-13, FR-14, FR-16, FR-17, FR-18, FR-21, FR-25, FR-27.

7 + 11 + 9 = 27. ✅

- Real-browser E2E on IMPLEMENTED rows: still **NOT VERIFIED** — tracked as a cross-cutting dimension, not a status downgrade.
- Sub-flow statuses (e.g., FR-05 "products IMPLEMENTED, categories PLANNED") stay inside the per-FR description in `PRODUCT-REQUIREMENTS.md`; the headline status above is the single source of truth for counting.

Keep this matrix updated whenever a module changes status.
