# MIGRATION PLAN (019 → 031)

All migrations are **design** here. None is executed in Phase 03. Order is linear (same `bin/migrate.php` runner used by migrations 001–018). Files land under `database/migrations/` in Phase 06.

Pre-flight for the whole series:
- `mysqldump` of production DB taken and verified (R-004).
- Local dry-run on a copy of production dump.
- GH Secrets configured so Actions can roll back on health failure.
- Owner approval for the window.

Each row below: **purpose / depends on / new & altered objects / backfill / risks / pre-check / post-check / rollback**.

---

## 019 — Catalog foundation: categories, product_units, warehouses

- **Purpose:** introduce category tree, unit lookup, warehouse model.
- **Depends on:** 018.
- **Create:** `categories`, `product_units`, `warehouses`.
- **Alter:** add `products.category_id`, `products.unit_code`, `products.fractional`, `products.pack_size`, `products.default_warehouse_id`.
- **Backfill:**
  - One warehouse per company: `INSERT INTO warehouses (company_id, name, kind) SELECT id, 'Основной склад', 'main' FROM companies;`
  - `product_units` seed: insert global rows `шт` (fractional 0, scale 0), `кг` (1,3), `л` (1,3), `упак` (0,0).
  - `products.unit_code` default `'шт'` — plus a best-effort conversion of the Mojibake `unit` enum values (`'��'→'шт'`, `'��'→'кг'`, `'�'→'л'`, `'���'→'упак'`).
  - `products.default_warehouse_id = (SELECT id FROM warehouses WHERE company_id = products.company_id LIMIT 1)`.
- **Risks:** `invoice_items.unit` still Mojibake until migration 020. Live PDFs must still render → migration 019 does **not** change `invoice_items`.
- **Pre-check:** every company has at least one row — trivially true after default insert.
- **Post-check:** `SELECT COUNT(*) FROM warehouses` = COUNT(companies); every `products.default_warehouse_id` not NULL.
- **Rollback:** drop new columns & new tables. Products keep old `unit` enum.

## 020 — Invoice & product unit normalization

- **Purpose:** replace Mojibake units with real UTF-8 values.
- **Alter:**
  - `products.unit` → ENUM('шт','кг','л','упак') with default 'шт'.
  - `invoice_items.unit` → VARCHAR(20) (free text, matches history; new rows constrained in app to `product_units.code`).
- **Backfill:** map existing rows pragmatically; store a side-table `unit_mojibake_backup(id, old_unit)` for forensic recovery if needed.
- **Risks:** existing PDFs are already generated; old `pdf_path` is preserved as is.
- **Post-check:** no row with `unit_code` outside allowed set.
- **Rollback:** restore old ENUM from backup table.

## 021 — Product stock materialisation

- **Purpose:** introduce `product_stock` as source of truth for stock per (product, warehouse).
- **Create:** `product_stock(product_id, warehouse_id, company_id, qty, updated_at)` with `CHECK (qty >= 0)` and PK composite.
- **Backfill:** for every product, insert `(product.id, products.default_warehouse_id, products.company_id, products.stock_quantity, NOW())`.
- **Risks:** app must simultaneously write to `product_stock` and legacy `products.stock_quantity` during transition (shadow-write).
- **Post-check:** `SELECT SUM(qty) FROM product_stock WHERE product_id = :p` = `products.stock_quantity`.
- **Rollback:** drop `product_stock`.

## 022 — Stock ledger: stock_movements, write_offs

- **Purpose:** append-only stock history.
- **Create:** `stock_movements`, `write_offs`.
- **Backfill:** one synthetic `stock_movements` row per product with current `product_stock.qty` and reason `initial_backfill`, cost_unit = `products.purchase_price` (or NULL).
- **Risks:** large data. Keep migration under a reasonable txn size (chunked INSERT if >100 k rows).
- **Post-check:** `SELECT SUM(qty_delta) FROM stock_movements WHERE product_id=?` = `product_stock.qty`.
- **Rollback:** drop new tables.

