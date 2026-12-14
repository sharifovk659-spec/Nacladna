# DATABASE INVARIANTS

This document consolidates every invariant the database must enforce or detect. Each invariant has a stable id, a statement, an **Enforcement** layer (DB, app, or both), and a **Detection query** that a nightly job runs to prove the invariant still holds.

Convention: `:cid` = company_id of the row under test.

---

## I-01 — Multi-tenant isolation

Every row in a tenant table has non-null `company_id`. Queries never cross companies.

- **Enforcement:** DB (NOT NULL + FK) + app (every repository filters by `company_id`).
- **Detection:** `SELECT table_name FROM information_schema.columns WHERE column_name='company_id' AND is_nullable='YES' AND table_schema=DATABASE();` → must be empty.

## I-02 — Append-only financial rows

Rows in `payments, stock_movements, cash_movements, fiscal_events, activity_logs` are never UPDATEd or DELETEd after insert, except for whitelisted columns (`notes`, `batch_id`).

- **Enforcement:** app layer (repositories reject update); monitored by trigger-free audit — compare row hash to `activity_logs`.
- **Detection:** nightly script compares `MAX(updated_at)` and `created_at` per row; anomaly if `updated_at > created_at + 5 min` on an append-only table.

## I-03 — Non-negative stock

`product_stock.qty >= 0` for every row.

- **Enforcement:** DB `CHECK (qty >= 0)` + row-level `SELECT ... FOR UPDATE` before decrement.
- **Detection:** `SELECT * FROM product_stock WHERE qty < 0;` → must be empty.

## I-04 — Stock materialisation agrees with ledger

For every product+warehouse, `product_stock.qty = SUM(stock_movements.qty_delta)`.

- **Enforcement:** app layer (every write to `product_stock` is accompanied by a matching `stock_movements` row in the same transaction).
- **Detection:** `SELECT p.product_id, p.warehouse_id, p.qty, SUM(m.qty_delta) ledger FROM product_stock p LEFT JOIN stock_movements m USING(product_id, warehouse_id) GROUP BY 1,2 HAVING p.qty <> ledger;` → must be empty.

## I-05 — Idempotency of financial operations

For every `(company_id, idempotency_key)` on `payments, cash_movements, stock_movements`, at most one row exists.

- **Enforcement:** DB filtered UNIQUE index.
- **Detection:** `SELECT company_id, idempotency_key, COUNT(*) FROM payments WHERE idempotency_key IS NOT NULL GROUP BY 1,2 HAVING COUNT(*)>1;` → empty.

## I-06 — Per-company unique document number

`(company_id, document_type, document_number)` is unique across `invoices, orders, inbound_receipts, returns, supplier_returns, expenses, cash_transfers, inventory_counts, inventory_transfers`.

- **Enforcement:** DB UNIQUE per table.
- **Detection:** per-table group-by, must find 0 duplicates.

## I-07 — Invoice debt = total − paid − allocated − returned

For every invoice not in `cancelled`:
`debt_amount = total_amount − SUM(payments where source<>'return' and adjustment_of IS NULL) − SUM(advance_allocations.amount) − SUM(returns on this invoice refunded)`.

- **Enforcement:** app (materialised on every mutation).
- **Detection:** reconciliation query, must return 0 rows.

## I-08 — Payment adjustment chain integrity

If `payments.amount < 0` then `adjustment_of IS NOT NULL` and points to a payment with `amount > 0` on the same invoice/client, same company.

- **Enforcement:** app CHECK; DB CHECK `(amount >= 0 OR adjustment_of IS NOT NULL)`.
- **Detection:** `SELECT * FROM payments WHERE amount < 0 AND adjustment_of IS NULL;` → empty.

## I-09 — Cash movement XOR

`cash_movements.amount_in > 0 XOR amount_out > 0` (never both, never neither).

