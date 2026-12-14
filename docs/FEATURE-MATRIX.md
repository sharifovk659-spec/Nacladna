# FEATURE MATRIX

Maps every FR to its backend module, data store, UI surface, verification, and current status. One row per FR.

Legend: **I** = IMPLEMENTED, **P** = PARTIAL, **PL** = PLANNED, **NV** = NOT VERIFIED.

| ID | Feature | Backend | Tables / cols | Web CRM | Mini App | Admin | Tests present | Status |
|---|---|---|---|---|---|---|---|---|
| FR-01 | Authorization | `AuthController`, `TelegramAuth` | `users` | `/mini-app`, `/auth/*` | yes (initData) | — | `TelegramAuthTest`, `MockLoginGuardTest` | **I** |
| FR-02 | Companies & multi-tenancy | `OnboardingController`, `CompanyMiddleware` | `companies`, `company_users` | `/onboarding` | — | yes | smoke_mvp | **I** |
| FR-03 | Dashboard | `DashboardController` | reads invoices/clients/products/subscriptions | `/dashboard` | partial | — | smoke_mvp | **P** (view parity pending Phase 06) |
| FR-04 | Clients | `ClientController`, `Client` | `clients` | `/clients*` | partial | — | smoke_mvp | **I** |
| FR-05 | Products / categories / units | `ProductController`, `Product` | `products` (no `categories` table) | `/products*` | — | — | smoke_mvp | **P** (categories PL) |
| FR-06 | Warehouses | — | — | — | — | — | — | **PL** |
| FR-07 | Suppliers | — | — | — | — | — | — | **PL** |
| FR-08 | Purchases / inbound | — | — | — | — | — | — | **PL** |
| FR-09 | Orders / pre-orders | — | — | — | — | — | — | **PL** |
| FR-10 | Invoices | `InvoiceController`, `Invoice`, `PdfService`, `InvoiceQrCode` | `invoices`, `invoice_items`, `invoice_qr_codes` | `/invoices*` | partial | aggregate | smoke_invoice, smoke_qr, S-DEBT-01 E2E | **P** (idempotency_key column exists but unused; stock not linked; cancel does not touch stock) |
| FR-11 | Debt | `DebtController` | `invoices` + `clients.opening_debt` | `/debts*` | — | — | S-DEBT-01 E2E | **I** |
| FR-12 | Payments & advances | `DebtController::pay` | `payments` | `/debts/{id}` | — | — | S-DEBT-01, overpay-reject | **P** (standalone advances PL) |
| FR-13 | Returns | — | — | — | — | — | — | **PL** |
| FR-14 | Transfers | — | — | — | — | — | — | **PL** |
| FR-15 | Inventory & write-offs | — | — | — | — | — | — | **PL** |
| FR-16 | Sales agents | — | — | — | — | — | — | **PL** |
| FR-17 | Finance & cash movement | — | — | — | — | — | — | **PL** |
| FR-18 | Expenses | — | — | — | — | — | — | **PL** |
| FR-19 | Reports | partial via dashboard | — | partial | — | — | — | **P** |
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
- **PARTIAL (P): 7** — FR-03, FR-05, FR-10, FR-12, FR-19, FR-24, FR-26.
- **PLANNED (PL): 13** — FR-06, FR-07, FR-08, FR-09, FR-13, FR-14, FR-15, FR-16, FR-17, FR-18, FR-21, FR-25, FR-27.

7 + 7 + 13 = 27. ✅

- Real-browser E2E on IMPLEMENTED rows: still **NOT VERIFIED** — tracked as a cross-cutting dimension, not a status downgrade.
- Sub-flow statuses (e.g., FR-05 "products IMPLEMENTED, categories PLANNED") stay inside the per-FR description in `PRODUCT-REQUIREMENTS.md`; the headline status above is the single source of truth for counting.

Keep this matrix updated whenever a module changes status.
