
# CURRENT STATE

Snapshot at the moment PHASE 01 started. All data below is observed, not assumed.

## 1. Git

- **Repository:** `https://github.com/sharifovk659-spec/Nacladna.git`
- **Local branch:** `master`, tracking `origin/main`.
- **HEAD:** `9b3a8caf9ba803915cfb33b0f21636e7c7cea5bb` — same as `origin/main` and `origin/master`.
- **Uncommitted changes (pre-stabilization + stabilization):**
  - `app/Controllers/Admin/AdminDashboardController.php` — admin counters + sub_status fix (stabilization).
  - `app/Controllers/JoinController.php` — pre-existing work.
  - `public/assets/css/main.css` — pre-existing redesign work (+721 lines).
  - `public/index.php` — per-route iframe/cookie policy (stabilization).
  - `views/employees/form.php`, `views/employees/index.php` — pre-existing.
  - `views/join/invalid.php`, `views/join/show.php` — pre-existing.
- **Untracked:** `.env.dev` (safe dev scaffold), `storage/qrcodes/16/` (test data from E2E run).
- **Commits ahead of origin:** 0.
- **Commits behind origin:** 0.

## 2. Backups on disk

Primary stabilization backup: `c:/xampp/htdocs/Nacladna(bot)/_backups_20261212_215643/`.

| File | Purpose | Status |
|---|---|---|
| `code/source.tgz` (973 KB) | Full project snapshot | Extraction verified (161 files) |
| `db/nakladna_db.sql` (30 KB) | mysqldump of local DB | 12 CREATE TABLE, 12 INSERT INTO — **restorability only parsed, not re-imported** |
| `unstaged_patch/unstaged.patch` (52 KB) | Pre-stabilization 6-file diff | `git apply -R --check` OK |
| `unstaged_patch/files/*` | Raw copies | SHA256 match current tree |
| `env.backup` | Production-flavored .env prior to dev switch | 509 B |
| `stabilization.patch` (41 KB) | Diff produced by Recovery & Stabilization | Captured |

**NOT VERIFIED** — a full SQL restore (`mysql < nakladna_db.sql`) into an empty database has not been exercised; it is parsed only. Do that drill in Phase 15.

## 3. Architecture (as-is)

- Front controller: `public/index.php` (Dotenv load, security headers, session, dispatch).
- Router: `app/Core/Router.php` — simple regex with `{param}` captures; supports method override `_method`.
- Controllers: 20 files under `app/Controllers/*` + `app/Controllers/Admin/*`.
- Models: 11 under `app/Models/*` (Client, Company, CompanyUser, EmployeeInvite, Invoice, InvoiceQrCode, Permission, Product, Subscription, User).
- Middleware: 6 files (Auth, Company, CurrentCompany, Owner, Permission, Subscription).
- Services: 6 (ActivityLogger, PdfService, PermissionRegistry, RateLimiter, TelegramAuth, plus Helpers Csrf + Validator).
- Views: 34 files under `views/*`.
- Templating: plain PHP `require` with `ob_start` / `ob_get_clean` and `views/layouts/app.php` shell.
- Config: `config/app.php`, `config/database.php`.
- Entry routes: 1 file, `routes/web.php` (web + API + bot webhook).

## 4. Database

Local DB `nakladna_db` (XAMPP MariaDB 10.4.32, port 3308) **isolated from production**.

Migrations applied: **18 of 18** (001–018, after stabilization).

Tables & row counts (post stabilization, after audit E2E test data):

| Table | Rows |
|---|---|
| `users` | ~14 |
| `companies` | ~14 |
| `company_users` | ~12 |
| `clients` | ~11 |
| `products` | ~11 |
| `invoices` | ~14 (10 live, 4 cancelled+soft-deleted) |
| `invoice_items` | 14+ |
| `payments` | 7 |
| `invoice_qr_codes` | 5 |
| `subscriptions` | 1 (expired trial) |
| `activity_logs` | 2+ |
| `permissions` | 29 |
| `role_permissions` | 93 |
| `company_user_permissions` | 0 |
| `employee_invites` | 0 |
| `subscription_history` | 0+ |

ENUM-s of note:
- `invoices.status` = `draft | unpaid | partial | paid | cancelled`.
- `payments.payment_method` = `cash | card | bank | transfer | other`.
- `company_users.role` = `owner | admin | manager | cashier | accountant`.

## 5. Modules (map to FR)

