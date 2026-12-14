# PROJECT STATUS

Single-page live view. Update at the end of every work session.

## Snapshot

- **Date of last update:** 2026-12-14 (**PHASE 07.6 COMPLETE (local scratch) — FINAL QUALITY GATE for Phases 07.1–07.5.** Combined business-scenario E2E (`phase07_final_verify.js`, **18/18 PASS, net404=0**, Playwright trace saved) drives one real-Chrome flow through every phase: client→product→sale-on-debt-with-discount(5×1000−500=4500)→payment(2000)→UI partial-return(2 units, prorated credit 1800)→UI advance-deposit(1000)→UI advance-allocate(700, invoice reaches paid/debt 0)→new sale(paid in full)→акт сверки(closing balance 0.00, UI no-reload)→PDF→R-075 negative check→tenant isolation (second company gets 404 on first company's data). Confirmed along the way: stock deltas exact, debt deltas exact, discount proration correct, double-click idempotency (same invoice id + duplicate flag), cash_in Δ excludes advance_use. **R-075 hardened**: `CashRefundService` and `ReturnService`'s `cash_refund` overflow path now hard-refuse `method='cash'` (`ERR_KASSA_UNVERIFIED`, 422) in the service AND the UI (no "Наличные" option in the refund-method select, client-side block too) — till balance cannot be verified without plan-029's `cash_accounts`/`cash_movements`, so the app never pretends to check it; refunds must go through card/bank/transfer/other. **Migration readiness for a clean staging DB verified by static analysis**: `bin/migrate.php`'s out-of-order guard only triggers when the `migrations` table already holds higher-numbered entries — a pristine DB has none, so 001→018, 027(+`.pre.php` hook), 027b, 027c, 027d, 028 apply in plain alphabetical order with **no `--allow-out-of-order` flag needed**; the `scratch_only/` subdirectory is correctly excluded from the glob. **Release hygiene fix (R-076, staged, not deployed)**: `.github/workflows/deploy.yml`'s release-archive rsync now excludes `tools/`, `bin/smoke_*.php`, `bin/test_*.php`, `bin/_neg_*.php`, `.e2e-db-credentials`, `.env.e2e`, `.env.test` — defense-in-depth on top of the existing fail-closed `_e2e_guard.php`. Full regression: PHPUnit **124/124, 402 assertions** (2 new R-075 tests), all 7 smoke PASS, concurrency 2/2, fail-closed guard 10/10, `sale_lifecycle` 17/17, `returns_lifecycle` 13/13, `debt_management` 15/15, `advances_lifecycle` 21/21 (+1 R-075 negative test), `reports_verify` 16/16 (+1 R-075 negative test), combined final 18/18. Main DB untouched (`savfin_e2e` still Access-denied on `nakladna_db`; no CREATE DATABASE privilege either, confirmed). Bot, webhook, CRM «Уют» untouched. No commit/push/deploy performed.) Previous: **PHASE 07.5 COMPLETE (local scratch)** — Sales/Debt/Advance Reports + Reconciliation + 07.4 UI closure. New `ReportService` (salesReport/returnsReport/debtReport/advanceReport/reconciliation) + `ReportController` + `/reports` page with date/client/status filters; акт сверки (per-client reconciliation ledger, opening/closing balance) loads in-page via `/api/reports/reconciliation/{id}` and exports as PDF via `PdfService::generateReconciliation`. Cash split surfaced on the page: cash_in / cash_out / net_cash / return_credit / advance_use, each counted exactly once (`cash_out` = Σ|negative `reversal`/`cash_refund` rows|, never double-counted with `cash_in`). Closed the 07.4 UI gap: `/debts/{clientId}` now has a real "Внести аванс" form + "Списать аванс" button (both wired to `/api/advances`); `/invoices/{id}` return form now has the `overflow_strategy` radio (refuse/advance/cash_refund) with confirmer dropdown + reason field, client-side validated before the real second-employee confirmation is required server-side. New routes: GET `/reports`, GET `/api/reports/summary`, GET `/api/reports/reconciliation/{clientId}`, GET `/reports/reconciliation/{clientId}/pdf`. Playwright `reports_verify.js` **15/15 PASS, net404=0** — real Chrome clicks through deposit, allocate, and a full cash-refund overflow return with a seeded second employee as confirmer. Full regression green: PHPUnit **122/122** (unchanged — no new unit surface, UI+report queries only), `sale_lifecycle` 17/17, `returns_lifecycle` 13/13, `debt_management` 15/15, `advances_lifecycle` 20/20. **R-075 opened**: kassa/cash-account running-balance control (separate from per-client reconciliation) is out of scope — `cash_accounts`/`cash_movements` is Phase 09/10 schema (plan-029); this phase's cash split is a payments-ledger view, not a company-wide till. Main DB untouched (`savfin_e2e` still Access-denied on `nakladna_db`), bot, webhook, CRM «Уют» untouched.) Previous: **PHASE 07.4 COMPLETE (local scratch)** — Client Advances & Cash Refunds. New `AdvanceService` (`deposit` / `allocate` / `balanceForClient`) + `CashRefundService::issue` (second-user confirmer + ≥3-char reason + REF-xxxx numbering) + `ReturnService::create` now accepts `overflow_strategy ∈ {refuse, advance, cash_refund}` for R-072. Scratch migration `027d_advances_refunds.sql` adds `client_advances`, `advance_allocations`, `cash_refunds`, extends `payments.source` enum with `advance_use` + `cash_refund`, adds `payments.advance_id` / `payments.cash_refund_id` / `companies.next_refund_number`, seeds `advances.manage` + `payments.refund` permissions. Dashboard `total_cash_in` now excludes `advance_use` (ledger-only); `cash_refund` stays included as negative outflow. New routes POST `/api/advances`, POST `/api/advances/{id}/allocate`, GET `/api/clients/{id}/advances`, POST `/api/cash-refunds`. Playwright `advances_lifecycle_verify.js` **20/20 PASS, net404=0** across Scenarios A (advance after return) + B (cash refund) + C (safety). PHPUnit **122/122, 400 assertions, 0 skip** (13 new in `AdvanceServiceIntegrationTest`). Regression green: sale_lifecycle 17/17, returns 13/13, debt 15/15. **R-072 closed**, **R-074 opened** (main-DB deploy of 027d + perm seeds). Main DB, `savfin_e2e` lacks access to `nakladna_db` (verified Access denied), bot, webhook, CRM «Уют» untouched.) Previous: **PHASE 07.3 COMPLETE** — Debt & Payments Management. `PaymentService::applyMulti` (FIFO multi-invoice allocation with `batch_id`), `PaymentService::reverse` (sibling negative-amount row + `uq_payments_reverses_single` + `source='reversal'` — original never deleted), new `invoices.status='returned'`, `payments.adjust` permission (owner+admin). Migration 027c scratch-only. New routes `POST /api/debts/apply`, `POST /api/payments/{id}/reverse`. Playwright `debt_management_verify.js` **15/15, net404=0**. PHPUnit **109/109, 369 assertions, 0 skip**. All **7 smoke**, concurrency, guard, sale_lifecycle 17/17, returns 13/13 green. R-072 (credit>debt) still Open — owner approved BOTH paths for 07.4 (advance + cash refund). Main DB, bot, webhook, CRM «Уют» untouched.) Previous: **PHASE 07.2 FINAL** — financial-split metrics (`total_cash_in` vs. `total_paid` vs. `total_return_credit`) on `/api/dashboard/summary`; minimal inline return form on `views/invoices/show.php` (sold / already-returned / input / «повреждён»); migration-numbering conflict resolved via MIGRATION-PLAN.md register — legacy plan-028 renumbered to 032; `--allow-out-of-order` is no longer a standing permission. Playwright `returns_lifecycle_verify.js` **13/13, net404=0** via real UI form (not API). PHPUnit **102/102, 337 assertions, 0 skip**. **All 7 smoke scripts** (`invoice`, `logo`, `mvp`, `qr`, `roles`, `settings`, `subscription`) PASS. R-071 closed. R-072 (credit>debt) open per owner decision.) Previous: **PHASE 07.2 COMPLETE** — Full & Partial Returns. New `ReturnService` + `ReturnController` + 3 API routes; scratch-only migration `027b_returns.sql` ships `returns`, `return_items`, `payments.source`, `payments.return_id`, `companies.next_return_number`. Discount proration, restock-intact / log-damaged, synthetic `source='return_credit'` payment row, permanent idempotency, atomic FOR-UPDATE tx, over-return refused, credit>debt refused (until advances/D-030 arrive). New Playwright `returns_lifecycle_verify.js` — **13/13 PASS, net404=0**; new PHPUnit `ReturnServiceIntegrationTest` **5/5**; totals **102 PHPUnit, 337 assertions, 0 skip**. Regression green (sale_lifecycle 17/17, runner 18/18, concurrency 2/2). Main DB, bot, webhook, CRM «Уют» untouched.) Previous: **PHASE 07.1 COMPLETE** — Sales & Invoice Lifecycle. Two correctness bugs closed: (a) draft invoices no longer decrement stock or create debt (I-04 enforced in `Invoice::save`/`insertItemsAndAdjustStock`); (b) `Invoice::cancel` now refuses when Σ payments > 0 (SM-01). Migration **028_invoices_due_date** applied to scratch only (adds `invoices.due_date DATE NULL` + `idx_invoices_company_due`); service, controller, view wired with safe column-presence probe so main DB continues to work without the column. New Playwright suite `sale_lifecycle_verify.js` — 17/17 PASS, net404=0 — real browser creates client «Мастерок», product «Радиатор» (stock=100, sale=500), covers draft invariant, confirm→debt, partial→full payment, document discount, double-click idempotency, cancel-unpaid allowed, cancel-paid refused, PDF+QR, close+reopen, mobile 390 viewport. PHPUnit **97/97** (2 new tests for the two invariants). Smoke + concurrency 1/2 + full-cycle runner 18/18 green. Main DB, restore DB, GitHub, bot, webhook, CRM «Уют» untouched.) PHASE 06 verdict kept: scratch-router `public/assets/*` MIME fix, 7 suites 116/116 across 3 viewports + HTTPS + Telegram + RBAC + session + full cycle; backend **95 → 97 PHPUnit + 7 smoke + 2 concurrency + 10 guard + 12 migration-027 + 14 migration-safety** all green; prod 027 migration remains owner-gated.
- **Working name:** SAVFIN Wholesale (internal). Deployed name: Nakladna Cloud.
- **Branch:** `master` at `9b3a8caf9ba803915cfb33b0f21636e7c7cea5bb`.
- **Current phase:** **PHASE 04 — Design System (complete-pending-owner-sign-off)**. 8 design docs delivered. Local server running on `localhost:8000` (PID 1975).
- **Next phase (gated):** Phase 05 — Image Mockups. **DO NOT START AUTONOMOUSLY.**
- **Production touched this session:** NO (read-only probes only).
- **GitHub touched this session:** NO (no push, no secret change).
- **DB touched this session:** NO (migrations 014–018 were applied in the previous Recovery session; no further changes).

