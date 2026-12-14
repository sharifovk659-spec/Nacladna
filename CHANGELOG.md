# CHANGELOG

All user-visible and developer-visible changes. Newest first.

## 2026-12-14 — Phase 07.6 — Final Quality Gate for Phases 07.1–07.5 (local scratch)

- **Combined business-scenario E2E.** New `phase07_final_verify.js` — one real-Chrome run through client→product→sale-on-debt-with-discount→payment→UI-return→UI-advance-deposit→UI-advance-allocate→new-sale→акт-сверки→PDF, **18/18 PASS, net404=0**, Playwright trace captured to `tools/browser/traces/phase07-final-trace.zip`. Verifies stock deltas, debt deltas, discount proration, idempotent double-click, cash_in exclusion of `advance_use`, tenant isolation (second company → 404), and the R-075 gate end-to-end.
- **R-075 hardened — till-balance safety gate.** `CashRefundService::issue` and `ReturnService`'s `cash_refund` overflow path now hard-refuse `method='cash'` with `ERR_KASSA_UNVERIFIED` (422): there is no `cash_accounts`/`cash_movements` ledger (plan-029) to verify a physical till balance against, so the app refuses rather than pretend to check it. Refunds must use card/bank/transfer/other. UI: the "Наличные" option is removed from the refund-method select entirely; JS blocks submission client-side with an explanatory message; the server is the real gate. New `CashRefundService::VERIFIABLE_METHODS` constant is the single source of truth, referenced by both services.
- **Migration readiness for staging — verified, not changed.** Static read of `bin/migrate.php`: its out-of-order guard compares against the highest-numbered entry already in the `migrations` table; a pristine DB has none, so 001→018, 027(+`.pre.php`), 027b, 027c, 027d, 028 apply in plain sorted order with **no `--allow-out-of-order` flag required**. `scratch_only/` is correctly excluded from the migration glob.
- **Release hygiene (R-076, staged only).** `.github/workflows/deploy.yml`'s release-archive rsync now excludes `tools/`, `bin/smoke_*.php`, `bin/test_*.php`, `bin/_neg_*.php`, `.e2e-db-credentials`, `.env.e2e`, `.env.test` — defense-in-depth on top of the existing fail-closed `_e2e_guard.php` (these scripts already refused outside scratch, but now they also never ship). Not committed or pushed.
- **Tests.** 2 new PHPUnit cases (`testCashRefundMethodCashRefusedKassaUnverified`, `testReturnOverflowCashRefundMethodCashRefused`) — full suite **124/124, 402 assertions**. Updated `advances_lifecycle_verify.js` (21/21, +1 negative) and `reports_verify.js` (16/16, +1 negative) for the method restriction. Full regression: all 7 smoke, concurrency 2/2, fail-closed guard 10/10, `sale_lifecycle` 17/17, `returns_lifecycle` 13/13, `debt_management` 15/15 — all green.
- **Main DB, bot, webhook, CRM «Уют» untouched.** Reconfirmed `savfin_e2e` has neither read access to `nakladna_db` nor `CREATE DATABASE` privilege.

## 2026-12-14 — Phase 07.5 — Sales/Debt/Advance Reports, Reconciliation & 07.4 UI Closure (local scratch)

- **`ReportService`.** `salesReport` / `returnsReport` / `debtReport` / `advanceReport` (date/client/status filters) + `reconciliation` (per-client акт сверки: opening balance, chronological ledger of sales/payments/returns/advance-use/cash-refund, running balance, closing balance). Cash split partitions `payments` exactly once: `cash_in` (real inflows) / `cash_out` (Σ|negative reversal/cash_refund|) / `net_cash` / `return_credit` / `advance_use`.
- **`/reports` page + `ReportController`.** Filters, tiles, per-section tables, in-page акт сверки (loads via `/api/reports/reconciliation/{clientId}`, no reload) + PDF export (`PdfService::generateReconciliation`). New routes: GET `/reports`, GET `/api/reports/summary`, GET `/api/reports/reconciliation/{clientId}`, GET `/reports/reconciliation/{clientId}/pdf`. Linked from `/profile`.
- **07.4 UI gaps closed.** `/debts/{clientId}`: real "Внести аванс" form + "Списать аванс" button, both wired to `/api/advances` endpoints. `/invoices/{id}` return form: `overflow_strategy` radio (refuse/advance/cash_refund) with confirmer dropdown (`CompanyUser::listForCompany`, self excluded) + reason field, validated client-side before the real server-side second-employee check.
- **Tests.** New `reports_verify.js` — **15/15 PASS, net404=0**, screenshots in `tools/browser/screenshots/reports/`. Full regression unchanged and green (PHPUnit 122/122; `sale_lifecycle` 17/17, `returns_lifecycle` 13/13, `debt_management` 15/15, `advances_lifecycle` 20/20).
- **R-075 opened** (later hardened in 07.6): a company-wide kassa running-balance check was explicitly out of scope — no `cash_accounts`/`cash_movements` table exists yet (plan-029); 07.5 ships a per-client reconciliation and a payments-ledger cash split instead, correctly scoped and not presented as a till control.

## 2026-12-14 — Phase 07.4 — Client Advances & Cash Refunds (local scratch)

- **`AdvanceService` (deposit / allocate / balance).** New service manages client-side credit without an invoice. `deposit($company, $client, $amount, $method, $user, $note?, $idem?, $source='deposit')` writes one `client_advances` row; `allocate($company, $advanceId, $invoiceId, $amount, $user, $idem?)` locks both advance and invoice `FOR UPDATE` in one tx, inserts a `payments.source='advance_use'` ledger row (never cash), decrements `remaining`, flips `status='exhausted'` at zero. Fail-closed invariants: positive amount; same client; invoice not cancelled/draft; amount ≤ remaining (`INSUFFICIENT_ADVANCE`); amount ≤ invoice.debt (`OVERPAYMENT`); permanent idempotency via `uq_advances_company_idem` / `uq_alloc_company_idem`; `ActivityLogger` emits `advance_deposit` / `advance_used`.
- **`CashRefundService::issue`.** Explicit cash refund document (REF-xxxx, bumped from `companies.next_refund_number` under `FOR UPDATE`). Requires reason ≥3 chars, a second-user confirmer (different from initiator). Writes a single negative-amount `payments.source='cash_refund'` row + a `cash_refunds` header row + back-fills `payments.cash_refund_id`. Rate-limited 20/60s per {company,user}. Permission `payments.refund` (seeded owner+admin).
- **`ReturnService::create` — `overflow_strategy ∈ {refuse, advance, cash_refund}`** closes R-072. When `total_credit > debt_amount`:
  - `refuse` → pre-07.4 behavior (`ERR_CREDIT_EXCEEDS_DEBT`, no change).
  - `advance` → applies min(credit, debt) to the invoice; parks the overflow in a new `client_advances` row with `source='return_overflow'` and `source_return_id=<ret>`. No cash movement.
  - `cash_refund` → applies min(credit, debt) to the invoice; issues a `cash_refunds` row + REF-xxxx + negative-amount `payments.source='cash_refund'` payment. Requires `refund_confirmed_by != $userId` and `refund_reason` ≥3 chars.
  - Guarantees **no negative debt**, **no negative advance balance**, atomic within one DB tx, idempotent via `ret-overflow:<key>` / `ret-refund:<key>` secondary idempotency namespaces.