- **Enforcement:** DB `CHECK ((amount_in>0) <> (amount_out>0))`.
- **Detection:** `SELECT * FROM cash_movements WHERE NOT ((amount_in>0) <> (amount_out>0));` → empty.

## I-10 — Cash balance non-negative (configurable)

`cash_accounts.opening_balance + SUM(cash_movements.in − cash_movements.out) >= 0` per account (except agent cash where temporary negatives are blocked at app level).

- **Enforcement:** app pre-check with `SELECT ... FOR UPDATE` on `cash_accounts`.
- **Detection:** nightly per-account aggregation.

## I-11 — Period lock

If `period_locks(company_id, year_month).locked=1`, then no new `payments, invoices, cash_movements, stock_movements, expenses` with effective date in that period.

- **Enforcement:** app pre-check + DB trigger (Phase 06 choice).
- **Detection:** per-period join; must be empty.

## I-12 — Agent day disjointness

For each `(company_id, agent_user_id)`, overlapping `agent_days` by `day_date` do not exist and status transitions are `open → closed → reconciled`.

- **Enforcement:** DB UNIQUE `(company_id, agent_user_id, day_date)`.
- **Detection:** group-by on that key.

## I-13 — Telegram dedup

Every `(bot_token_hash, update_id)` is unique and never reprocessed after `processed_at` is set.

- **Enforcement:** DB UNIQUE `(bot_token_hash, update_id)`.
- **Detection:** group-by.

## I-14 — Subscription single active

For every `company_id`, there is at most one `subscriptions` row with `status='active'` or `status='trial'`.

- **Enforcement:** app; DB filtered unique index on `(company_id)` where status IN ('active','trial').
- **Detection:** group-by on company_id.

## I-15 — Fiscal event append-only

`fiscal_events` is strictly append-only. `status` is updatable, payload is not.

- **Enforcement:** app layer; DB trigger optional.
- **Detection:** hash of payload captured on insert; compared nightly.

## I-16 — Cost-at-sale snapshot

Once set, `invoice_items.cost_at_sale` and `invoice_items.cost_unknown` are immutable.

- **Enforcement:** app; DB trigger optional.
- **Detection:** compare historical snapshots in `activity_logs`.

## I-17 — Role bounds

`company_users.role IN ('owner','admin','manager','salesperson','viewer','sales_agent')`. Exactly one `owner` per company at all times after onboarding.

- **Enforcement:** DB ENUM + app.
- **Detection:** `SELECT company_id, COUNT(*) FROM company_users WHERE role='owner' GROUP BY 1 HAVING COUNT(*)<>1;` → empty for companies past onboarding.

## I-18 — WAC monotonicity (soft)

`products.wac_cost` is updated only through a `stock_movements` reason IN ('inbound','return_from_client','inventory_count_adjust'). Sales never move WAC.

- **Enforcement:** app.
- **Detection:** audit log scan.

## I-19 — FK integrity under soft delete

All `deleted_at IS NOT NULL` rows still satisfy FK invariants; we never hard-delete rows referenced by financial ledger.

- **Enforcement:** app + ON DELETE RESTRICT on financial FKs.
- **Detection:** attempt-delete probe.

## I-20 — Order lock

An `orders` row in status `confirmed` cannot be edited; line edits require the order to go back to `draft` via explicit action, which revives reserved stock.

- **Enforcement:** app; DB CHECK on `orders.status` transitions via trigger in Phase 06.

---

## DB-layer summary matrix

| Layer | Invariants it enforces |
|-------|------------------------|
| **NOT NULL + FK** | I-01, I-19 |
| **UNIQUE** | I-05, I-06, I-12, I-13, I-14 |
| **CHECK** | I-03, I-08, I-09 |
| **App transaction with FOR UPDATE** | I-04, I-07, I-10, I-11, I-16, I-18, I-20 |
| **App + audit log** | I-02, I-15, I-17 |

Every detection query above becomes a row in the nightly `ops/invariants.php` cron that posts to `notifications` with severity `error` on failure.