## Phase statuses

| Phase | Status | Notes |
|---|---|---|
| 00 Pre-flight (Recovery & Stabilization) | DONE (local) | Patches on disk, not deployed. |
| 01 Product Requirements | READY FOR SIGN-OFF | Reconciled: 7 I / 7 P / 13 PL = 27. Four docs aligned. |
| 02 Business Logic | COMPLETE PENDING SIGN-OFF | 7 domain docs + 60 test specs; decisions D-023..D-040; D-002 and D-004 ACCEPTED; 9 PROPOSED still awaiting owner. |
| 03 DB Architecture | COMPLETE PENDING SIGN-OFF | 7 DB docs; 18 existing + 32 new = 50 tables; 13 planned migrations (019→031); invariants I-01..I-20; test-to-DB mapping (60 tests). |
| 04 Design System | COMPLETE PENDING SIGN-OFF | 8 design docs; 30 component specs; 58 screens; 85 mockups planned; D-041..D-052 ACCEPTED. |
| 05 Image Mockups | PARTIAL (owner-approved reduction) | Mockups from Phase 05.1 (A-01 spec + prompt) accepted; rest deferred to UI/UX Redesign (D-053). |
| 06 Core Stabilization | IN PROGRESS (service layer + permanent idempotency complete; UI E2E + rate limiting still pending) | PHPUnit **91 · 89 OK · 1 skip · 1 incomplete**; smoke 7/7; deterministic concurrency 2/2 (incl. same-key concurrent → one row, same `payment_id`, replay flag); fault-inject rollback PASS. Done: QR public-leak, webhook fail-closed, InvoiceService across all 10 mutating InvoiceController call sites, PaymentService with FOR UPDATE, **permanent idempotency probe inside tx for payments; `PDOException` 23000 replay for invoices**, scratch-DB `UNIQUE (company_id, idempotency_key)` on invoices (migration `019b`) and payments (`019a`). Open: 13-step UI E2E (DOM-driven), real main-DB migration 027 for payments+invoices UNIQUE, rate limiting, router 405. |
| 05 Image Mockups | BLOCKED | Needs Phase 04. |
| 06 Core Stabilization | BLOCKED | Needs Phase 05. Patches ready locally. |
| 07–18 | BLOCKED | Linear dependency chain. |