## 023 — Suppliers & inbound

- **Purpose:** add supplier module + inbound receipts.
- **Create:** `suppliers`, `inbound_receipts`, `inbound_lines`, `supplier_payments`, `supplier_returns`, `supplier_return_lines`.
- **Backfill:** none — historical supply not reconstructed; `COST_UNKNOWN` kept.
- **Risks:** unique keys on `(company_id, idempotency_key)` are partial — use filtered unique index.
- **Post-check:** zero data; structure validated.
- **Rollback:** drop tables.

## 024 — Inventory transfers & counts

- **Create:** `inventory_transfers`, `inventory_transfer_lines`, `inventory_counts`, `inventory_count_lines`.
- **Risks:** none.
- **Post-check:** structure.

## 025 — WAC on products + cost snapshot on invoice_items

- **Alter:** add `products.wac_cost`, `products.cost_unknown_flag`; add `invoice_items.cost_at_sale`, `invoice_items.cost_unknown`, `invoice_items.warehouse_id`.
- **Backfill:**
  - `products.wac_cost = products.purchase_price` where not NULL; else NULL, `cost_unknown_flag=TRUE`.
  - `invoice_items.cost_at_sale = NULL`, `cost_unknown=TRUE` for ALL existing rows. **Do not invent cost.** (D-034)
  - `invoice_items.warehouse_id = products.default_warehouse_id`.
  - `invoices.flags |= 1` (bit 0 = COST_UNKNOWN) for every existing non-cancelled invoice.
- **Risks:** profit reports immediately show unknown-cost sales; UI must display the warning.
- **Post-check:** every `invoice_items.cost_at_sale` of existing rows is NULL.
- **Rollback:** drop columns.

## 026 — Orders

- **Create:** `orders`, `order_lines`.
- **Alter:** `invoices.order_id FK NULL`, `invoices.source`.
- **Backfill:** `invoices.source = 'direct'` for all existing invoices.

## 027 — Returns & advances & allocations  (SPLIT in Phase 06.5.1)

To unblock permanent financial idempotency without waiting for the catalog
(019..026), agent-day (028) and cash-account (029) dependencies, the Phase 03
027 slot has been split into two files:

### 027 — Payments & invoices idempotency  (financial-safety subset, lands now)

- **File:** `database/migrations/027_payments_invoices_idempotency.sql`
- **Purpose:** enforce the "one row per (company_id, idempotency_key)" invariant on both financial tables before anything else lands.
- **Alter invoices:** DROP `idx_idempotency` (non-unique), ADD UNIQUE `uq_invoices_company_idem (company_id, idempotency_key)`. IF EXISTS / IF NOT EXISTS used so the migration is idempotent when replayed on a schema that already saw the Phase 06.3 scratch-only variant.
- **Alter payments:** ADD `idempotency_key VARCHAR(64) NULL AFTER note`, ADD UNIQUE `uq_payments_company_idem (company_id, idempotency_key)`. Both guarded with IF NOT EXISTS.
- **Backfill:** none (new column is NULL for historical rows; the UNIQUE index treats multiple NULLs as distinct in MariaDB InnoDB, so legacy rows are safe).
- **Validation:** `bin/test_migration_027.php` creates a brand-new `nakladna_e2e_migration_test` DB, replays 001..018, applies 027, asserts: indexes present, old idx removed, duplicate inserts → `1062`, re-run → no-op, `savfin_e2e` has no access to the test DB, legacy row still queryable, forced-index-drop + re-apply restores invariant. 12 / 12 green on 2026-12-14.
- **Fail-closed:** `App\Services\FinancialSchemaGuard::assertReady()` probes `information_schema` on every `PaymentService::recordPayment` / `InvoiceService::create`. In **both `production` and `staging`** this throws if either column or index is missing; in non-commercial envs it logs a warning and returns `false` so local dev keeps working.
- **Pre-check hook:** `database/migrations/027_payments_invoices_idempotency.pre.php` is loaded by `bin/migrate.php` before the DDL runs; it REFUSES application with a clear message when existing rows already violate `(company_id, idempotency_key)` on either table (historical duplicates are never auto-deleted — an operator must reconcile them manually).
- **Runner safety (Phase 06.5.2):** `bin/migrate.php` now (a) excludes subdirectories like `scratch_only/`, (b) refuses out-of-order application when a LOWER-numbered migration is still unapplied — explicit `--allow-out-of-order` is required to override, (c) propagates process env so `DB_DATABASE=...` overrides from the shell work without editing `.env`, (d) exits 2 on pre-check failure (vs. 1 on PDO error, 3 on out-of-order) so operators can script around specific blockers.
- **Partial-DDL recovery:** if a DBA manually drops `uq_payments_company_idem` (or deletes the `migrations` row), a subsequent `bin/migrate.php` run re-applies 027 cleanly and restores the invariant (`IF NOT EXISTS` semantics).
- **Decision on partial unique:** no partial unique index — MariaDB's InnoDB treats multiple `NULL`s as distinct, so the UNIQUE index already behaves "filtered" for the `NULL`-idempotency_key case. A generated column would complicate backfill and buy nothing.