- **Schema (scratch only) — `database/migrations/027d_advances_refunds.sql`:** new tables `client_advances`, `advance_allocations`, `cash_refunds`; `payments.source` enum gains `'cash_refund','advance_use'`; `payments.advance_id`, `payments.cash_refund_id`; `companies.next_refund_number`; seeds `advances.manage` + `payments.refund` with grants (owner+admin+manager+cashier, owner+admin respectively). Fully idempotent.
- **Dashboard financial split.** `/api/dashboard/summary` `total_cash_in` now `NOT IN ('return_credit','advance_use')` — `advance_use` is a ledger reallocation, not cash. `cash_refund` stays included as negative outflow so a refund naturally reduces cash_in. `Invoice::cancel` and `ReturnService` paid-vs-returned both extended with `advance_use` in their "exclude-from-real-cash" filter.
- **Routes.** `POST /api/advances`, `POST /api/advances/{id}/allocate`, `GET /api/clients/{id}/advances`, `POST /api/cash-refunds`. CSRF + session + subscription middleware on every POST; permissions `advances.manage` (deposit/allocate) and `payments.refund` (cash refund).
- **Tests.**
  - PHPUnit `AdvanceServiceIntegrationTest` — **13/13, +31 assertions**: deposit + balance, deposit idempotency, allocate partial, exhaustion (`status='exhausted'`), insufficient refused, overpayment refused, allocate idempotency, Scenario A (overflow → advance), Scenario B (overflow → cash_refund + REF-xxxx + negative payment amount), cash-refund self-confirm refused, Scenario C (refuse still blocks), direct `CashRefundService::issue`, reason-too-short refused.
  - Full PHPUnit **122/122, 400 assertions, 0 skip**.
  - Playwright `advances_lifecycle_verify.js` — **20/20 PASS, net404=0** through the real Chrome UI: login → onboarding → client → product → deposit (idempotent) → sell → allocate (cash_in Δ=0 proven) → safety over-alloc refuse → full return with cash_refund overflow (REF-xxxx + negative payment verified) → missing-confirmer refuse → refuse-strategy still blocks → balance ≥ 0 → anonymous POST /api/cash-refunds → 401.
  - Regression: `sale_lifecycle_verify.js` 17/17, `returns_lifecycle_verify.js` 13/13, `debt_management_verify.js` 15/15, all 7 smoke, concurrency 2/2, guard 10/10 — all green. Returns + debt verifiers migrated from absolute-dashboard assertions to baseline-delta.
- **Risk register.** R-072 **closed** 2026-12-14. R-074 **opened** for the main-DB deploy of 027d + permission seeds — not shipped here per standing directive.
- **Main DB, bot, webhook, CRM «Уют» untouched.** Verified: `savfin_e2e` cannot reach `nakladna_db` (SQLSTATE 1044 Access denied); none of `client_advances`, `advance_allocations`, `cash_refunds`, `payments.advance_id`, `companies.next_refund_number` exist in main.

## 2026-12-14 — Phase 07.3 — Debt & Payments Management (local scratch)

