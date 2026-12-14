-- Phase 07.3 — Debt & Payments Management. Scratch only.
--
-- Three additive invariants land here:
--   1. `invoices.status` learns `'returned'` so a sale fully covered by
--      return credit (not by real money) is distinguishable from a real
--      `paid` sale. SM-01 depends on this.
--   2. `payments.source` learns `'reversal'` and `payments.reverses_payment_id`
--      links a reversal row to the original. A reversal is never a delete —
--      the original row stays in the ledger.
--   3. `payments.batch_id` groups the per-invoice payments that a single
--      multi-invoice allocation creates, so audit can walk the group.
--
-- Every ALTER is idempotent via information_schema probes so a re-apply
-- is safe. The migration never touches historical data.

-- 1. Invoice status enum — add 'returned' as a new terminal state.
SET @cur := (
    SELECT COLUMN_TYPE FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'invoices' AND column_name = 'status'
);
SET @has := (@cur LIKE '%returned%');
SET @sql := IF(@has = 0,
    "ALTER TABLE invoices MODIFY COLUMN status ENUM('draft','unpaid','partial','paid','cancelled','returned') NOT NULL DEFAULT 'draft'",
    "SELECT 'invoices.status already has returned' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Payments source — add 'reversal'.
SET @cur := (
    SELECT COLUMN_TYPE FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'payments' AND column_name = 'source'
);
SET @has := (@cur LIKE '%reversal%');
SET @sql := IF(@has = 0,
    "ALTER TABLE payments MODIFY COLUMN source ENUM('cash','card','bank','transfer','return_credit','advance','reversal') NOT NULL DEFAULT 'cash'",
    "SELECT 'payments.source already has reversal' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. Payments reversal link + batch id.
SET @col := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'payments' AND column_name = 'reverses_payment_id'
);
SET @sql := IF(@col = 0,
    "ALTER TABLE payments ADD COLUMN reverses_payment_id INT UNSIGNED NULL AFTER return_id",
    "SELECT 'reverses_payment_id present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'payments' AND column_name = 'batch_id'
);
SET @sql := IF(@col = 0,
    "ALTER TABLE payments ADD COLUMN batch_id VARCHAR(64) NULL AFTER reverses_payment_id",
    "SELECT 'batch_id present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. Indexes.
SET @idx := (SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'payments' AND index_name = 'idx_payments_reverses');
SET @sql := IF(@idx = 0,
    "ALTER TABLE payments ADD INDEX idx_payments_reverses (reverses_payment_id)",
    "SELECT 'idx_payments_reverses present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'payments' AND index_name = 'idx_payments_batch');
SET @sql := IF(@idx = 0,
    "ALTER TABLE payments ADD INDEX idx_payments_batch (batch_id)",
    "SELECT 'idx_payments_batch present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. One-reversal-per-original invariant. A payment row can be reversed at
--    most once. Enforced at the DB level with a UNIQUE on reverses_payment_id
--    for rows where it is NOT NULL (MariaDB InnoDB treats multiple NULLs as
--    distinct, so this is effectively a filtered unique).
SET @idx := (SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'payments' AND index_name = 'uq_payments_reverses_single');
SET @sql := IF(@idx = 0,
    "ALTER TABLE payments ADD UNIQUE KEY uq_payments_reverses_single (reverses_payment_id)",
    "SELECT 'uq_payments_reverses_single present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
