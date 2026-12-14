-- 027 — Payments & invoices idempotency (financial-safety subset of plan 027).
--
-- Purpose: permanently enforce "one row per (company_id, idempotency_key)"
-- for both invoices and payments, so a double-submit or a replayed request
-- cannot create a duplicate financial record.
--
-- Scope: this is the FINANCIAL-SAFETY subset of the Phase 03 plan's
-- migration 027. The plan's full 027 also creates `returns`, `return_lines`,
-- `client_advances`, `advance_allocations` and adds several new payments
-- columns (`source`, `adjustment_of`, `cash_account_id`, `batch_id`,
-- `agent_day_id`). Those depend on migrations 019..026, 028 and 029 (not
-- yet implemented in Phase 06) and are deferred to the post-06.5 rollout
-- that lands the catalog, cash, and agent modules. The plan text in
-- docs/MIGRATION-PLAN.md has been amended to document this split (027a
-- idempotency subset — this file; 027b returns/advances/etc — later).
--
-- Idempotent: safe to run on either a fresh schema (001..018 only) or on
-- the scratch_only-preloaded schema that already carries the uq_* indexes.

ALTER TABLE invoices
    DROP INDEX IF EXISTS idx_idempotency;

CREATE UNIQUE INDEX IF NOT EXISTS uq_invoices_company_idem
    ON invoices (company_id, idempotency_key);

ALTER TABLE payments
    ADD COLUMN IF NOT EXISTS idempotency_key VARCHAR(64) NULL DEFAULT NULL AFTER note;

CREATE UNIQUE INDEX IF NOT EXISTS uq_payments_company_idem
    ON payments (company_id, idempotency_key);