### 027b — Returns  (PARTIAL LANDED IN PHASE 07.2 — scratch only)

Split further per 2026-12-14 Phase 07.2 decision — the full 027b bundle (advances, allocations, extra payment columns) depended on tables that still do not exist in main (phases 08–10). To unblock the sales-return lifecycle without creating dangling FKs we ship only the **returns** subset now, under the same `027b_` prefix:

- **File:** `database/migrations/027b_returns.sql` (scratch-applied 2026-12-14).
- **Create:** `returns`, `return_items`.
- **Alter payments:** ADD `source ENUM(...,'return_credit','advance')`, ADD `return_id INT UNSIGNED NULL`. No `adjustment_of`, `cash_account_id`, `batch_id`, or `agent_day_id` yet — those arrive with their owning phase.
- **Alter companies:** ADD `next_return_number INT UNSIGNED NOT NULL DEFAULT 1`.
- **Depends on:** nothing in-main that is not already present. Pure additive DDL guarded by `information_schema` probes.
- **Scratch-only for now:** main-DB deploy is owner-gated and will ship alongside Phase 07.3 (advances) so the finance surface moves in one coherent window.

### 027d — Advances & Cash Refunds  (APPLIED 2026-12-14 — Phase 07.4, scratch only)

- **Create:** `client_advances`, `advance_allocations`, `cash_refunds`.
- **Alter payments:** extend `source` enum with `'advance_use','cash_refund'`; ADD `advance_id`, `cash_refund_id`.
- **Alter companies:** ADD `next_refund_number INT UNSIGNED NOT NULL DEFAULT 1`.
- **Seeds:** permissions `advances.manage` (owner+admin+manager+cashier) + `payments.refund` (owner+admin).
- **Depends on:** 027b (returns surface) applied — our overflow strategy writes `source_return_id` back-references. Pure additive DDL otherwise, fully `information_schema`-guarded.
- **Scratch-only.** Main-DB deploy owner-gated (tracked as R-074).

## Migration-numbering exception register

Numbering drift that MUST be preserved to satisfy "не меняй уже применённые миграции":

