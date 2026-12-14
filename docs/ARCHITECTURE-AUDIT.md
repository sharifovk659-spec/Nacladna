# ARCHITECTURE AUDIT — snapshot before Phase 06.3 refactor

Produced in Phase 06.2. **No code moved yet.** This is the baseline description that any future service-layer refactor must preserve.

---

## 1. Existing structure

```
app/
  Controllers/ (18 files)
    Admin/   (super-admin pages)
    AuthController, ClientController, DashboardController, DebtController,
    EmployeeController, HealthController, HomeController, InvoiceController,
    JoinController, MediaController, OnboardingController, ProductController,
    ProfileController, SettingsController, SubscriptionController,
    TelegramBotController
  Models/ (10 files)
    Client, Company, CompanyUser, EmployeeInvite, Invoice, InvoiceQrCode,
    Permission, Product, Subscription, User
  Services/ (5 files)
    ActivityLogger, PdfService, PermissionRegistry, RateLimiter, TelegramAuth
  Middleware/ (PermissionMiddleware, auth guards)
  Core/ (Router, Database, Response, Csrf, Session, Logger)
```

- `routes/web.php` — single routing file, mounts both web and `/api/*` routes.
- `public/index.php` — entry point: loads `.env`, boots router.

## 2. Hot files

| File | Lines | Notes |
|------|-------|-------|
| `app/Models/Invoice.php` | **639** | Owns almost all invoice persistence and most business calculations. Mix of data access and policy. |
| `app/Controllers/InvoiceController.php` | **518** | HTTP + validation + business flow (create, confirm, cancel, duplicate, PDF, share). Partial duplication between `store/apiStore`, `cancel/apiCancel`, etc. |
| `app/Controllers/TelegramBotController.php` | **216** | Bot updates + inline business commands. Overlap with InvoiceController for anything that answers "my invoices". |
| `app/Controllers/DebtController.php` | **179** | Debt view + payment recording. Payment logic lives here directly; no `PaymentService`. |
| `app/Controllers/AuthController.php` | — | Mock login guard verified; onboarding entry point. |

## 3. Business-logic duplication found (candidates to collapse)

| Concern | Lives in |
|---------|----------|
| Invoice total / debt computation | `Invoice.php` (model) + `InvoiceController` (store + apiStore) |
| Confirm / cancel transitions | `InvoiceController::cancel` + `InvoiceController::apiCancel` (near-identical bodies) |
| Payment recording | `DebtController::recordPayment` + ad-hoc calls inside invoice flows |
| Tenant filter | implicit in every model method — relies on controllers passing `company_id`. One miss would leak. |
| PDF rendering | Centralised in `PdfService` ✅ |
| Telegram init-data verification | Centralised in `TelegramAuth` ✅ |

## 4. Routes snapshot

Web/API routes relevant to Phase 06+ (all under session/auth):

```
GET    /invoices                     InvoiceController@index
GET    /invoices/create              InvoiceController@create
POST   /invoices                     InvoiceController@store
GET    /invoices/{id}                InvoiceController@show
POST   /invoices/{id}                InvoiceController@update
GET    /invoices/{id}/pdf            InvoiceController@pdf
POST   /invoices/{id}/cancel         InvoiceController@cancel

GET    /api/invoices                 InvoiceController@apiIndex
POST   /api/invoices                 InvoiceController@apiStore
GET    /api/invoices/{id}            InvoiceController@apiShow
POST   /api/invoices/{id}/cancel     InvoiceController@apiCancel
GET    /api/invoices/{id}/share      InvoiceController@apiShare

GET    /invoice/public/{uuid}        InvoiceController@publicShow   (unauth, QR)
GET    /debt                         DebtController@index
POST   /debt/payment                 DebtController@recordPayment
POST   /bot/webhook                  TelegramBotController@handle   (secret-gated)
```

Contract to preserve in Phase 06.3:
- URL paths unchanged.
- Response JSON shapes unchanged.
- Authorization semantics unchanged (session for web, token for API, `Idempotency-Key` honoured for financial POSTs).

## 5. DB transactions — current observations

- Onboarding uses an explicit transaction and `FOR UPDATE` (good — `OnboardingTransactionTest` covers it).
- Invoice creation currently uses `beginTransaction` around header + lines (confirmed in Invoice model).
- Payment recording in `DebtController` writes to `payments` and updates `invoices.debt_amount` **outside** a transaction in some paths — noted as **Risk R-045 (new)**.
- Stock is modelled by `products.stock_quantity` only; no ledger yet (Phase 03 design: `stock_movements` in migration 022).

## 6. Target shape (NOT implemented yet — for Phase 06.3)

- `App\Services\InvoiceService` — orchestrates create / confirm / cancel / duplicate; takes DTO; opens tx; delegates to `Invoice` model for persistence; emits `ActivityLogger` entries.
- `App\Services\PaymentService` — orchestrates recordPayment with idempotency-key check + FOR UPDATE on invoice; delegates to `Payment` model (not yet extracted from Invoice).
- `App\Services\DebtService` — read-only aggregations for debt dashboards.
- `App\Services\InvoiceCalculationService` — pure calculation (subtotal, discount, total, debt); money as `string` passed to `bcadd/bcsub/bcmul`; no float.
- Controllers slim down to: parse → validate → call service → render.

No new DB migration is required to carry out the refactor itself. The refactor is pure Phase 06.3 engineering work.

## 7. Open concerns captured for later phases

- No `payments.idempotency_key` filtered UNIQUE yet (planned migration 027).
- No row-level period lock (planned migration 029).
- No stock ledger (planned migration 022).
- Invoice debt is materialised and app-maintained, not DB-generated — invariant I-07.
