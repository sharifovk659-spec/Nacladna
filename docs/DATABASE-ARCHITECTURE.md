# DATABASE ARCHITECTURE — SAVFIN Wholesale

Target: cover the 27 FRs and the Phase 02 business logic over a single MariaDB 10.4 / MySQL 8.x schema. InnoDB only. utf8mb4 / utf8mb4_unicode_ci. Decimal money, strict SQL mode in Phase 06.

This document gives the big picture. The field-level spec lives in `DATA-DICTIONARY.md`; the ERD in `DATABASE-ERD.md`; the migration sequence in `MIGRATION-PLAN.md`; the DB-side invariants in `DATABASE-INVARIANTS.md`; locking and tx rules in `TRANSACTION-STRATEGY.md`; the mapping to the 60 tests in `BUSINESS-TEST-SCENARIOS.md` §15 (extended here).

---

## 1. Principles

1. **Tenant isolation** on the schema level: every mutable business table carries `company_id`, with a foreign key to `companies` and an index starting with `company_id`. Super-admin platform tables are explicitly separated.
2. **Append-only ledgers** for money and stock. Reversals are new rows with pointers to the original.
3. **WAC on products**; **historical cost snapshot** on invoice lines. Two different cost columns on purpose.
4. **Idempotency, two-tier:** short-TTL cache for repeated requests + **permanent unique keys** on financial rows (`idempotency_key`).
5. **Soft delete** for business documents (`deleted_at`); **never** for financial rows (payments, cash_movements, write_offs, expenses, advances).
6. **Explicit state** columns, not derived from timestamps.
7. **Backfill without invention**: existing rows that lack new columns (e.g., unknown WAC) are left `NULL` and flagged, never forged.
8. **Compatibility:** 18 existing migrations are kept; migration series 019+ adds and backfills without renaming or dropping live tables.

---

## 2. Domains

Eight domains map to the FR set:

| Domain | Primary tables | FRs |
|---|---|---|
| Identity & tenancy | `users`, `companies`, `company_users`, `company_user_permissions`, `employee_invites`, `permissions`, `role_permissions` | FR-01, FR-02, FR-20 |
| Catalog | `products`, `categories`, `product_units`, `warehouses`, `product_stock` | FR-05, FR-06 |
| Supply | `suppliers`, `inbound_receipts`, `inbound_lines`, `supplier_payments`, `supplier_returns` | FR-07, FR-08 |
| Inventory ledger | `stock_movements`, `write_offs`, `inventory_counts`, `inventory_count_lines`, `inventory_transfers`, `inventory_transfer_lines` | FR-06, FR-14, FR-15 |
| Sales & debt | `clients`, `orders`, `order_lines`, `invoices`, `invoice_items`, `payments`, `client_advances`, `advance_allocations`, `returns`, `return_lines`, `invoice_qr_codes` | FR-04, FR-09, FR-10, FR-11, FR-12, FR-13 |
| Agents | `agent_days`, `agent_assignments`, `agent_returns_to_warehouse` (virtual warehouse rows live inside `warehouses`+`stock_movements`) | FR-16 |
| Finance | `cash_accounts`, `cash_movements`, `expenses`, `cash_transfers`, `period_locks` | FR-17, FR-18 |
| Governance & platform | `subscriptions`, `subscription_history`, `activity_logs`, `telegram_updates`, `api_idempotency`, `fiscal_events`, `notifications` | FR-21, FR-22, FR-23, FR-24, FR-26 |

---

## 3. Count

- **Existing tables:** 17 business + 1 meta (`migrations`) = **18**.
- **Projected new tables (Phase 03):** 32.
- **Projected tables total:** **50**.

New tables, by domain:

- Catalog: `categories`, `product_units`, `warehouses`, `product_stock` → **4**.
- Supply: `suppliers`, `inbound_receipts`, `inbound_lines`, `supplier_payments`, `supplier_returns`, `supplier_return_lines` → **6**.
- Inventory ledger: `stock_movements`, `write_offs`, `inventory_counts`, `inventory_count_lines`, `inventory_transfers`, `inventory_transfer_lines` → **6**.
- Sales & debt extensions: `orders`, `order_lines`, `client_advances`, `advance_allocations`, `returns`, `return_lines` → **6**.
- Agents: `agent_days`, `agent_assignments` → **2**.
- Finance: `cash_accounts`, `cash_movements`, `expenses`, `cash_transfers`, `period_locks` → **5**.
- Governance: `telegram_updates`, `api_idempotency`, `fiscal_events`, `notifications` → **4** (three cross-cutting + notifications for FR-21).

Legacy columns to extend on existing tables (Phase 03 design, applied in migrations):