| Applied # | File | Phase | Plan slot per original §028+ | Resolution |
|-----------|------|-------|-------------------------------|------------|
| 028 | `028_invoices_due_date.sql` (scratch only) | 07.1 | — (invoice.due_date was unplanned) | **Keep 028** for due_date. Original plan-028 (Agents) renumbered to **030_agents.sql** below. |
| 027b | `027b_returns.sql` (scratch only) | 07.2 | 027b (Returns subset of original plan-027b bundle) | **Keep 027b.** Applied *after* 028 was already recorded; `bin/migrate.php --allow-out-of-order` was used **once with explicit reviewer approval** (this plan entry). Not a standing permission. |
| 027c | `027c_debt_payments.sql` (scratch only) | 07.3 | — (debt management — adds `invoices.status='returned'`, `payments.source='reversal'`, `payments.reverses_payment_id`, `payments.batch_id`, unique one-reversal invariant) | **Keep 027c.** Same reviewer-approved out-of-order policy as 027b — the file is additive, idempotent, references nothing from future phases. Applied 2026-12-14. |
| 027d | `027d_advances_refunds.sql` (scratch only) | 07.4 | — (advances & cash refunds — adds `client_advances`, `advance_allocations`, `cash_refunds`, `payments.source ∪ {advance_use, cash_refund}`, `payments.advance_id`, `payments.cash_refund_id`, `companies.next_refund_number`, seeds `advances.manage` + `payments.refund`) | **Keep 027d.** Same reviewer-approved out-of-order policy — additive, idempotent, closes R-072. Applied 2026-12-14. |
| 027e | `027e_payments_adjust_permission.sql` (scratch only) | Staging-readiness audit | — (closes R-073 — seeds the `permissions` catalog row + `role_permissions` grants for `payments.adjust`, added to `PermissionRegistry::ALL` in 07.3 but never migrated; **empirically confirmed MISSING** on a genuinely clean throwaway DB during the staging-readiness migration dry-run, 2026-12-14) | **Keep 027e.** Same reviewer-approved out-of-order policy — additive, idempotent (`INSERT IGNORE`), fixes a real non-owner-admin 403 gap. Applied to a clean dry-run DB and to scratch 2026-12-14; **not yet applied to `nakladna_db`** (main-DB deploy owner-gated). |
| 033 | `033_categories_warehouses_foundation.sql` | 08.1 | 019 (Catalog foundation: categories, product_units, warehouses) | **Renumbered to 033** — first free slot after the plan's current ceiling (032), same convention as 028→032's Agents move. Plan-019's full scope (`product_units`, `products.unit_code/fractional/pack_size`) is deliberately **not** implemented yet — Phase 08.1 keeps the existing free-text `products.unit` column and ships only `categories`, `warehouses`, `product_stocks`, `products.category_id`. `product_stock` (plan-021, source-of-truth stock-per-warehouse) is similarly **not yet wired into `InvoiceService`/`ReturnService`** — `products.stock_quantity` stays authoritative; `product_stocks` is an additive mirror synced on product create/edit only. Applied to `nakladna_db` (local) and `nakladna_e2e_scratch` 2026-12-16. Plan slots 019–026 remain otherwise un-landed; a future phase doing the full warehouse/stock-ledger build should either consume 019–026 as originally numbered (with `--allow-out-of-order`, reviewer-approved) or continue the renumbered-forward convention. |
| 034 | `034_categories_warehouses_design_fields.sql` | 08.1 completion | — (not a separate plan-019 field; added after comparing the live build against the owner's approved `SAVFIN.zip` mockups W02/W10/W11) | **Next number after 033**, same renumbered-forward series. Additive-only: `categories.parent_id` (self-FK, `ON DELETE SET NULL`) + `categories.description`; `warehouses.address` + `warehouses.responsible_name`. All four nullable, no backfill. Closes the gap between the Phase-08.1 build and the approved mockups (category hierarchy with cycle-guard in `Category::isDescendant`, warehouse contact fields). Applied to `nakladna_db` (local) and `nakladna_e2e_scratch` 2026-12-16. |
| 035 | `035_suppliers_purchases.sql` | 08.2 | — (simplified vs. plan's full `DATABASE-STRUCTURE.md` suppliers/purchases schema: a single `purchases`+`purchase_items` pair with a `draft/confirmed/cancelled` status enum, mirroring the proven Invoice/Return pattern, instead of the two-step `purchase_orders`→`purchase_receipts` pipeline, `landed_cost_share`, `supplier_returns`, or `supplier_payments`/`supplier_allocations` tables) | **Next number after 034**, same renumbered-forward series. New tables: `suppliers` (company-scoped, unique `(company_id, tax_id)`), `purchases` (unique `(company_id, purchase_number)` and `(company_id, idempotency_key)`), `purchase_items`. Additive `companies.next_purchase_number`. Seeds `suppliers.*`/`purchases.*` permissions for owner/admin (full) and manager (view/create only — no confirm/cancel). Receiving targets only the company's single default warehouse (same `product_stocks` mirror convention as 033/034 — no duplicate stock source). No WAC/landed-cost computation and no supplier-payments/returns-to-supplier ledger — deliberately deferred per owner's "не имитируй ещё не реализованные финансовые операции". Supplier payable is a read model (`Supplier::payable` = sum of confirmed credit-terms purchases), not a ledger table. Applied to `nakladna_db` (local) and `nakladna_e2e_scratch` 2026-12-16. |

| 036 | `036_stock_movements.sql` | 08.3 | 021/022 (stock ledger + movement history, simplified) | **Next number after 035**, same renumbered-forward series. New tables: `stock_movements` (immutable per-product/warehouse ledger rows with `movement_type`, `condition_type`, `qty_signed`, `balance_after`, `reference_type/id`, unique `(company_id, idempotency_key)`), `stock_transfers` (header for inter-warehouse moves, unique `(company_id, transfer_number)` and `(company_id, idempotency_key)`), `product_stock_damaged` (quarantine quantity per product/warehouse, never sellable). Additive `companies.next_transfer_number`. Seeds `stock.view`/`stock.transfer`/`stock.adjust` permissions (owner/admin full; manager view-only). `product_stocks` (from 033) becomes the real single per-warehouse source of truth from this migration on, written only through `StockService::move()`; `products.stock_quantity` (the pre-existing company-wide cached total) is left untouched — existing write paths in Invoice/PurchaseService/ReturnService keep writing it exactly as before, with one additive `StockService::*` call alongside each. No WAC/landed-cost recomputation — deliberately out of scope per owner's phase-boundary instruction. Applied to `nakladna_db` (local) and `nakladna_e2e_scratch` 2026-12-16. |

| 037 | `037_wac_costing.sql` | 08.4 | 023/024 (WAC costing + COGS, simplified — no landed-cost allocation table) | **Next number after 036**, same renumbered-forward series. Additive-only: `invoice_items.cost_price` and `return_items.cost_price` (both nullable DECIMAL(15,2) — the frozen WAC/original-sale-cost snapshot, NULL means "unknown", never 0); permission `reports.profit.view` seeded for owner/admin only (manager excluded, per BUSINESS-LOGIC.md §7 "агент не видит закупочную стоимость без cost.read"). `products.purchase_price` (already nullable since migration 007) becomes the running company-wide WAC, recomputed in-place by `PurchaseService::confirm()` — no new column needed for the running average itself. Applied to `nakladna_db` (local) and `nakladna_e2e_scratch` 2026-12-16. |

| 038 | `038_inventory.sql` | 08.5 | — (stocktaking, not in the original plan's numbered slots; modeled per BUSINESS-LOGIC.md §5 "Инвентаризация: снимок версии, факт, разница, approve, движение на разницу; конфликт требует нового снимка") | **Next number after 037**, same renumbered-forward series. New tables: `inventory_sessions` (header, unique `(company_id, session_number)` and `(company_id, idempotency_key)`, scope `full`/`partial`, status `draft`/`confirmed`/`cancelled`), `inventory_items` (one row per counted product, `book_quantity` + `snapshot_at` version snapshot, nullable `actual_quantity`/`discrepancy_reason`, unique `(session_id, product_id)`). Additive `companies.next_inventory_number`. `stock_movements.movement_type` ENUM extended with `inventory_surplus`/`inventory_shortfall` (posted only through `StockService::move()`, never a new write path). Seeds `inventory.view`/`inventory.create`/`inventory.confirm`/`inventory.cancel` permissions (owner/admin full; manager view+create only, matching the W08 mockup's "требуется право проведения" — confirm is gated) — added to `PermissionRegistry::ALL` in the same change (lesson from 08.2/08.3's omission, see PROJECT-STATUS.md). An inventory adjustment never touches `products.purchase_price` (WAC) — it is a quantity correction, not a cost-bearing receipt. Applied to `nakladna_db` (local) and `nakladna_e2e_scratch` 2026-12-16. |

| 039 | `039_sales_agents.sql` | 09.1 | 032 (Agents — this slot is the ENTITY/ACCESS subset only; `agent_days`/`agent_assignments`/`invoices.agent_day_id`/`payments.agent_day_id` remain unimplemented, deferred to the owning 09.x sub-phase) | **Next number after 038**, same renumbered-forward series. No new tables: `company_users.role`/`role_permissions.role`/`employee_invites.role` ENUMs gain `'sales_agent'`; seeds `agents.view`/`agents.create`/`agents.edit`/`agents.block` (owner/admin only, explicit grants — no manager, no `sales_agent` row at all, so an agent has zero permissions by default). An agent is a `company_users` row with role=`sales_agent`, invited via the pre-existing `employee_invites`/Telegram-join mechanism — zero new auth tables. Applied to `nakladna_db` (local) and `nakladna_e2e_scratch` 2026-12-16. |

| 040 | `040_agent_routes.sql` | 09.2 | 039 (Agent routes — client assignment + daily visit routing subset only; van-sales/orders/cash/settlement remain unimplemented, deferred to a later 09.x sub-phase) | New tables: `agent_clients` (company_id/agent_id/client_id, unique per triple), `agent_routes` (one per company/agent/date), `agent_route_visits` (ordered, status `planned/done/skipped`). Seeds `routes.view`/`routes.manage` (owner/admin only, explicit grants). Applied to `nakladna_e2e_scratch`; **deployed to production on 2026-12-16** together with 039–043 (owner-authorized deploy; backup + isolated-copy migration test + health/smoke all PASS). |

| 041 | `041_agent_stock_orders.sql` | 09.3 + 09.4 | 040 (Agent stock handover/return + agent orders/sale/delivery — van-sales cash collection/settlement-to-owner remains unimplemented, deferred to a later 09.x sub-phase) | New tables: `agent_stock` (per-agent balance + running `avg_cost`), `agent_stock_transfers`/`agent_stock_transfer_items` (handover = pending→confirmed document; return = single-step), `agent_stock_movements` (immutable ledger: `handover_in`/`return_out`/`sale_out`), `agent_orders`/`agent_order_items` (status `new→confirmed→in_delivery→delivered/cancelled`, one invoice per order set only at the single delivery event). Adds `companies.next_agent_transfer_number`/`next_agent_order_number`, `invoices.source_type`/`source_id` (tags agent-order-sourced invoices so `Invoice::cancel`/`softDelete` can refuse them — their stock origin is `agent_stock`, not the warehouse, so the existing `restoreStock()` would misattribute a cancel/delete). Seeds `agent_stock.view`/`agent_stock.manage`/`agent_orders.view` (owner/admin only, explicit grants). No change to `products.stock_quantity`'s write paths from Phases 07/08 — handover/return deliberately never touch it (internal relocation, matching the existing warehouse-transfer precedent); only the agent-order delivery path adds one new direct decrement, paired with the agent-balance decrement in the same transaction. Applied to `nakladna_e2e_scratch` only (scratch DB; not deployed, not applied to `nakladna_db` local mirror or production). |

| 042 | `042_agent_cash_settlement.sql` | 09.5 + 09.6 | 041 (Agent payment collection, client returns against agent-delivered orders, and cash handover-to-owner with confirmation — closes the last unimplemented 09.x sub-phase) | Alters `agent_stock_movements.movement_type` to add `client_return_in`. New tables: `agent_cash` (one balance row per company+agent), `agent_cash_movements` (immutable ledger: `collected_in`/`handover_out`), `agent_cash_handovers` (`doc_number`, `status` `pending→confirmed/cancelled`, `idempotency_key`). Adds `companies.next_agent_cash_handover_number`. Seeds `agent_cash.view`/`agent_cash.manage` (owner/admin only, same pattern as `agent_stock.*`). Applied to `nakladna_e2e_scratch` only (scratch DB; not deployed, not applied to `nakladna_db` local mirror or production). |

| 043 | `043_agent_cash_payment_idempotency.sql` | 09.5 | 042 (Idempotency guard for agent payment collection) | Adds `agent_cash_movements.idempotency_key` + unique `(company_id, agent_id, idempotency_key)`, because the pre-existing shared `PaymentService::applyMulti()` accepts an `$idempotencyKey` parameter but never enforces it anywhere in its body (a pre-existing gap, confirmed by code inspection; left unchanged rather than risk-edited — the replay guard lives one layer up, in `AgentCashService`/`AgentCash` instead). Applied to `nakladna_e2e_scratch` only (scratch DB; not deployed, not applied to `nakladna_db` local mirror or production). |

| 044 | `044_agent_commissions.sql` | 09.7 + 09.8 | 043 (Agent commission + owner/agent reports — closes Phase 09 end-to-end) | Adds `company_users.commission_rate` (percent, owner-set, optional). New table `agent_commission_payouts` (amount, note, idempotency-keyed, unique `(company_id, agent_id, idempotency_key)`). Seeds `agent_commission.view`/`agent_commission.manage`/`agent_reports.view` (owner/admin only). Commission accrual is never stored — always recomputed live from `invoices`/`returns` joined through `agent_orders.agent_id` (see `D-054` in `DECISIONS.md`); only the payout is persisted. Applied to `nakladna_e2e_scratch` only (scratch DB; not deployed, not applied to `nakladna_db` local mirror or production). |
| 045 | `045_finance_cash_accounts.sql` | 10.1 | 044 | New `cash_accounts` (one default «Касса владельца» seeded per existing company) and append-only `cash_movements` (CHECK: exactly one of `amount_in`/`amount_out` > 0; unique `(company_id, idempotency_key)`; `adjustment_of` self-FK). Seeds `finance.view`/`finance.manage` (owner/admin) + `finance.view` for `accountant`. Opening balance 0 — no backfill of historical cash (D-057 rule 6). Applied to `nakladna_e2e_scratch` only; **not deployed**. |
| 046 | `046_expenses_supplier_payments.sql` | 10.2 | 045 | New append-only `expenses` and `supplier_payments` (amount > 0 CHECK, `adjustment_of` self-FK, per-company numbers via `companies.next_expense_number`/`next_supplier_payment_number`, unique idempotency keys). Seeds `expenses.view`/`expenses.create`/`supplier_payments.create` (owner/admin) + `expenses.view` for `accountant`. Applied to `nakladna_e2e_scratch` only; **not deployed**. |
| 047 | `047_cash_reconciliation.sql` | 10.3 | 046 | `cash_reconciliations` (counted ≥ 0, unique idempotency key, per-company numbers via `companies.next_cash_reconciliation_number`), `cash_movements.role` ENUM gains `reconciliation`, permission `finance.reconcile` (owner/admin). Applied to `nakladna_e2e_scratch` only; **not deployed**. |
| 048 | `048_platform_billing.sql` | 13 | 047 | New `platform_plans` (seeded with existing prices), `platform_settings`, `subscription_payments` (unique idempotency key per company), `platform_admins`, `admin_audit_log`. Additive only; applied to scratch, NOT to production. |

Future migrations must land in strict numeric order unless a new row is added to this table first, with owner sign-off recorded in `DECISIONS.md`.

## 029 — Finance: cash accounts, movements, transfers, expenses, period_locks

- **Create:** `cash_accounts`, `cash_movements`, `cash_transfers`, `expenses`, `period_locks`.
- **Backfill:** 
  - One company-cash account per company: `INSERT INTO cash_accounts (company_id, name, owner_type, currency, opening_balance) SELECT id, 'Касса', 'company', 'TJS', 0 FROM companies;`
  - **No** historical cash movements are invented — previous payments remain as `payments` rows; the ledger starts fresh for new money.
- **Risks:** disjointness of past `payments` and future `cash_movements` means cash reports pre-migration are "N/A for cash" (bank/card unaffected). Document in release notes.

## 030 — Governance: telegram_updates, api_idempotency, fiscal_events, notifications

- **Create:** four tables.
- **Backfill:** none.

## 031 — Invoice extensions & flags finalization

- **Alter:** `invoices.confirmed_at`, `invoices.cancelled_at`, `invoices.warehouse_id`.
- **Backfill:**
  - `invoices.confirmed_at = invoices.created_at` for invoices not in `draft` status (best-effort proxy).
  - `invoices.cancelled_at = invoices.updated_at` for `status='cancelled'`.
  - `invoices.warehouse_id = products.default_warehouse_id` of any line; else default company warehouse.
- **Risks:** `confirmed_at` is an approximation; mark it in release notes.

## 032 — Agents  (renumbered from legacy plan-028)

Original plan-028 is moved here (first free slot after the plan's current ceiling) to free number 028 for `028_invoices_due_date` (applied to scratch in Phase 07.1; see numbering exception register above).

- **Create:** `agent_days`, `agent_assignments`.
- **Alter:** `invoices.agent_day_id FK NULL`; `payments.agent_day_id FK NULL`.
- **Alter company_users.role:** add `'sales_agent'` to ENUM.
- **Backfill:** none.

---

## Post-series dry-run checklist

1. All 13 new migrations apply cleanly to a copy of production.
2. All existing 18 migrations still show as applied.
3. Smoke tests still PASS (same `bin/smoke_*.php`).
4. PHPUnit CI suite still PASS.
5. No table dropped; no column dropped.
6. Row counts preserved on: `users, companies, company_users, clients, products, invoices, invoice_items, payments, subscriptions, subscription_history, activity_logs, invoice_qr_codes, employee_invites, permissions, role_permissions, company_user_permissions, migrations`.
7. Spot-check: pick 3 companies and verify `products.stock_quantity = SUM(product_stock.qty) for that company`.

## Safe rollback

- Every migration listed above is reversible by dropping the newly created objects and columns, since **no legacy column is removed**. If a step fails, rollback cascades from the failure point downward.
- Production rollback cadence: GH Actions workflow already has a backup-and-restore step (`deploy.yml`). Combined with `mysqldump` pre-deploy, we can recover from any catastrophic migration failure within ≤ 60 minutes.

## Do not do

- Do not change the Mojibake `invoice_items.unit` in-place on ENUM without the side-table backup.
- Do not invent historical cost. `cost_at_sale = NULL` is the correct outcome for pre-WAC invoices.
- Do not drop `products.stock_quantity`, `invoices.payment_status`, `invoices.deleted_at` in this series — they are deprecated-but-live.
- Do not change existing primary keys.
- Do not execute any of these in Phase 03.
| 049 | `049_platform_support.sql` | 13 | 048 | `platform_promo_codes`, `subscription_payments.promo_code/discount`, `support_tickets`, `support_messages`, `support_access_requests`, `platform_invites` — additive |
| 050 | `050_marketing_leads.sql` | 14 | 049 | `platform_leads` (PII, 12-month retention) — additive |
| 051 | `051_security_hardening.sql` | 15 | 050 | `platform_admin_mfa` — additive |
| 052 | `052_invoice_returned_payment_status.sql` | 13 | 051 | `invoices.payment_status` + `returned`; repairs empty labels |
| 053 | `053_subscription_notices.sql` | 13 | 052 | `subscription_notices` (one reminder per company/period/kind) — additive |
| 054 | `054_support_center.sql` | 13 | 053 | Support Center: `support_tickets` (nullable company/user, source, topic, Telegram fields, unread marker, new statuses), `support_messages` (files, delivery, duplicate key), `support_bot_users`, `support_bot_updates`, `support_admin_links`. Existing rows kept; applied to scratch only |