- **Multi-invoice allocation (FIFO).** New `PaymentService::applyMulti($companyId, $clientId, $amount, $method, $userId)` locks every open invoice for the client with `FOR UPDATE ORDER BY invoice_date ASC, id ASC`, inserts one `payments` row per invoice it lands against, all sharing a fresh `batch_id = B-<12 hex>` (new column on `payments`). Leftover is returned in the response — callers decide whether to open an advance (D-030 — Phase 07.4) or refund cash. Fail-closed on no open debt (`ERR_NO_OPEN_DEBT` HTTP 409).
- **Payment reversal (сторнирование).** New `PaymentService::reverse($companyId, $paymentId, $reason, $userId)` locks the original row + the invoice + a sibling-reversal probe inside one tx, inserts a **negative-amount** payments row with `source='reversal'` and `reverses_payment_id` linking the original. The original row is never deleted (financial-history preservation). One-reversal-per-original is enforced by DB `UNIQUE KEY uq_payments_reverses_single (reverses_payment_id)` **plus** an in-tx probe, so a double-click fails on both HTTP 409 — browser-verified (both A and B return 409 `ALREADY_REVERSED`). Refuses when `source ∈ {return_credit, reversal, advance}` → `ERR_UNREVERSIBLE`; refuses empty reason → `ERR_REASON_REQUIRED`.
- **`invoices.status = 'returned'` is now a legitimate state.** When a return brings debt to zero AND the invoice has no real-money cash payments (cash/card/bank/transfer, net of reversals), the status is set to `returned` — the sale never gave the vendor money even if its ledger shows `paid_amount == total`. `Invoice::cancel` now subtracts `source IN ('return_credit','reversal','advance')` from the cancel-blocking sum, so a fully-returned invoice can still cancel. The main DB (where `payments.source` doesn't exist yet) keeps the earlier strict rule, thanks to an `information_schema` probe.
- **Permission surface widened.** `PermissionRegistry::ALL` gains `payments.adjust`; scratch DB seeded with grants for `owner` + `admin`. Reversal endpoint requires both `debts.manage` and `payments.adjust`, so cashier and accountant cannot reverse a payment from the UI. (Grant seed is scratch-only; the owner's production deploy window will ship the matching migration.)
- **Schema (scratch only) — `database/migrations/027c_debt_payments.sql`:** extends `invoices.status` enum with `'returned'`, extends `payments.source` enum with `'reversal'`, adds `payments.reverses_payment_id` + `payments.batch_id` + indexes + the `uq_payments_reverses_single` filtered-unique. Fully idempotent (every ALTER guarded by `information_schema` probe).
- **Migration-numbering register updated.** The applied-out-of-plan entry for 027c added to `docs/MIGRATION-PLAN.md`. Same reviewer-approved out-of-order policy as 027b — additive, idempotent, no forward dep. Register now lists 028, 027b, 027c.
- **New routes.** `POST /api/debts/apply` (multi-invoice allocation, rate-limited at 60/60s per `{company,user}`), `POST /api/payments/{paymentId}/reverse` (rate-limited at 30/60s). Both require CSRF and the existing session + subscription middleware. The old single-invoice `POST /debts/pay` form keeps working untouched.
- **Financial accounting.** Dashboard already split cash vs. return credit in Phase 07.2; this phase extends that:
  - `source='reversal'` rows carry negative amounts so `SUM(amount WHERE source != 'return_credit')` reflects reversals naturally — cash_in goes **down** by the reversed value.
  - A full return now yields `status='returned'` + `cash_in` unchanged — reports no longer treat the return as a cash receipt.
- **Playwright E2E (new).** `tools/browser/debt_management_verify.js` — 15 steps against the real UI (login, client, product, three debt invoices via the invoice create API + CSRF, pay via the `/debts/pay` form, return via the inline return form from Phase 07.2 FINAL, FIFO allocate via `/api/debts/apply`, reverse via `/api/payments/:id/reverse`, double-click reversal race, status filter, close+reopen, mobile 390 viewport). **15/15 PASS, net404=0.** Screenshots: `tools/browser/screenshots/debts/`.
- **Credit > debt safety block preserved.** `ReturnService::ERR_CREDIT_EXCEEDS_DEBT` (HTTP 422) still refuses overflow. R-072 remains Open — Phase 07.4 will add both owner-approved resolutions (advance deposit + explicit cash refund).
- **Historical invoices keep `due_date = NULL`.** No backfill. Overdue classification runs only on invoices that have an explicit `due_date` + `status ∈ (unpaid, partial)` + `due_date < CURRENT_DATE`.
- **PHPUnit.** 7 new tests in `tests/PaymentServiceAllocationTest.php` — FIFO allocation, leftover, no-debt refusal, reverse cash payment, reverse-twice refused, reverse return_credit refused, reverse reason required. Final totals: **109 tests, 369 assertions, 0 skipped, 0 incomplete**.
- **Regression (all green):** PHPUnit 109/109; all 7 smoke (`invoice`, `logo`, `mvp`, `qr`, `roles`, `settings`, `subscription`); concurrency Scenario 1 + 2; guard fail-closed; `runner.js` 18/18; `sale_lifecycle_verify.js` 17/17; `returns_lifecycle_verify.js` 13/13 (the `status=paid` → `status=returned` assertion rewritten in-step to match the new invariant); `debt_management_verify.js` 15/15.
- **Isolation audit:** `nakladna_db.invoices.status` enum still has no `'returned'`; no `027c` recorded migration; no `payments.batch_id` column; no `payments.adjust` permission; no `Мастерок-D-%` clients. `nakladna_restore_test` unchanged. Server stopped.

### Out of 07.3 scope (deferred)

- **R-072 options** (both approved by owner for 07.4): advance account (credit > debt → client balance), explicit cash refund (`cash_movements` on Phase 10 schema, with owner confirmation).
- Overdue **filter chip** on `/invoices` UI — backend supports it via `date_to=today`, but no dedicated chip is wired yet (Phase 11 redesign).
- Cash ledger (`cash_accounts`, `cash_movements`) — Phase 10 Finance.

## 2026-12-14 — Phase 07.2 FINAL COMPLETION (local scratch)

- **Financial accounting split.** `DashboardController::buildSummary` now returns two **separate** metrics per company:
  - `total_paid` — debt-adjustment total on invoices (unchanged; includes return credit because the credit *is* an adjustment of the receivable).
  - `total_cash_in` — the real cash / card / bank inflow, computed as `Σ payments.amount WHERE source != 'return_credit'` so the synthetic payment row written by `ReturnService` is excluded from cash reports.
  - `total_return_credit` — breakdown of credit applied via returns, for the Phase 10 cash ledger to reconcile against.
  The query probes `information_schema.columns` for `payments.source` and silently falls back (no filter) on the main DB until `027b_returns` ships there — so Phase 07.1 regression stays green on main. Verified in the UI E2E step #8: pay 2000 + return-credit 1500 produces `paid=3500.00, debt=1500.00, cash_in=2000, return_credit=1500` — the three numbers are not conflated.
- **UI form for returns (minimal, no redesign).** `views/invoices/show.php` now renders an inline «Возврат товара» table on every non-cancelled invoice: one row per invoice line with сold / already-returned / input / «повреждён» checkbox. Submit posts to `/api/returns` with a fresh UUID idempotency key and reloads the page. A read-only «История возвратов» section lists prior `VZ-NNNNNN` numbers, dates, credits and line counts. CSS is scoped (`.inv-returns-*`) — no existing tokens touched. The create-invoice wizard and existing «Отменить/Дублировать/Удалить» controls stay as they were.
- **Return history pipeline.** `InvoiceController::show` now hydrates `$returnsHistory` from `ReturnService::listForInvoice` and `$itemsReturned` keyed by `source_invoice_item_id` so the form knows the max-remaining qty per line without an extra fetch. Both are wrapped in `try/catch` and fall back to empty arrays on main DB (where the returns tables don't exist yet).
- **Migration-numbering conflict resolved per MIGRATION-PLAN.md.** Legacy plan-028 (Agents) renumbered to the first free slot **032_agents** so `028_invoices_due_date.sql` (already applied to scratch) keeps its number. A "Migration-numbering exception register" table is added to MIGRATION-PLAN.md listing every applied-out-of-plan file with its one-time reviewer approval. Policy: `bin/migrate.php --allow-out-of-order` is **no longer** a standing permission — each future out-of-order application needs a new row in that register signed off by the owner, recorded in `DECISIONS.md`. R-071 can now move to Closed on this plan-doc merge.
- **Credit > debt safety block kept.** `ERR_CREDIT_EXCEEDS_DEBT` HTTP 422 continues to refuse returns whose total credit exceeds the invoice's outstanding debt. R-072 remains Open with the explicit next-step options from the owner's prompt: (a) ship advances (D-030) — Phase 07.3 / 10 territory; (b) ship explicit cash refund with owner confirmation, writing a `cash_movements` row on Phase 10 schema.
- **Playwright E2E (updated).** `tools/browser/returns_lifecycle_verify.js` now drives the **real inline form** for the partial-return step (#8), not an API POST. The form's `setTimeout → window.location.reload()` navigates the page, so the runner waits for `load`, then forces an explicit `page.goto(/invoices/:id)` before evaluating the dashboard summary — fixes the `Execution context was destroyed` race seen in the first retest. **13/13 PASS, net404 = 0.** The cash-split assertion is now part of step #8 itself.
- **Regression (all green):** PHPUnit **102/102 · 337 assertions · 0 skipped · 0 incomplete**; all **7** smoke scripts (`smoke_invoice`, `smoke_logo`, `smoke_mvp`, `smoke_qr`, `smoke_roles`, `smoke_settings`, `smoke_subscription`) PASS; concurrency Scenario 1 + 2 PASS; `runner.js` 18/18; `sale_lifecycle_verify.js` 17/17; `returns_lifecycle_verify.js` 13/13.
- **Isolation audit:** `nakladna_db` has no `returns` table, no `payments.source` column, no `027b` or `028` recorded migrations, no `Мастерок-R-%` clients. `nakladna_restore_test` unchanged. Scratch server stopped.

## 2026-12-14 — Phase 07.2 — Full & Partial Returns Management (local scratch)

- **New feature (SM-03 / FR-13 §5):** full and partial returns tied to a source invoice. Entrypoint `ReturnService::create($companyId, $userId, $payload)`, surface `POST /api/returns`. One atomic transaction: `FOR UPDATE` on the invoice + `FOR UPDATE` on `invoice_items` → compute line credit with proration → insert `returns` header (number `VZ-NNNNNN`) → insert `return_items` → restock intact lines (damaged stay off stock) → write synthetic `payments` row with `source='return_credit'` and `return_id=<ret>` → recompute invoice `paid_amount` / `debt_amount` / `status`. Rolled back on any failure; no financial history deleted.
- **Invariants enforced in code:**
  - I-SAL-04 `qty_returned(line) ≤ qty_sold − Σ prior confirmed returns` → `ERR_OVER_RETURN` (HTTP 422).
  - `credit ≤ invoice.debt_amount` → **`ERR_CREDIT_EXCEEDS_DEBT` (HTTP 422)** when the computed credit would make debt negative. Advances (D-030) are not implemented yet; this refusal is the safety block until that phase lands.
  - `draft` source → `ERR_INVOICE_DRAFT` (HTTP 409).
  - `cancelled` source → `ERR_INVOICE_CANCELLED` (HTTP 409).
  - Permanent idempotency via DB UNIQUE `(company_id, idempotency_key)` on `returns`; double-click fast-path probe before `FOR UPDATE` + race re-probe inside tx + `PDOException 23000` fallback.
- **Discount proration:** per return line, credit = `qty × unit_price − (invoice_discount × line_gross / subtotal × qty/src_qty) − (line_discount × qty/src_qty)`. Scale 2 via bcmath throughout. Zero floats.
- **Damaged vs. intact:** per-line `condition ∈ {intact, damaged}`. Intact line → `products.stock_quantity += qty`. Damaged line → no restock, `ActivityLogger::log('return_damaged_line', ...)` so the write-off is traceable until the Phase 08 `write_offs` table ships.
- **Audit:** every confirmed return emits `return_created` with `{return_number, invoice_id, total_credit}`; each damaged line emits a separate `return_damaged_line`.
- **Schema (scratch only) — migration `027b_returns.sql`:** new tables `returns`, `return_items`; `payments` gains `source ENUM(...,'return_credit','advance')` + `return_id INT NULL`; `companies.next_return_number` counter. Every ALTER / INDEX guarded by `information_schema.statistics` / `columns` probe → idempotent re-apply. Scope narrower than MIGRATION-PLAN.md §027b (advances + allocations deferred to a future 027c).
- **Migration numbering note:** Phase 07.1 shipped `028_invoices_due_date.sql` in scratch — plan-028 is reserved for Agents. The owner's directive is "не изменяй уже применённые миграции" so the file keeps its number in scratch. `027b_returns.sql` applied today via `bin/migrate.php --allow-out-of-order` (highest-applied was 28; 027b < 28 → explicit override was used, as Phase 06.5.2 safety intends). Risk logged (R-071); plan-028 (Agents) will land under a fresh slot `028a_` or `030_` when it ships.
- **New routes (3):** `GET /api/invoices/{id}/returns`, `GET /api/returns/{id}`, `POST /api/returns`. Rate-limited (`return_create: 60/60s` per `{company,user}`), CSRF-verified, permission-gated on `invoices.edit`.
- **Playwright E2E (new):** `tools/browser/returns_lifecycle_verify.js` — 13 steps, scratch only, real UI for login/client/product/invoice/pay + authenticated in-page `fetch` for the return endpoint (no UI form yet; that lands in Phase 11 redesign). Covers: login → client «Мастерок» → product «Радиатор» stock=100 sale=500 → sell 10 debt (stock 90, debt 5000) → pay 2000 (debt 3000) → partial return 3 intact (debt 1500, stock 93, number VZ-000001) → double-click same return (single row, duplicate flag) → over-return refused (HTTP 422 `OVER_RETURN`) → full return 1 unit on separate invoice (debt 0, paid) → PDF 50432 bytes %PDF + history returns=2 → close+reopen browser persistence. **13/13 PASS, net404 = 0.** Screenshots under `tools/browser/screenshots/returns/`.
- **PHPUnit:** 5 new tests in `tests/ReturnServiceIntegrationTest.php`: partial return + restock, over-return refused, credit-exceeds-debt refused, idempotency replay, damaged no-restock. Final totals: **102 tests, 337 assertions, 0 skipped, 0 incomplete**. The Phase 07.1 "1 skip" is gone — it was order-dependent on an older scratch state that the Phase 07.2 reset cleared.
- **Regression (unchanged, green):** smoke 7/7, concurrency Scenario 1 + 2, `runner.js` 18/18, `sale_lifecycle_verify.js` 17/17 (Phase 07.1 proof-of-no-regression).
- **Isolation audit:** `nakladna_db` still has no `returns`/`return_items` tables, no `payments.source` column, no `027b` recorded migration. No clients named `Мастерок-R-%` and no products named `Радиатор-R-%` on main. `nakladna_restore_test` unchanged. Scratch server stopped.

### Out of 07.2 scope (deferred)

- Cash refund (`cash_movements payment_out` tied to return id) — Phase 10 Finance.
- Automatic overflow → advance when credit > debt (D-030) — Phase 07.3 / 10.
- Return UI form on `/invoices/{id}` show page — Phase 11 Web CRM redesign.
- `write_offs` table for damaged lines — Phase 08 Warehouse.
- Returns against orders / van-sales — Phases 09 / 11.

## 2026-12-14 — Phase 07.1 — Sales & Invoice Lifecycle (local scratch)

- **Fix (correctness, I-04):** draft invoices no longer touch stock or debt. `Invoice::save` + `insertItemsAndAdjustStock` take an explicit `$decrementStock` flag derived from `status ∈ {draft, cancelled} → false`; `normalizePayload` clamps `paid_amount` and `debt_amount` to `0` when `status = draft`. Edit path now also skips `restoreStock` when the existing row was a draft, so a draft → draft edit cannot inflate stock.
- **Fix (correctness, SM-01):** `Invoice::cancel` opens a transaction, locks the row and computes `Σ payments`; if > 0 it raises a `RuntimeException` ("Отмена невозможна: накладная имеет оплаты. Оформите возврат.") and refuses. Only unpaid invoices cancel; paid / partial must go through the return path (out of 07.1 scope).
- **Schema (scratch only):** `database/migrations/028_invoices_due_date.sql` adds `invoices.due_date DATE NULL` and `idx_invoices_company_due (company_id, due_date)`. Migration 028 applied via `bin/migrate.php` to `nakladna_e2e_scratch`; **not** applied to `nakladna_db` or `nakladna_restore_test`.
- **Wire-through for due_date:** `Invoice::save` probes `information_schema.columns` once per process (`hasDueDateColumn()`) and includes the column in INSERT/UPDATE only when present — so the main DB keeps working untouched. `payloadFromRequest` + `views/invoices/create.php` add a `#dueDate` input and ship `due_date` in the API payload. `normalizePayload` validates the date format and refuses `due_date < invoice_date`.
- **Playwright E2E (new):** `tools/browser/sale_lifecycle_verify.js` — real Chrome via playwright-core, 17 steps, all through the UI except two deliberate programmatic double-click fires (a race test). Scenario: login → client «Мастерок» → product «Радиатор» stock=100 sale=500 → draft 10 units (stock stays at 100) → confirm 5 units debt (stock 95, debt 2500) → pay 1000 (debt 1500 partial) → pay 1500 (debt 0 paid) → separate invoice with document discount 100 → double-click submit (one id, one duplicate=true) → cancel unpaid invoice (status=cancelled) → cancel paid invoice (refused) → PDF 49885 bytes %PDF → public QR URL 200 → close+reopen browser (persistence) → mobile 390 viewport. **17/17 PASS, net404 = 0.**
- **PHPUnit:** 2 new tests `InvoiceQrCodeTest::testDraftInvoiceDoesNotDecrementStock` + `::testCancelPaidInvoiceRefused`. The existing `testCancelledInvoiceQrNotPublic` rewritten to use an unpaid invoice (its intent survives the new invariant). Final: **97/97, 313 assertions, 1 skip** (pre-existing). No fault-injection test changes.
- **Regression (unchanged, all green):** smoke 7/7, concurrency Scenario 1 + 2, guard fail-closed, migration-027, migration-safety, runner.js 18/18, final_verify, rbac_verify, session_verify, security_verify, viewport_verify.
- **Isolation audit:** before and after the run, the audits on `nakladna_db` and `nakladna_restore_test` showed `0` new invoices, no `due_date` column added to `nakladna_db`.

### Out of 07.1 scope (deferred)

- Returns (tied to source invoice) — Phase 07.2 / 07.3.
- Advances / prepayments (D-030) — later.
- Consignment / van-sales — Phase 09 (Agent Management).
- Sales rep cash separation — Phase 09.
- Deploy of 028 to main DB — owner-gated.

## 2026-12-14 — Phase 06.6 — Final core regression & quality gate (PHASE 06 COMPLETE)

### Scope

Final pass that closes the PHASE 06 stabilisation arc (06.1 → 06.6). No new business modules; this is the quality gate before 07.

### Fixes

- **Scratch-router static-asset 404s** (`tools/browser/scratch-router.php`): PHP's built-in-server fallback resolved `/assets/css/main.css` + `/assets/js/app.js` against the project root, not `public/`. Router now serves `public/<uri>` explicitly with the correct `Content-Type` per extension. Browsers see 200 for both files in all three viewports.
- **Console-error filters tightened** (`tools/browser/viewport_verify.js`, `tools/browser/security_verify.js`): previous Phase 06.4.4 filter swallowed "Failed to load resource... 404" messages. Filter is now limited to `favicon` only; every other 404 or console error is a real test failure. Track `page.on('response')` + `page.on('requestfailed')` URLs so a FAIL names the culprit.

### Final regression results

| Suite | Result |
|---|---|
| PHPUnit | **95 / 95** (0 skip · 0 incomplete · 311 assertions) |
| 7 Smoke scripts | **7 / 7 PASS** |
| Concurrency (`bin/test_concurrent_payments.php`) | Scenario 1 + 2 **PASS** |
| E2E Guard fail-closed + privilege | **7 / 7 + 3 / 3 PASS** |
| Migration 027 isolated (`bin/test_migration_027.php`) | **12 / 12 PASS** |
| Migration safety (`bin/test_migration_safety.php`) | **14 / 14 PASS** |
| Playwright `runner.js` (full cycle) | **18 / 18 PASS** |
| Playwright `final_verify.js` (tenant + PDF/QR + double-submit) | **19 / 19 PASS** |
| Playwright `rbac_verify.js` (RBAC + 2-tenant isolation) | **17 / 17 PASS** |
| Playwright `session_verify.js` (16 session + auth steps) | **16 / 16 PASS** |
| Playwright `session_verify_final.js` (HTTPS + idle/abs + switch + exact-match) | **16 / 16 PASS** |
| Playwright `security_verify.js` (rate-limit + Telegram security) | **12 / 12 PASS** |
| Playwright `viewport_verify.js` (3 viewports × 6 checks) | **18 / 18 PASS** |

### Isolation posture

- `nakladna_db` untouched: 0 `uq_*_company_idem` indexes, 0 `payments.idempotency_key` column, 0 recorded `027_...` migration, 0 e2e-tagged rows.
- `nakladna_restore_test` untouched.
- All isolated migration-test DBs (`nakladna_e2e_migration_test`, `nakladna_safety_a`, `nakladna_safety_dup`, `nakladna_safety_recovery`) were DROPped at test end.
- `savfin_e2e` has access only to `nakladna_e2e_scratch`.
- No commits, no pushes, no deploys. Telegram Bot, webhook, CRM «Уют», GitHub untouched.

### PASS / FAIL / NOT VERIFIED

- **PASS**: all backend + browser + migration tests in isolation.
- **FAIL**: none.
- **NOT VERIFIED**:
  - Migration 027 on production `nakladna_db` (deploy window owner-gated).
  - Physical mobile device + real Telegram Mini App shell (emulated viewports green only).
  - Plan-027b (returns + advances + allocations + extra payment columns) — blocked on 019..026 + 028 + 029.

### Sub-phase status 06.1 → 06.6

| Sub-phase | Status |
|---|---|
| 06.1 Service refactor + fail-closed webhook secret + QR public-leak fix | COMPLETE (closed R-041, R-042, R-045) |
| 06.2 InvoiceService + remaining call sites | COMPLETE |
| 06.3 Permanent idempotency fix (PaymentService + InvoiceService + scratch 019a/b) | COMPLETE |
| 06.4.1 RBAC + tenant isolation browser-verified | COMPLETE (closed R-047..R-050) |
| 06.4.2 Auth + session security (CSRF rotate, mock-login hardening, idle/absolute timeout, switch-company) | COMPLETE (closed R-051..R-056) |
| 06.4.3 Rate limiting + Telegram security (nonce + webhook dedup + Retry-After) | COMPLETE (closed R-057..R-061) |
| 06.4.4 Final security regression (3 viewports) | COMPLETE (closed R-062) |
| 06.5.1 Migration 027 promotion + FinancialSchemaGuard | COMPLETE in local+scratch (R-063 open for prod deploy) |
| 06.5.2 Migration safety (runner hardening + pre-check + staging guard) | COMPLETE (closed R-064..R-066) |
| 06.6 Final core regression + 404 fix + quality gate | **COMPLETE** |

### Readiness for PHASE 07

Dependencies for Phase 07 (Sales & Debt refinement):
- Prod `nakladna_db` still needs migration 027 applied in an owner-approved window.
- Phase 08 (Warehouse) + 09 (Agents) + 10 (Finance) blockers for plan-027b.
- UI/UX redesign (Phase 11) not required for 07 kickoff.

Phase 07 **NOT** auto-started.

---

## 2026-12-13 — Phase 06.3 — Permanent idempotency fix (PaymentService + InvoiceService)

### What this pass does

Closes the last gap in financial idempotency: two concurrent requests with the same `idempotency_key` and the same payload now resolve to **one** DB row and both callers receive the **same** `payment_id` / `invoice_id` (the second as a replay), instead of the loser getting `ERR_OVERPAYMENT` or an integrity error.

### PaymentService (`app/Services/PaymentService.php`)

- Added an in-transaction permanent-idempotency probe: immediately after `fetchInvoiceForCompany(..., forUpdate: true)` and **before** the cancelled / overpayment checks, probe `payments(company_id, idempotency_key)`. On match with same payload → commit and return the prior row with `idempotent_replay: true`. On match with different payload → `ERR_IDEM_CONFLICT`.
- Volatile cache remains as a fast path; the probe is the authoritative source of truth after the FOR UPDATE lock and survives PHP-process restarts.

### InvoiceService (`app/Services/InvoiceService.php`)

- `create()` now catches `PDOException` code `23000` on the invoice-create race. When `idempotency_key` is set, it re-reads the existing invoice and returns `['id', 'number', 'duplicate' => true]`. Audit-log and QR sync are skipped on replay — no double-log, no second QR.

### Database (scratch only)

- New migration `database/migrations/scratch_only/019b_invoices_idempotency_unique.sql` — replaces non-unique `idx_idempotency` with `UNIQUE (company_id, idempotency_key)` on `invoices`. Applied to `nakladna_e2e_scratch` only. Main DB (`nakladna_db`) and `nakladna_restore_test` are untouched; the real finance-idempotency migration (slot 027) stays queued per `docs/MIGRATION-PLAN.md`.
- Pre-flight: scratch invoices and payments had 0 duplicate `(company_id, idempotency_key)` rows.

### Tests

- `tests/PaymentServiceIntegrationTest.php` — added `testIdempotencyTenantIsolation` (same key across tenants → distinct payments) and `testIdempotencyReplayAfterVolatileCacheCleared` (simulates PHP restart via `PaymentService::resetVolatileCache()`; replay still hits DB probe and returns same `payment_id`, exactly one ledger row).
- `tests/InvoiceServiceIntegrationTest.php` — added `testInvoiceIdempotencyTenantIsolation` and `testInvoiceIdempotencyPreservesStockAndLedgerOnReplay` (stock decremented once, initial payment ledger row inserted once on replay).
- `bin/test_concurrent_payments.php` — Scenario 2 rewritten to assert `ok=2 replay=1 overpay=0 same_payment_id=1 payments=1` (was previously an acceptance of OVERPAYMENT on the loser).

### Verification

- Full PHPUnit: 91 tests · 89 OK · 1 skipped · 1 incomplete · 0 failed. No regressions against the previous 87-test baseline.
- `php bin/test_concurrent_payments.php full`: Scenario 1 PASS (ok=1 overpay=1), Scenario 2 PASS (both workers return same `payment_id`, one replay, exactly one payment row).

### Out of scope / not done this pass

- Playwright full 13-step browser E2E still not wired.
- Main DB migration 027 (permanent `UNIQUE (company_id, idempotency_key)` on `invoices` + `payments`) stays queued; scratch-only is sufficient for the test harness.

## 2026-12-13 — Phase 06.3 — InvoiceService::create/update/duplicate

### What this pass does

Final consolidation of invoice-creation business logic. After this pass:

- `InvoiceController::store` and `::apiStore` share one implementation in `InvoiceService::create`.
- `InvoiceController::update` and `::apiUpdate` share one implementation in `InvoiceService::update`.
- `InvoiceController::duplicate` and `::apiDuplicate` share one implementation in `InvoiceService::duplicate`.
- All invoice-mutating actions (create / update / cancel / duplicate / soft-delete) now flow through `InvoiceService` — no `ActivityLogger::log('invoice_*')` call remains in `InvoiceController`.

### InvoiceService (`app/Services/InvoiceService.php`)

- `create(companyId, userId, data, tag) → ['id', 'number', 'duplicate']`. Delegates to `Invoice::create` (which already owns the transaction, items, stock, initial payment, idempotency against `invoices.idempotency_key`). On idempotent replay (`duplicate=true`) skips the audit-log and QR sync so retries never double-log and never re-generate QR codes.
- `update(invoiceId, companyId, userId, data, tag)` — same post-steps (audit + QR sync).
- `duplicate(invoiceId, companyId, userId, tag)` — delegates + audit.
- `cancel` / `softDelete` (unchanged from the previous pass).
- The service does **not** wrap the model's transaction in a second one. The initial payment row for an invoice is inserted inside the same model-level transaction (no nested-tx conflict with `PaymentService`). `PaymentService` remains the path for all **subsequent** payments on the invoice.

### Shared financial logic

- Initial payment on invoice create → one model-transaction (invoice header + items + stock + payment row + idempotency insert), all-or-nothing.
- Subsequent payments on the same invoice → `PaymentService::recordPayment` opens its own tx with `SELECT invoices ... FOR UPDATE`.
- The two paths never nest; they never contend with each other because invoice create never calls PaymentService.

### InvoiceController — final state

- `InvoiceService::` call sites in `InvoiceController`: **10** (cancel, apiCancel, destroy, apiDelete, store, apiStore, update, apiUpdate, duplicate, apiDuplicate).
- Direct `ActivityLogger::log('invoice_*')` calls in `InvoiceController`: **0**.
- Direct `Invoice::create`, `Invoice::update`, `Invoice::duplicate`, `Invoice::cancel`, `Invoice::softDelete` calls in `InvoiceController`: **0**.
- Routes, response shapes, CSRF, permission middleware, redirect targets, JSON bodies, 201/422 codes — unchanged (Web/API compatibility preserved).

### New tests — integration

`tests/InvoiceServiceIntegrationTest.php` (9 tests against scratch DB):

| Scenario | Result |
|----------|--------|
| Create: subtotal / total / debt computed; item row persisted | PASS |
| Create with upfront paid_amount → payment row created in same tx | PASS |
| Document-level discount applied correctly (5 × 100 − 50 = 450) | PASS |
| Cross-tenant client rejected (client of Co-A cannot be billed by Co-B) | PASS |
| Cross-tenant product rejected | PASS |
| Stock decrements on create and restores on cancel | PASS |
| Idempotent create returns same invoice, inserts only 1 row | PASS |
| Atomicity: bogus product_id rolls back → no invoice survives | PASS |
| End-to-end: InvoiceService::create → 2 × PaymentService::recordPayment → ledger invariant | PASS |

### Results

- PHPUnit: **87 total · 85 OK · 0 failed · 1 skipped · 1 incomplete**. +9 tests from this pass.
- Smoke: **7/7 PASS**.
- Concurrent payment binary: **2/2 scenarios PASS** (no regression).
- Main server `localhost:8000` HTTP 200.
- `nakladna_db` and `nakladna_restore_test`: unchanged (verified `SHOW COLUMNS` earlier).

### Files changed / added

- `app/Services/InvoiceService.php` — expanded with `create`, `update`, `duplicate`.
- `app/Controllers/InvoiceController.php` — 6 call sites rewired (store, apiStore, update, apiUpdate, duplicate, apiDuplicate).
- `tests/InvoiceServiceIntegrationTest.php` — new, 9 tests.
- Docs: `PROJECT-STATUS.md`, `QUALITY-GATES.md`, `CHANGELOG.md`.

### Not touched

Production, main DB, GitHub, webhook, bot token, GH Secrets, GH Actions, «Уют» CRM, `.env`. No commit, no push, no `git reset`/`checkout --`. All uncommitted work preserved.

### Still open (other 06.2 / 06.3 completion items not in scope of this task)

- 13-step full UI Playwright E2E (DOM-driven).
- Permanent DB-level idempotency rolled into main DB (migration 027 slot).
- Rate limiting.

## 2026-12-13 — Phase 06.2/06.3 completion pass

### InvoiceService

- New `app/Services/InvoiceService.php` consolidates the cancel + soft-delete flows that previously lived twice in `InvoiceController::cancel`/`::apiCancel` and `::destroy`/`::apiDelete`. Each takes `invoiceId, companyId, userId, activityTag` and bundles `Invoice::cancel|softDelete` + `InvoiceQrCode::revokeForInvoice` + `ActivityLogger::log` into a single call.
- `InvoiceController::cancel`, `::apiCancel`, `::destroy`, `::apiDelete` now delegate to the service — Web and API are one path.
- `InvoiceController::store` / `::apiStore` (invoice creation) were **not** consolidated in this pass — the create flow has far richer per-line validation, idempotency and discount logic. Deferred to Phase 06.4 as a scoped follow-up.
- `TelegramBotController` has no payment-recording endpoint today (only `/invoice <id>` for PDF retrieval) so there was nothing to re-wire to `PaymentService` here. The service is ready for Phase 06.4 when Telegram-initiated payments are added.

### Rollback test — real fault injection

- `PaymentService` gained a test-only `::$faultAt` hook that throws **after** `INSERT payments` but **before** `UPDATE invoices`. Production callers never set it.
- `PaymentServiceIntegrationTest::testRollbackAfterPaymentInsertLeavesNoOrphan` exercises it:
  1. Count payments on invoice (n0).
  2. Set `$faultAt = 'after_payment_insert'`.
  3. Attempt `recordPayment(150)` — raises `injected-fault-after-payment-insert`.
  4. Reset `$faultAt`.
  5. Assert payment count on invoice is still n0 (no orphan).
  6. Assert invoice `paid_amount=0`, `debt_amount=500`, `status='unpaid'` (invoice unchanged).
  7. Follow-up legitimate `recordPayment(150)` succeeds → new_debt 350. PASS.

### Deterministic concurrent payment test

Rewritten `bin/test_concurrent_payments.php` with a file-based barrier so both workers release at the same instant. Two scenarios:

- **Scenario 1 — 2 × 3000 TJS on 5000 TJS invoice.** Observed: one `OK new_debt=2000.00`, one `REJECT OVERPAYMENT`. Final `paid=3000.00 debt=2000.00 payments=1 ledger=3000.00`. **PASS.**
- **Scenario 2 — 2 × 3000 TJS with the *same* idempotency key.** Observed: one `OK`, one `REJECT OVERPAYMENT`. Final `payments=1`, `debt=2000.00`. **PASS.** (The second worker is rejected rather than replayed because its pre-tx idempotency probe runs while the winner's tx is still open; the FOR UPDATE then serialises them and the loser sees the post-commit state and correctly refuses. No duplicate payment is created, which is the invariant.)
- Both scenarios run with **independent OS processes and independent PDO connections**, not sequential HTTP. Random `ERR_INVOICE_NOT_FOUND` outcome no longer occurs (the barrier guarantees both workers start after the seed is visible).

### DB compatibility — fail-safe, not silent

- `PaymentService::hasIdempotencyColumn()` probes `information_schema.columns` once per process and caches the result. When `payments.idempotency_key` is **absent** (main `nakladna_db`) the service still enforces the **volatile in-process idempotency cache**; it does NOT silently drop the guarantee, and the controller still rejects replays within the request window.
- The permanent DB-level filtered unique is live only on `nakladna_e2e_scratch` (where migration `019a_payments_idempotency.sql` has been applied). The main-DB roll-in belongs to migration slot 027 per `MIGRATION-PLAN.md`; this phase did not execute it.
- Confirmation: `SHOW COLUMNS FROM nakladna_db.payments LIKE 'idempotency_key'` → empty. `SHOW COLUMNS FROM nakladna_restore_test.payments LIKE 'idempotency_key'` → empty. Only `nakladna_e2e_scratch` has it.

### Playwright E2E — honest status

- The minimal 5-step runner (health / landing / login / mock-login / dashboard) continues to PASS against `localhost:8001` + `nakladna_e2e_scratch`. Screenshots in `tools/browser/screenshots/`. JSON report in `tools/browser/reports/e2e-report.json`.
- The full 13-step UI cycle (company via onboarding → client via form → product via form → invoice via line-item builder → 3 payments via debt UI → PDF/QR assertion → cross-tenant via second-company login) is **NOT IMPLEMENTED**.
  - **Precise blocker:** the invoice-create page uses a JavaScript-driven dynamic line-item widget. Driving it reliably through Playwright requires: reading the actual rendered DOM to find the real input names/selectors (which are assembled at runtime); handling the CSRF token embedded in the form; obtaining a `client_id` and `product_id` after Steps 3 & 4 to populate line rows; and mocking the Dompdf-generated PDF endpoint for the PDF/QR assertion. Each step would need an iterative probe-and-adjust loop against live HTML. In this single pass I did not perform those probes and will not fabricate a passing report.
- The `6. e2e-full-cycle (12 steps)` assertion in `runner.js` still reports `FAIL NOT IMPLEMENTED`. The runner's overall exit is non-zero when that step is included — the failure is **visible**, not hidden.

### Results of this pass

- PHPUnit: **78 tests · 76 OK · 0 failed · 1 skipped · 1 incomplete**. +1 new rollback test, 10 earlier integration tests all still PASS.
- Smoke: **7/7 PASS**.
- Concurrency binary: **2/2 scenarios PASS deterministically**.
- Main server on 8000: HTTP 200.
- `nakladna_db` and `nakladna_restore_test` **unchanged**.

### Files changed / added

- `app/Services/InvoiceService.php` (new)
- `app/Services/PaymentService.php` (added `$faultAt` hook)
- `app/Controllers/InvoiceController.php` (4 call sites now via `InvoiceService`)
- `tests/PaymentServiceIntegrationTest.php` (+1 rollback test, 11 total)
- `bin/test_concurrent_payments.php` (rewritten with barrier + two scenarios)
- `CHANGELOG.md`, `PROJECT-STATUS.md`, `QUALITY-GATES.md`, `RISK-REGISTER.md` — updated.

### Phase 06.2 / 06.3 — status NOT marked COMPLETE

Per prompt §7: full 13-step UI E2E has not been done, `InvoiceController::store/apiStore` consolidation has not been done, DB-level permanent idempotency has not been rolled into main DB. Phase 06.2 / 06.3 therefore remain **IN PROGRESS** in `PROJECT-STATUS.md` and `QUALITY-GATES.md`.

### Not touched

Production, GitHub, webhook URL, bot token, GH Secrets, GH Actions, «Уют» CRM, `nakladna_db` schema, `nakladna_restore_test`, main `.env`. No commit, no push, no `git reset`/`checkout --`.

## 2026-12-13 — Phase 06.3 (service layer + atomic payment + idempotency; partial)

### New services

- `app/Services/InvoiceCalculationService.php` — pure bcmath. `applyPayment(total, paidBefore, amount) → [newPaid, newDebt, newStatus]`; `isOverpayment`; `isNonPositive`; `normalize`. No DB, no float.
- `app/Services/PaymentService.php` — atomic `recordPayment(companyId, invoiceId, amount, method, userId, idempotencyKey = null, note = null)`:
  - BEGIN TX → `SELECT invoices ... FOR UPDATE` → re-validate under lock → INSERT payment → UPDATE invoice → COMMIT.
  - Two-tier idempotency: in-process volatile cache plus optional DB-level filtered unique on `(company_id, idempotency_key)` detected at runtime via `information_schema.columns`.
  - Thrown as `PaymentException` with stable tags: `ERR_INVOICE_NOT_FOUND`, `ERR_INVOICE_CANCELLED`, `ERR_NON_POSITIVE`, `ERR_OVERPAYMENT`, `ERR_IDEM_CONFLICT`.
  - Closes **R-045** (the previous `DebtController::pay` ran inside a tx but had **no `FOR UPDATE`** — two concurrent requests could both read the same `debt_amount` and double-apply).

### Wiring

- `app/Controllers/DebtController.php::pay` — now just parses POST + CSRF + permissions, delegates the whole financial path to `PaymentService::recordPayment`. Overpay / overlap / cancelled-invoice logic removed from the controller — single source of truth.
- `InvoiceController` and `TelegramBotController` are **not yet re-wired** to the service — they are flagged for a follow-up pass in Phase 06.4 (see "Not done"). Current duplication between `store/apiStore` and `cancel/apiCancel` therefore remains.

### Idempotency — DB tier

- Added `database/migrations/scratch_only/019a_payments_idempotency.sql` — adds `payments.idempotency_key VARCHAR(64) NULL` and `UNIQUE INDEX uq_payments_company_idem(company_id, idempotency_key)`.
- Applied to **scratch DB `nakladna_e2e_scratch` only** (used by tests). Main `nakladna_db` and `nakladna_restore_test` were NOT migrated — confirmed by `SHOW COLUMNS FROM nakladna_db.payments LIKE 'idempotency_key'` returning empty.
- The migration is numbered `019a_` and lives outside `database/migrations/` to make it clear it is NOT part of the sequence 019–031 of `MIGRATION-PLAN.md`. The proper slot is migration 027.

### Tests — financial integration

New file `tests/PaymentServiceIntegrationTest.php` (10 tests, writing only to scratch DB; the suite aborts if the active DB isn't a scratch/test/restore DB). Covers:

| Scenario | Result |
|----------|--------|
| 5000 → pay 2000 → debt 3000 → pay 1000 → debt 2000 → pay 2000 → debt 0 | PASS |
| Zero amount rejected | PASS (`ERR_NON_POSITIVE`) |
| Negative amount rejected | PASS |
| Overpayment rejected | PASS (`ERR_OVERPAYMENT`); invoice state unchanged |
| Cross-tenant payment rejected | PASS (`ERR_INVOICE_NOT_FOUND`) |
| Cancelled invoice rejected | PASS (`ERR_INVOICE_CANCELLED`) |
| Idempotent replay returns same payment id | PASS |
| Idempotency conflict (same key, different payload) rejected | PASS (`ERR_IDEM_CONFLICT`) |
| Rollback on failure: no orphan payment, invoice unchanged | PASS |
| Ledger sum equals total − debt (invariant I-07) | PASS |

### Tests — concurrency

- `bin/test_concurrent_payments.php` — seed/worker/verify modes.
- Two parallel OS processes called `PaymentService::recordPayment(5000-invoice, 3000)` against the scratch DB.
- Observed outcome across repeated runs: **one** payment of 3000 committed; the other rejected. Final invoice debt = `2000.00`; ledger sum = `3000.00`. **No duplicate payments ever persisted**. The second worker's rejection code is either `ERR_OVERPAYMENT` (when it reads the locked, updated row) or `ERR_INVOICE_NOT_FOUND` (when its view starts before the invoice is visible to its PDO connection). Both outcomes are safe; the invariant that holds is "ledger sum never exceeds invoice total".
- This is a **real** concurrency test with independent OS-level processes and distinct PDO connections, not sequential HTTP.

### Full-UI 13-step Playwright E2E — **NOT DONE**

Honest status: the brief in §6 requires UI-level creation of company/client/product/invoice through real page forms and buttons. The current app has these flows but the runner at `tools/browser/runner.js` was extended **only** with basic smoke. Implementing proper fixture seeding, CSRF-aware form submission, PDF/QR assertion and cross-tenant check is a multi-hour piece of engineering that I did not finish in this pass. Deferred to Phase 06.4. See **R-047**.

### Results

- PHPUnit: **77 total · 75 OK · 1 Skipped (production-only mock-login) · 1 Incomplete (needs real Telegram token)**. 10 new integration tests all PASS.
- Smoke: **7/7 PASS**.
- Concurrency binary: **PASS** (see above).
- Main `nakladna_db`: **untouched**. Main server `localhost:8000`: still 200.

### Files changed / added

- `app/Services/InvoiceCalculationService.php` (new)
- `app/Services/PaymentService.php` (new, contains `PaymentException`)
- `app/Controllers/DebtController.php` (pay() refactored, 65 lines removed)
- `tests/PaymentServiceIntegrationTest.php` (new, 10 tests)
- `bin/test_concurrent_payments.php` (new)
- `database/migrations/scratch_only/019a_payments_idempotency.sql` (new; scratch-only)
- Docs: `PROJECT-STATUS.md`, `QUALITY-GATES.md`, `RISK-REGISTER.md`, `CHANGELOG.md`

### Not done (carry to Phase 06.4)

- Wire `InvoiceController::store/apiStore/cancel/apiCancel` and `TelegramBotController` through the new services.
- Extend `tools/browser/runner.js` with the full 13-step UI E2E (company → client → product → invoice → 3 payments → PDF/QR → cross-tenant).
- Install `scratch_only/019a_...` migration into the production-migration numbering path (slot 027) when the full catalog/finance migration batch lands.
- Router distinction between 404 and 405 (R-046).
- Rate limiting on `/auth/mock-login`, `/bot/webhook`, `/debts/pay`.
- Add regression test for the exact webhook fail-closed behaviour.

### Not touched

Production, GitHub, webhook URL, bot token, GH Secrets, GH Actions, «Уют» CRM, `nakladna_db` schema, `nakladna_restore_test`, main `.env`. No commit, no push, no `git reset`/`checkout --`.

## 2026-12-13 — Phase 06.2 (backend audit, Playwright, skipped-tests fix)

### Playwright

- Installed `playwright-core@1.56.0` into `tools/browser/` only (separate `node_modules/`, listed in `tools/browser/.gitignore`). No browsers downloaded — `PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1` at install. The runner drives host-installed Chrome at `C:/Program Files/Google/Chrome/Application/chrome.exe`.
- `tools/browser/runner.js` — minimal headless Chrome runner:
  - Refuses non-local `BASE_URL`.
  - Executes 5 real browser steps against isolated server on `localhost:8001` + `nakladna_e2e_scratch` DB.
  - Saves screenshots to `tools/browser/screenshots/` and JSON report to `tools/browser/reports/e2e-report.json`.

### Isolated E2E runbook

- New working-copy DB `nakladna_e2e_scratch` created via restore from the Phase 06.1 dump. `nakladna_restore_test` retained as the standing control-restored DB.
- Isolated server on port 8001 started with env override `DB_DATABASE=nakladna_e2e_scratch` and empty Telegram token/secret; stopped cleanly after run; main server on 8000 untouched.
- Playwright run (headless Chrome):
  1. `open /health` — PASS (200, database connected)
  2. `open /` — PASS
  3. `open /auth/login` — PASS
  4. `mock-login` POST — PASS (200, redirect `/dashboard`)
  5. `open /dashboard` — PASS
  6. `e2e-full-cycle (12 steps)` — **FAIL: NOT IMPLEMENTED** in the minimal runner. Steps 6–12 of the Phase 06.2 brief (full invoice + 3 payments + PDF/QR + cross-tenant check) require fixtures and CSRF-aware POST flow — carried to Phase 06.3/06.4.
- 0 network failures. Console messages captured (mostly Telegram SDK init logs).

### Skipped tests — root cause fixed

Previously 9 PHPUnit tests were skipped. Investigation + fixes:

- `AuthFlowTest` (5 skips), `ClientsProductsHttpTest` (1), `InvoiceHttpTest` (3) — all had `baseUrl = http://127.0.0.1:8000`. The PHP built-in server bound by `localhost:8000` listens on IPv6 `::1`, not `127.0.0.1`. Fixed: `baseUrl` → `http://localhost:8000` in these 3 files.
- `AuthFlowTest::testMockLoginDisabledInProduction` — the test unconditionally asserted mock-login returns 403. In `APP_ENV=local` it returns 200 (correctly). The test now first probes `/health` and skips when env ≠ `production`, so it still guards the production contract when the suite is executed against a production-like env.
- `InvoiceHttpTest::testInvoiceRoutesRequireAuth` — iterated POST-only path `/api/invoices/1/cancel` with GET and got 404 (framework returns 404 for method-mismatch, not 405). Fixed: test now uses correct HTTP verb per path.
- Remaining non-pass after fix: **1 Skipped** (production-only mock-login test, correct behaviour in local); **1 Incomplete** (`testInvalidInitDataRejected` requires a real `TELEGRAM_BOT_TOKEN`; signature rejection is already unit-tested in `TelegramAuthTest`).

### Architecture audit

- `docs/ARCHITECTURE-AUDIT.md` — baseline snapshot of controllers (18), models (10), services (5), routes, duplication candidates, DB transaction observations. No code moved; documented target shape for Phase 06.3 (`InvoiceService`, `PaymentService`, `DebtService`, `InvoiceCalculationService`). The refactor itself is NOT started.

### Results

- PHPUnit: **67 total · 65 OK · 0 failed · 1 skipped · 1 incomplete** (previously 58 OK · 9 skipped).
- Smoke: **7/7 PASS**.
- Playwright: **5/5 minimal steps PASS**; full 12-step cycle flagged NOT IMPLEMENTED.
- Main server `localhost:8000` HTTP 200 throughout.

### Files changed

- `tests/AuthFlowTest.php`, `tests/ClientsProductsHttpTest.php`, `tests/InvoiceHttpTest.php` — baseUrl + env/method fixes.
- `tools/browser/package.json`, `tools/browser/runner.js`, `tools/browser/.gitignore` — new.
- `docs/ARCHITECTURE-AUDIT.md` — new.
- `docs/PROJECT-STATUS.md`, `docs/QUALITY-GATES.md`, `docs/RISK-REGISTER.md`, `CHANGELOG.md` — updated.

### Not touched

Production, GitHub, webhook/token, GH Secrets, GH Actions, «Уют» CRM, `.env`, no commit, no push, no `git reset`/`checkout --`. No service-layer code moved. No migration executed.

## 2026-12-13 — Phase 06.1 (backup, restore, isolated test env)

### Backup

- Backup root: `backups/phase-06.1/20261213T103039Z/`. Total size ≈ 2.3 MiB. Manifest `MANIFEST.sha256.txt` lists SHA256 + byte size for every file. The directory is covered by `.gitignore` (`backups/`).
- Captured: `source/source-tree.tar.gz` (project tree excluding `vendor`, `node_modules`, `backups`, `.git`, `storage/cache` — 239 files); `db/nakladna_db.sql` (17 tables + `migrations`); `env/.env.local-copy` + `env/.env.dev.local-copy`; `git/diff-HEAD.patch`; `git/status.txt`; `git/head.txt`.

### Real DB restore (PASS)

- Separate test DB `nakladna_restore_test` created (CHARACTER SET utf8mb4, COLLATE utf8mb4_unicode_ci).
- Restore performed **without `--force`**. Exit code 0.
- Row counts identical on all 17 user tables + `migrations` (18 total). See `db/row-counts-before.txt` vs `db/row-counts-after.txt`.
- Content checksums (`MD5(GROUP_CONCAT(...))`) match on: `users, companies, invoices, invoice_items, payments, clients, products, subscriptions, migrations`.
- Original DB `nakladna_db` unchanged after restore test (row counts verified post-restore).

### Source backup verification

- Tarball extracted to a scratch directory (`.../scratchpad/phase06_1_restore`). SHA256 of tarball matches manifest. Spot-check: the previous Phase 06 uncommitted edits (`InvoiceQrCode.php`, `TelegramBotController.php`, `HealthTest.php`, `MOCKUP-A01-SPEC.md`, `CHANGELOG.md`) are preserved byte-for-byte.
- `git checkout --` **was not** used.

### Isolated test environment

- `.env.test` added at repo root (gitignored via `.gitignore` update). Uses `DB_DATABASE=nakladna_restore_test`, `SESSION_NAME=savfin_test_sess`, empty Telegram token/secret, mock login enabled.
- Test server on port 8001 started with `DB_DATABASE=nakladna_restore_test` env override; `/health` returned `{"status":"ok","database":"connected","environment":"local"}`; cleanly stopped (port 8001 free again).
- Main server on 8000 remained live throughout the session.

### Browser capability

- Node v24.12.0, npm 11.6.2, npx 11.6.2 present.
- Chrome and Edge installed at standard paths.
- Headless Chrome launched successfully (`--headless --dump-dom http://localhost:8000/health` → exit 0, HTML body returned).
- **Playwright NOT installed.** `node_modules/@playwright` is absent — the project has no npm dev-dependency set. Installation adds ≈ 300 MiB and commits to a tooling choice; **left for a scoped follow-up with owner approval** rather than installed here.

### Files changed (non-backup)

- `.gitignore` — added `.env.test`.
- `.env.test` — new, gitignored.
- `docs/PROJECT-STATUS.md` — Phase 06.1 changelog section.
- `docs/QUALITY-GATES.md` — Phase 06 row refined.
- `docs/RISK-REGISTER.md` — R-044 (Playwright not yet available).
- `CHANGELOG.md` — this section.

### Not touched

- Production, GitHub, webhook/token, GH Secrets, GH Actions, «Уют» CRM, `.env`, no commit, no push, no `git reset`/`checkout --`.

## 2026-12-13 — Phase 06 (core stabilization — initial pass)

### Owner decision

- Phase 05 reduced to the mockups approved in Phase 05.1. Remaining 85-image batch deferred to UI/UX Redesign (Phase 11+). See `docs/DECISIONS.md` D-053. `docs/MASTER-PLAN.md` and `docs/PROJECT-STATUS.md` updated accordingly.

### Backup

- `backups/phase-06-prep/nakladna_db_pre-phase06.sql` created via `mysqldump --single-transaction --routines --triggers` from local `nakladna_db` on `127.0.0.1:3308`. 17 user tables captured (plus `migrations`). `backups/` is covered by `.gitignore`.

### Security / correctness fixes

- `app/Models/InvoiceQrCode.php` — `findPublicByUuid()` no longer returns `company_id` to callers of the **public** invoice page. The method now derives `company_logo_url` internally and strips `company_id` and `company_logo_path` before returning. Closes the data-exposure issue asserted by `tests/InvoiceQrCodeTest::testPublicLookupReturnsSafeFieldsOnly`.
- `app/Controllers/InvoiceController.php::publicShow` — uses `$public['company_logo_url']` directly; no longer touches `company_id`.
- `app/Controllers/TelegramBotController.php::handle` — webhook secret check is now fail-closed:
  - In `APP_ENV=production` an empty expected secret rejects every request (403).
  - In local/dev an empty expected secret accepts only an empty provided secret.
  - A non-empty expected secret is compared with `hash_equals()` (timing-safe).

### Test fix

- `tests/HealthTest.php::testHealthShowsEnvironment` — the previous `testHealthShowsProductionEnvironment` unconditionally asserted `environment === 'production'`, which could never pass in a local test run. The assertion is now that `environment` is one of `local`, `staging`, `production`. The test is no longer environment-coupled.

### Test & smoke results

- PHPUnit: **67/67 OK (9 pre-existing skips)**. Was 2 failures before this session.
- Smoke scripts: all seven PASS (`smoke_invoice`, `smoke_logo`, `smoke_mvp`, `smoke_qr`, `smoke_roles`, `smoke_settings`, `smoke_subscription`).
- Server: `http://localhost:8000/health` → HTTP 200.

### Not done in this session

The Phase 06 prompt is broad. The following items from the prompt **have not been executed this session** and remain for a follow-up pass. Each is listed with its current risk owner.

- **Backend service-layer refactor** — full consolidation of invoice/payment/debt business logic into services.
- **Migrations 019+** — nothing executed against the DB. The plan in `docs/MIGRATION-PLAN.md` is unchanged.
- **Real-browser E2E (Playwright or similar)** — not run. The environment is CLI-only in this session.
- **Full RBAC audit** against `docs/ROLES-PERMISSIONS.md` across every route.
- **Mojibake clean-up** in `invoice_items.unit` / `products.unit` — depends on migration 020.
- **Rate limiting** on auth and webhook endpoints.
- **CSP / X-Frame-Options / SameSite review** outside what the Recovery patch already did.
- **Subscription expiry writes freeze** verification end-to-end.
- **Concurrent-payment / parallel-sale regression tests.**

These are flagged `NOT VERIFIED` in `docs/PROJECT-STATUS.md`.

### Files changed

- `app/Models/InvoiceQrCode.php`
- `app/Controllers/InvoiceController.php`
- `app/Controllers/TelegramBotController.php`
- `tests/HealthTest.php`
- `docs/MASTER-PLAN.md`
- `docs/DECISIONS.md`
- `docs/PROJECT-STATUS.md`
- `docs/QUALITY-GATES.md`
- `docs/RISK-REGISTER.md`
- `CHANGELOG.md` (new)
- `backups/phase-06-prep/nakladna_db_pre-phase06.sql` (new, untracked)

### Rollback

- Revert the four source edits with `git checkout -- <path>`.
- Backup `backups/phase-06-prep/nakladna_db_pre-phase06.sql` restores DB state: `mysql -h 127.0.0.1 -P 3308 -u root nakladna_db < backups/phase-06-prep/nakladna_db_pre-phase06.sql`.

### Not touched

- production host, production DB, Telegram bot token, webhook URL, GitHub Secrets, GH Actions workflow, «Уют» CRM, `.env` values, deploy pipeline. No commit, no push.