- `products`: add `category_id`, `wac_cost`, `fractional`, `pack_size`, `cost_unknown_flag`, `warehouse_id_default`.
- `invoice_items`: add `cost_at_sale`, `cost_unknown` (boolean), `warehouse_id`, `agent_day_id`.
- `invoices`: add `source` (`direct | order:N | agent_day:N`), `confirmed_at`, `cancelled_at`, `flags` (bitmask), `order_id` (FK, nullable).
- `payments`: add `adjustment_of` (FK self), `idempotency_key` (unique within company), `source` (`cash|advance|return_credit`), `cash_account_id` (FK nullable), `batch_id` (UUID nullable).
- `clients`: no change at launch; `segment_id` deferred (D-020).
- `subscriptions`: no change at launch (status already supports lifecycle).

---

## 4. Tenant isolation tactics

- Every new business table has `company_id INT UNSIGNED NOT NULL` + `KEY idx_<table>_company (company_id, ...)`.
- Every FK that crosses tenant boundaries is pointed at `companies(id) ON DELETE CASCADE` (hard remove supported for defunct tenants with owner's explicit decision, not through app).
- Every WHERE in application code filters by `company_id`. The DB catches a missing filter at the index level (bad plans are visible in slow log; Phase 16 adds a query linter).
- Platform tables (`permissions`, `role_permissions`, `migrations`, `telegram_updates`, `api_idempotency`) are **not** tenant-scoped; this is intentional and documented.

---

## 5. Compatibility with existing data

- `companies` currently has `currency='TJS'`, `timezone='Asia/Dushanbe'`, `language='ru'`. New schema keeps these defaults.
- `invoices.status` enum stays. Added `source`, `confirmed_at`, `cancelled_at`, `flags` as nullable → no backfill risk.
- `products` keeps `purchase_price`, `sale_price`, `stock_quantity` for the transitional period. Phase 06 migration:
  - `wac_cost` backfilled as `purchase_price` where present; `NULL` otherwise with `cost_unknown_flag=TRUE`.
  - `stock_quantity` remains as a materialized summary; the authoritative source becomes `product_stock(product_id, warehouse_id)` filled by `stock_movements`.
- `invoice_items.unit` currently Mojibake-garbled from a bad character set in migration (`'��','��','�','���'`). Phase 06 migration normalizes to the real ENUM `('шт','кг','л','упак')` and backfills by mapping existing values pragmatically.
- `payments` is already shape-compatible for append-only; the migration adds `adjustment_of`, `idempotency_key`, `cash_account_id`, `source`, `batch_id` as nullable.
- Existing company `#7` subscription (`trial_end=2026-07-31`) is preserved; its effective status becomes `expired` via computed rule (already corrected in Admin Dashboard patch locally).

No existing row is dropped or rewritten destructively by Phase 03 migrations.

---

## 6. Materialized vs. computed

- `product_stock.qty` is **materialized** from `stock_movements`. Kept in sync via application code inside the stock-mutating transaction; a nightly job validates `SUM(stock_movements.qty_delta) = product_stock.qty`.
- `clients.debt` is **computed**, not stored. Dashboards use a query; frequent ad-hoc computation is acceptable at the current scale.
- `cash_accounts.balance` is **computed** from `cash_movements`, same rule.
- `invoices.paid_amount` and `invoices.debt_amount` are **materialized** on the row for performance of debt listing; updated inside the payment transaction. Consistency invariant I-SAL-02.
- `product.wac_cost` is **materialized**; recomputed on inbound confirm only (D-002).

---

## 7. Fiscal hook

- Append-only `fiscal_events` table captures every invoice/return/refund/expense confirmation with `status='pending'`, `payload_json`, no provider wired. Interface `FiscalProvider` enabled only if a provider is configured in the future. This is the minimum shape that lets Tajikistan fiscal integration slot in without schema break (D-004).

---

## 8. Reports

Reports are read-only queries over the above tables. No materialized views required at MVP scale; Phase 10 may add cached summaries if a report gets slow. No duplicated denormalized tables at the start — keep the ledger as the only truth.

---

## 9. Non-functional notes

- Strict mode: `STRICT_ALL_TABLES, NO_ENGINE_SUBSTITUTION`; set at session start by `app/Core/Database.php`.
- `innodb_default_row_format=DYNAMIC`, `innodb_file_per_table=ON`.
- Collation `utf8mb4_unicode_ci` across the board (the server already uses it).
- Timezone: server session `+05:00`; dates stored as `DATETIME` without timezone, interpreted as Asia/Dushanbe at the application boundary.
- Index strategy: composite indexes starting with `company_id`. Avoid hot-spot indexes that start with a timestamp.

---

## 10. Future-proofing hooks

- `product_segments` (D-020) deferred; table will live under Catalog.
- `multi_currency` (D-003) deferred; `currency` column stays on `companies` but all monetary rows are TJS-implicit — swap in Phase post-18.
- `email/sms` channels (D-019) deferred; `notifications` table has `channel` column anticipating it.
- `period_locks` ships in Phase 03 as a passive structure; usage switch is a Phase 10 toggle.