## Key metrics

| Metric | Value |
|---|---|
| Total FRs defined | 27 |
| FRs IMPLEMENTED | 7 (FR-01, 02, 04, 11, 20, 22, 23) |
| FRs PARTIAL | 7 (FR-03, 05, 10, 12, 19, 24, 26) |
| FRs PLANNED | 13 (FR-06, 07, 08, 09, 13, 14, 15, 16, 17, 18, 21, 25, 27) |
| Migrations applied (local) | 18 / 18 |
| Migrations applied (production) | **NOT VERIFIED** |
| PHPUnit CI tests | 6 PASS |
| Smoke scripts | 6 PASS |
| E2E (local HTTP+SQL) | S-DEBT-01 PASS, S-ISO-01 PASS |
| E2E (real browser) | **NOT VERIFIED** |
| Open HIGH risks | 3 (R-001, R-002, R-003) |
| Open OPEN decisions | 13 PROPOSED (D-001, D-005, D-006, D-007, D-009, D-019, D-020, D-021, D-023, D-026, D-029, D-037, D-039) |
| ACCEPTED decisions in Phase 03 | D-003 (TJS), D-008 (negative stock blocked), D-012 (super-admin impersonation OFF), D-013 (daily backup), D-015 (ru/tj) |
| Tables designed | 18 existing + 32 new = 50 |
| Migrations planned | 13 (019 → 031) |
| Local server | `php -S localhost:8000 -t public` (PID 1975) — LEFT RUNNING |
| Real browser E2E | **NOT VERIFIED** (CLI-only environment; owner's manual check required) |

## Open items blocking Phase 02

1. Resolve **D-002** (stock cost method) — default proposal: moving average.
2. Resolve **D-004** (fiscalization) — can be a note, not a blocker, if owner accepts deferral.
3. Owner review of PRD and FR status.

## Open items blocking Phase 06 (stabilization deploy)

- **R-001:** set GH Secrets per `docs/DEPLOY.md`.
- **R-002/R-003:** owner approval to deploy the stabilization patch.
- Pre-deploy: full `mysqldump` of production DB.
- Pre-deploy: snapshot of production `.env` and verify header behavior behind Hostinger hCDN.

## Changelog of this session (PHASE 01)

- Created `CLAUDE.md` — rules of engagement.
- Created `docs/MASTER-PLAN.md` — phases 01–18 with gates.
- Created `docs/PRODUCT-REQUIREMENTS.md` — 27 FRs, principles, scenarios.
- Created `docs/CURRENT-STATE.md` — observed state, test outcomes, known problems.
- Created `docs/FEATURE-MATRIX.md` — module × FR cross-table.
- Created `docs/ROADMAP.md` — milestone outcomes.
- Created `docs/DECISIONS.md` — 22 initial decisions, 2 OPEN.
- Created `docs/RISK-REGISTER.md` — 20 initial risks, 3 HIGH open.
- Created `docs/QUALITY-GATES.md` — matrix of checks per phase.
- Created `docs/PROJECT-STATUS.md` — this file.

## Changelog of this session (PHASE 02)

- Reconciled FR counts across 4 docs: **7 IMPLEMENTED / 7 PARTIAL / 13 PLANNED = 27**.
- Created `docs/BUSINESS-LOGIC.md` (first draft; now an index per Phase 02.1).
- Appended decisions `D-023`…`D-029` to `docs/DECISIONS.md`.

## Changelog of this session (PHASE 02.1)

- Accepted D-002 **Moving Weighted Average Cost (WAC)**.
- Accepted D-004 **fiscalization deferred, architecture-ready** (hook via `fiscal_events`).
- Superseded D-025; accepted D-030 **advance = first-class financial operation, not a pseudo-invoice**.
- Accepted D-024 **two-tier idempotency**: volatile 24 h cache + permanent resource `idempotency_key` — financial idempotency NEVER expires.
- Appended D-031…D-040 (payment append-only, invoice numbering scope, negative stock default, historical cost rules, return damaged vs intact, agent shortage/surplus, line discount, units & packs, period close, gross vs net profit).
- Reduced BUSINESS-LOGIC.md to **index + conventions + invariants + error codes** (single source of truth).
- Created 7 new documents under `docs/`:
  - `STATE-MACHINES.md` — all 12 state machines (SM-01…SM-12) in one place.
  - `INVENTORY-LOGIC.md` — WAC, units, packs, reserves, write-offs, counts, suppliers. 4 invariants I-INV-01..04.
  - `SALES-AND-DEBT-LOGIC.md` — trade models, debt, payment application, advances, returns intact/damaged/proportional discount. 6 invariants I-SAL-01..06.
  - `AGENT-LOGIC.md` — van sales, settlement, shortage/surplus. 5 invariants I-AGT-01..05.
  - `FINANCIAL-LOGIC.md` — cash ledger, expenses, transfers, gross/net profit, two-tier idempotency, fiscal hook, period close hook. 6 invariants I-FIN-01..06.
  - `ROLES-PERMISSIONS.md` — 60+ permission slugs; default matrix × 6 roles; isolation rules. 4 invariants I-ROLE-01..04.
  - `BUSINESS-TEST-SCENARIOS.md` — **60 test specifications** (BAT-001 mandatory with full arithmetic; 12 INV, 6 SAL, 5 DEBT, 4 ADV, 6 RET, 5 AGT, 5 FIN, 3 SUB, 3 ISO, 3 CONC, 3 IDEMP, 2 PERM, 3 BAT).
- Updated `RISK-REGISTER.md` with R-021..R-029.
- Updated `QUALITY-GATES.md`: Phase 02 row gates checked.

## Sign-off

- [ ] Owner has read and approves PHASE 01 deliverables.
- [ ] Owner has read and approves PHASE 02 deliverables (`docs/BUSINESS-LOGIC.md`).
- [ ] Owner resolves D-002 (cost method: default moving average).
- [ ] Owner decides D-004 (fiscalization: defer or research track).
- [ ] Owner authorizes start of PHASE 03 — Database Architecture.

## Changelog of this session (PHASE 03)

- Local app started: `php -S localhost:8000 -t public` (PID 1975). Routes probed: `/`, `/health`, `/mini-app`, `/auth/login`, `/admin`, `/bot/webhook`, mock login — all 200/302 as expected.
- Local DB isolation re-verified: `nakladna_db` on port 3308, `APP_ENV=local`, empty `TELEGRAM_BOT_TOKEN`.
- Audited 18 existing migrations; captured live `SHOW CREATE TABLE` for every table.
- Flipped five PROPOSED decisions to ACCEPTED: D-003 (TJS), D-008 (non-negative stock), D-012 (super-admin impersonation OFF), D-013 (daily backup), D-015 (ru/tj).
- Delivered 7 Phase 03 docs: `DATABASE-ARCHITECTURE.md`, `DB-SCHEMA.md`, `DATABASE-ERD.md`, `DATA-DICTIONARY.md`, `MIGRATION-PLAN.md`, `DATABASE-INVARIANTS.md`, `TRANSACTION-STRATEGY.md`.
- Added test-to-DB mapping (60 tests → tables / tx / invariants) in `BUSINESS-TEST-SCENARIOS.md` §16.
- Added R-030..R-035 (stock drift, Mojibake, FK cascade, strict mode, transfer deadlock, cost-unknown reports).
- Updated QUALITY-GATES Phase 03 row.
- No SQL DDL executed. No production, GitHub, webhook, token, or «Уют» changes. Local server left running for owner's manual check.

## Sign-off (PHASE 03)

- [ ] Owner has read `docs/DATABASE-ARCHITECTURE.md`.
- [ ] Owner approves 32 new tables and the cutover plan (`docs/MIGRATION-PLAN.md`).
- [ ] Owner approves invariant set I-01..I-20.
- [ ] Owner approves transaction/lock strategy (append-only + two-tier idempotency + fixed lock order).
- [ ] Owner authorizes start of PHASE 04 — Design System.

## Changelog of this session (PHASE 04)

- Delivered 8 Phase 04 documents: `DESIGN-SYSTEM.md`, `DESIGN-TOKENS.md`, `UI-COMPONENTS.md`, `UI-SCREENS.md`, `NAVIGATION-MAP.md`, `RESPONSIVE-STRATEGY.md`, `UX-FLOWS.md`, `IMAGE-MOCKUP-PLAN.md`.
- Defined complete token set (palette with AA/AAA contrast verified, typography, spacing, radius, shadow, breakpoints, z-index, motion).
- Specified 30 components and 58 screens (28 CRM + 10 Mini App + 10 Super Admin + 10 Marketing).
- Mapped all 27 FR to screens (coverage check in UI-SCREENS §F).
- Added decisions D-041..D-052 ACCEPTED.
- Added risks R-036..R-040.
- Updated QUALITY-GATES Phase 04 row.
- No code/CSS/JS/SQL/UI changes. Local server left running. Production/GitHub/webhook/token/«Уют» untouched.

## Sign-off (PHASE 04)

- [ ] Owner approves palette (`#16845B` / `#142B25` / `#22C58B`) and token scales.
- [ ] Owner approves 30 component specs and 58 screen specs.
- [ ] Owner approves 85-mockup plan for Phase 05.
- [ ] Owner authorizes start of PHASE 05 — Image Mockups.

## Changelog of this session (PHASE 05.1 — Mockup Preparation)

- Verified consistency between `UI-SCREENS.md` (58 screens) and `IMAGE-MOCKUP-PLAN.md` (85 images). No gaps.
- Delivered `docs/MOCKUP-REGISTRY.md` — canonical 85-row registry (IMG-001…IMG-085), with ID / file / size / theme / priority / state.
- Delivered `docs/MOCKUP-A01-SPEC.md` — full technical brief for the first mockup (A-01 Dashboard, 1920×1080 + 1366×768 adaptation): sidebar, header, KPI, charts, lists, arithmetic consistency, colour and typography specs, "no" list, acceptance criteria.
- Included a self-contained **English image-generation prompt** inside the spec (§15), with Russian UI text preserved verbatim.
- Mobile-redirect vs web-auth contradiction reviewed (§17): no real conflict, but RESPONSIVE-STRATEGY §1 wording "redirect" should be softened to "read-only + banner" — pending owner confirmation, not auto-patched.
- Listed 7 owner-approval items (D-OWNER-01…07) that were **NOT auto-accepted**.
- **No PNG rendered.** Any claim of "images ready" would be false.
- Local server `localhost:8000` (PID 1975) still running. No code/DB/webhook/token/«Уют» changes.

## Sign-off (PHASE 05.1)

- [ ] Owner confirms 85-mockup registry is complete and correctly prioritized.
- [ ] Owner approves `MOCKUP-A01-SPEC.md` in detail (numbers, labels, palette, prompt).
- [ ] Owner decides D-OWNER-01…07.
- [ ] Owner confirms "soft-redirect + banner" wording for mobile CRM; RESPONSIVE-STRATEGY to be patched.
- [ ] Owner authorizes rendering the first batch of Must-priority mockups (Phase 05 proper).

## Changelog of this session (PHASE 06 — initial stabilization pass)

- Phase 05 scope reduction recorded: owner-approved. See D-053. MASTER-PLAN Phase 05 marked PARTIAL; full 85-mockup batch deferred to UI/UX Redesign.
- Git state: branch `master` at `9b3a8ca`. **All uncommitted work preserved.** 8 pre-existing modified files + 36 untracked docs remain unchanged by this session.
- Local DB backup created: `backups/phase-06-prep/nakladna_db_pre-phase06.sql` (17 tables + meta). `.gitignore` already excludes backups and `.sql`.
- PHPUnit baseline captured: **2 failures**. Both fixed this session:
  - `InvoiceQrCodeTest::testPublicLookupReturnsSafeFieldsOnly` → genuine data-exposure bug fixed in `InvoiceQrCode.php` + `InvoiceController.php` (public page no longer returns `company_id`).
  - `HealthTest::testHealthShowsProductionEnvironment` → environment-coupled test; rewritten to validate the field exists and is one of the valid env strings.
- `TelegramBotController::handle` webhook secret validation made **fail-closed**: empty expected secret in production → always 403; `hash_equals()` used for timing-safe comparison.
- All 67 PHPUnit tests OK (9 pre-existing skips).
- All 7 smoke scripts PASS.
- Local server `localhost:8000` → `/health` → HTTP 200.
- CHANGELOG.md created with full Phase 06 entry.
- RISK-REGISTER: R-041, R-042 closed; R-043 added for the remaining broad Phase 06 scope.
- QUALITY-GATES: Phase 06 row updated with partial state.

### What this session did NOT do (flagged NOT VERIFIED)

- Backend service-layer refactor.
- Migrations 019+ (not executed).
- Real-browser E2E (CLI-only session).
- Rate limiting, concurrent-write regression tests, Mojibake clean-up.

### Not touched

Production, GitHub, webhook/token, GH Secrets, GH Actions, «Уют» CRM, `.env`, deploy. No commit, no push.

## Sign-off (PHASE 06 — initial pass)

- [ ] Owner reviews CHANGELOG.md and accepts the surgical fixes.
- [ ] Owner authorizes a scoped follow-up for the remaining Phase 06 items (service layer, migrations 019+, real-browser E2E).
- [ ] **DO NOT start PHASE 07 autonomously.**

## Changelog of this session (PHASE 06.1 — Backup, Restore & Test Environment)

- Backup root `backups/phase-06.1/20261213T103039Z/` (~2.3 MiB) with SHA256 manifest, source tarball (239 files), DB dump (17 tables + migrations), env copies, git diff/status/head.
- Real DB restore into `nakladna_restore_test` without `--force`: exit 0; row counts and content checksums match original; original DB unchanged.
- Source backup verified: tarball SHA256 matches manifest; previous Phase 06 uncommitted edits preserved byte-for-byte.
- Isolated test environment: `.env.test` (gitignored); port 8001 confirmed launchable with override DB; cleanly stopped afterward.
- Browser capability: Chrome + Edge + Node 24 + npm 11 present; headless Chrome fetch of `/health` → OK. Playwright **NOT installed**; adding it requires owner approval (R-044).
- PHPUnit (final): **67 total · 58 OK · 0 failed · 9 skipped**. Smoke: **7/7 PASS**.
- Local server `localhost:8000` (main) still running.
- No commit, no push, no `git reset`/`checkout --`, no production/GitHub/webhook/token/«Уют» changes.

## Sign-off (PHASE 06.1)

- [ ] Owner acknowledges backup location and SHA256 manifest.
- [ ] Owner approves `nakladna_restore_test` as the standing restore-drill target.
- [ ] Owner decides Playwright install (R-044).
- [ ] Owner authorizes start of PHASE 06.2.

## Changelog of this session (PHASE 06.2 — Backend audit, Playwright, skip-tests fixes)

- **Architecture audit** delivered: `docs/ARCHITECTURE-AUDIT.md` — 18 controllers, 10 models, 5 services, route snapshot, duplication candidates, DB-tx observations, target service shape. **No code moved.**
- **Playwright installed** (`playwright-core@1.56.0`) in `tools/browser/` only, no bundled browsers; drives host Chrome. New runner `tools/browser/runner.js` enforces local BASE_URL, runs minimal E2E against port 8001 + `nakladna_e2e_scratch` DB.
- **E2E real browser (headless Chrome)** PASS for 5 basic steps (health, landing, login page, mock-login, dashboard). 4 screenshots saved to `tools/browser/screenshots/`. JSON report at `tools/browser/reports/e2e-report.json`. The full 12-step cycle (invoice + 3 payments + PDF/QR + cross-tenant) is **NOT IMPLEMENTED** in the runner — honest failure, not hidden.
- **9 previously-skipped PHPUnit tests root-caused**: 8 were IPv4/IPv6 mismatch (`127.0.0.1` vs `localhost`) and 1 was production-only assertion. Tests now run against `localhost:8000`; final suite = **65 OK · 1 Skipped (prod-only, correct) · 1 Incomplete (needs real Telegram token, covered by unit test)**.
- Smoke: 7/7 PASS.
- Main server `localhost:8000` stayed live; test server on 8001 cleanly stopped.
- Risks: R-044 closed; new R-045 (payment tx gap), R-046 (router 405), R-047 (full E2E unfinished).
- No commit/push/reset. No production/GitHub/webhook/token/«Уют» changes. No service-layer code moved. No migration executed.

## Sign-off (PHASE 06.2)

- [ ] Owner reviews `ARCHITECTURE-AUDIT.md` and approves the target service shape for Phase 06.3.
- [ ] Owner accepts the limited Playwright scope (5-step basic) and schedules the 12-step cycle for 06.3 or 06.4.
- [ ] Owner acknowledges R-045 (payment transaction gap) and approves fix in 06.3 as blocker before Phase 07.
- [ ] Owner authorizes start of PHASE 06.3.

## Changelog of this session (PHASE 06.3 — Service Layer & Financial Integrity, partial)

- **Services created:** `InvoiceCalculationService` (pure bcmath) and `PaymentService` (atomic `recordPayment` with `SELECT ... FOR UPDATE`). R-045 closed on the DebtController path.
- **Wiring:** `DebtController::pay` now delegates entirely to the service (65 lines removed). `InvoiceController` + `TelegramBotController` still need re-wiring — deferred to 06.4.
- **Scratch-only migration:** `database/migrations/scratch_only/019a_payments_idempotency.sql` adds `payments.idempotency_key` + filtered unique on scratch DB only. Main DB and `nakladna_restore_test` untouched. Full roll-in belongs to migration 027.
- **Tests:** +10 integration tests (`PaymentServiceIntegrationTest`) covering the full 5000→2000→1000→2000 cycle, zero/negative/overpay/cross-tenant/cancelled/replay/conflict/rollback/invariant. All PASS on scratch DB.
- **Concurrency:** `bin/test_concurrent_payments.php` uses two parallel OS processes with distinct PDO connections on the same invoice. Only one 3000 payment persists; final debt 2000; no duplicate.
- **Full 13-step Playwright UI E2E: NOT DONE.** Honest status — the runner was not extended with form-driven creation flows this pass. R-047 remains Open.
- PHPUnit: **75 OK · 1 Skipped · 1 Incomplete** (77 total). Smoke: 7/7 PASS. Main server 8000 still live.
- No production/GitHub/webhook/token/«Уют» changes. No commit/push/reset. Uncommitted work preserved.

## Sign-off (PHASE 06.3)

- [ ] Owner reviews `PaymentService` + `InvoiceCalculationService` and confirms the API shape.
- [ ] Owner accepts the honest "partial 06.3" status: DebtController path is production-safe; other controllers remain on the old path until 06.4.
- [ ] Owner authorizes Phase 06.4 (wire remaining controllers + full UI E2E + rate limiting).
- [ ] **DO NOT start PHASE 06.4 autonomously.**

## Changelog of this session (PHASE 06.2 / 06.3 completion pass)

- **InvoiceService** created. `cancel/apiCancel` and `destroy/apiDelete` in `InvoiceController` now share one implementation (4 call sites consolidated). No regression: 76 PHPUnit OK + 7/7 smoke.
- **PaymentService fault-injection hook** `::$faultAt` added. New `testRollbackAfterPaymentInsertLeavesNoOrphan` throws after `INSERT payments` but before `UPDATE invoices`, proves rollback leaves no orphan row and invoice is unchanged, then succeeds on retry.
- **Deterministic concurrent payment test** (`bin/test_concurrent_payments.php`) rewritten with a file-based barrier. Two scenarios PASS:
  - 2 × 3000 TJS against 5000 TJS → exactly one `OK` and one `OVERPAYMENT`; final debt 2000, payments count 1.
  - 2 × 3000 TJS with the same idempotency key → one `OK`, one safe rejection; payments count 1.
  Independent OS processes and PDO connections; no `INVOICE_NOT_FOUND` from racing seed anymore.
- **DB compatibility**: `PaymentService` detects the `payments.idempotency_key` column at runtime and still enforces volatile idempotency when the column is absent — no silent downgrade. Confirmed `nakladna_db` still has no such column.
- **Playwright 13-step UI E2E — NOT IMPLEMENTED.** Precise blocker in CHANGELOG.
- No production/GitHub/webhook/token/«Уют» changes. No commit/push/reset. Uncommitted work preserved.
- Phase 06.2 and 06.3 remain IN PROGRESS in this status, per prompt §7.

## Sign-off (PHASE 06.2 / 06.3 completion pass)

- [ ] Owner reviews `InvoiceService` and accepts the cancel/soft-delete consolidation shape.
- [ ] Owner acknowledges rollback fault-injection + deterministic concurrency outcomes.
- [ ] Owner accepts that 13-step UI E2E, `InvoiceController::store/apiStore` consolidation, and migration-027 permanent idempotency remain as scoped work for Phase 06.4.
- [ ] **DO NOT start PHASE 06.4 autonomously.**

## Changelog of this session (PHASE 06.3 — InvoiceService::create/update/duplicate)

- Extended `InvoiceService` with `create`, `update`, `duplicate`. All 10 invoice-mutating controller call sites (create/update/duplicate/cancel/delete × web+api) now flow through `InvoiceService`. 0 direct `ActivityLogger::log('invoice_*')` calls left in `InvoiceController`.
- Tenant isolation preserved (model checks `clients.company_id` and `products.company_id` — cross-tenant rejected by `Клиент не найден` / `Товар не найден`). Verified by new tests.
- Atomicity: invoice header + items + stock + initial payment live inside one model-level transaction. Rollback on bogus `product_id` leaves no invoice row (verified by test).
- Initial payment (POST `paid_amount`) still flows inside the model tx — no nested-tx conflict with `PaymentService`, which is used for all **subsequent** payments.
- Web/API compatibility: routes, response bodies, CSRF, permission middleware, redirect/JSON paths — all unchanged.
- New: `tests/InvoiceServiceIntegrationTest.php` — 9 integration tests on scratch DB; all PASS.
- PHPUnit: **87 total · 85 OK · 1 skip · 1 incomplete** (+9 from this pass). Smoke 7/7. Concurrency 2/2. Main server 8000 live.
- No main-DB / production / GitHub / webhook / token / «Уют» changes. No commit/push/reset.

## Sign-off (PHASE 06.3 — InvoiceService::create/update)

- [ ] Owner reviews `InvoiceService` final shape and confirms Web/API parity.
- [ ] Owner acknowledges `invoices.idempotency_key` is already in main DB (shown by `SHOW COLUMNS`), so invoice-create idempotency is already permanent and doesn't need a new migration here.
- [ ] Owner confirms remaining 06.3 work: 13-step UI E2E, migration-027 for payment idempotency, rate limiting.
- [ ] **DO NOT start PHASE 06.4 autonomously.**