| FR | Module code | Status |
|---|---|---|
| FR-01 | AuthController, TelegramAuth | IMPLEMENTED |
| FR-02 | OnboardingController, Company model, CompanyMiddleware | IMPLEMENTED |
| FR-03 | DashboardController | PARTIAL |
| FR-04 | ClientController, Client model | IMPLEMENTED |
| FR-05 | ProductController, Product model | PARTIAL (no categories) |
| FR-06 | — | PLANNED |
| FR-07 | — | PLANNED |
| FR-08 | — | PLANNED |
| FR-09 | — | PLANNED |
| FR-10 | InvoiceController, Invoice model | PARTIAL (idempotency unused; stock not linked) |
| FR-11 | DebtController | IMPLEMENTED |
| FR-12 | DebtController::pay + payments table | PARTIAL (no standalone advances) |
| FR-13 | — | PLANNED |
| FR-14 | — | PLANNED |
| FR-15 | — | PLANNED |
| FR-16 | — | PLANNED |
| FR-17 | — | PLANNED |
| FR-18 | — | PLANNED |
| FR-19 | partial via dashboard summary | PARTIAL |
| FR-20 | EmployeeController, PermissionMiddleware, Permission model | IMPLEMENTED (RBAC live locally) |
| FR-21 | — | PLANNED |
| FR-22 | SubscriptionController, Subscription model | IMPLEMENTED |
| FR-23 | SettingsController, ProfileController | IMPLEMENTED |
| FR-24 | ActivityLogger | PARTIAL (coverage incomplete) |
| FR-25 | — | PLANNED |
| FR-26 | Admin/* controllers | PARTIAL |
| FR-27 | — | PLANNED |

**Counts:** 7 IMPLEMENTED (FR-01, 02, 04, 11, 20, 22, 23) + 7 PARTIAL (FR-03, 05, 10, 12, 19, 24, 26) + 13 PLANNED (FR-06, 07, 08, 09, 13, 14, 15, 16, 17, 18, 21, 25, 27) = 27.

## 6. Test results observed in session

- **PHPUnit CI suite:** 6 tests, 13 assertions — PASS.
- **Smoke scripts** (local, with live server): `smoke_mvp`, `smoke_invoice`, `smoke_subscription`, `smoke_settings`, `smoke_roles`, `smoke_qr` — all PASS.
- **End-to-end debt scenario (S-DEBT-01)** on isolated local DB: PASS. 5000 → 2000 → 1000 → 2000 → debt 0, status `paid`. Overpayment attempt of 500 TJS after full-paid: rejected (no new row in `payments`).
- **PDF export** of a test invoice: PASS (HTTP 200, 46 KB, 3 pages, dompdf).
- **QR public share:** `public_uuid` returned; public page HTTP 200.
- **Isolation check (S-ISO-01) on 2 companies:** PASS (404 and no payment inserted on cross-tenant attempt).
- **CSRF guard:** PASS (POST without token → 403).
- **Webhook secret check:** local empty-secret matches (development condition); production 403 on wrong/absent secret.
- **Browser E2E:** **NOT VERIFIED** — automated browser control not available in this session.
- **Telegram Web after header fix:** **NOT VERIFIED** — fix applied locally only; production untouched.

## 7. Production (observed, read-only)

- URL: `https://nakladna.inovaauto.com`, HTTP 200.
- `/health`: `{"status":"ok","database":"connected","environment":"production"}`.
- `/bot/webhook`: HTTP 403 without correct secret (expected).
- Admin: HTTP 200 login page.
- Hosting: Hostinger hCDN (`platform: hostinger`, `panel: hpanel`) in front of PHP 8.2.36.
- Headers observed: `X-Frame-Options: SAMEORIGIN`, `Content-Security-Policy: upgrade-insecure-requests`, `Set-Cookie ...; Secure; HttpOnly; SameSite=Lax`.
- **Version marker:** none exposed; cannot confirm whether production matches `origin/main`.

## 8. Known problems carried into Phase 02+

| Problem | Where | Severity | Owner action |
|---|---|---|---|
| Telegram Web (desktop) iframe blocked by X-Frame-Options | production | HIGH | Approve stabilization deploy |
| Admin counters (3 bugs) | production | HIGH | Approve stabilization deploy |
| GitHub Actions never deployed (secrets missing) | repo settings | HIGH | Set GH Secrets |
| `invoices.idempotency_key` unused by API | code | MEDIUM | Phase 06 wire-up |
| Draft invoices not isolated from reports at code level | code | MEDIUM | Phase 02 formalize |
| Stock not linked to invoice lifecycle | code | MEDIUM | Phase 08 |
| SQL restore not re-imported | backup | LOW | DR drill Phase 15 |
| Full browser E2E coverage | tests | MEDIUM | Phase 16 |
| Fiscalization requirements unknown | regulatory | OPEN | Owner-level inquiry |

## 9. Outstanding verifications

1. Real browser E2E across Chrome/Firefox/Safari/Edge on desktop and phone.
2. Mini App in Telegram Web desktop **after** deploying the header fix.
3. Full `mysql < nakladna_db.sql` restore drill into an empty DB.
4. Production vs. `origin/main` commit identity.
5. Load / concurrency on payment creation.

No feature is marked IMPLEMENTED on these dimensions.
