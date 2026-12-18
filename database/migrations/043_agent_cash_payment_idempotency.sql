-- PHASE 09.5: agent-side idempotency guard for payment collection.
-- `PaymentService::applyMulti()` accepts an idempotency_key parameter but does
-- not currently enforce it (pre-existing gap in that shared service, out of
-- this phase's scope to change). This column lets AgentCashService::collectPayment
-- refuse a replayed double-submit itself, without touching the shared service.

ALTER TABLE `agent_cash_movements`
  ADD COLUMN `idempotency_key` VARCHAR(64) NULL AFTER `reference_id`,
  ADD UNIQUE KEY `uq_acm_collect_idem` (`company_id`, `agent_id`, `idempotency_key`);
