-- Phase 07.4 — Client advances + advance allocations + cash refunds. Scratch only.
--
-- Three new tables land here:
--   client_advances       — a client's deposit / return-overflow / overpayment
--                           balance. One row per source; `remaining` is the
--                           live pot; `amount_initial` is immutable history.
--   advance_allocations   — n:m link from an advance to the payments row it
--                           produced when used against an invoice.
--   cash_refunds          — a separate financial document for physical money
--                           returned to the client. Requires a confirmer id.
--
-- Also extends `payments.source` with 'cash_refund' and 'advance_use' so the
-- unified ledger continues to carry one row per money movement.
--
-- Fully idempotent via information_schema probes. No historical row is
-- touched. The main DB stays untouched until the owner's deploy window.

CREATE TABLE IF NOT EXISTS client_advances (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    client_id INT UNSIGNED NOT NULL,
    amount_initial DECIMAL(15,2) NOT NULL,
    remaining DECIMAL(15,2) NOT NULL,
    source ENUM('deposit','return_overflow','overpayment') NOT NULL DEFAULT 'deposit',
    source_return_id INT UNSIGNED NULL,
    source_invoice_id INT UNSIGNED NULL,
    payment_method VARCHAR(20) NULL,
    status ENUM('active','exhausted','refunded','reversed') NOT NULL DEFAULT 'active',
    note TEXT NULL,
    idempotency_key VARCHAR(64) NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS advance_allocations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    advance_id INT UNSIGNED NOT NULL,
    payment_id INT UNSIGNED NOT NULL,
    invoice_id INT UNSIGNED NOT NULL,
    company_id INT UNSIGNED NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    idempotency_key VARCHAR(64) NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cash_refunds (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    client_id INT UNSIGNED NOT NULL,
    source_invoice_id INT UNSIGNED NULL,
    source_return_id INT UNSIGNED NULL,
    source_advance_id INT UNSIGNED NULL,
    amount DECIMAL(15,2) NOT NULL,
    refund_number VARCHAR(50) NOT NULL,
    reason TEXT NOT NULL,
    confirmed_by INT UNSIGNED NOT NULL,
    payment_method VARCHAR(20) NOT NULL DEFAULT 'cash',
    note TEXT NULL,
    idempotency_key VARCHAR(64) NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Indexes / uniques.
SET @idx := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='client_advances' AND index_name='uq_advances_company_idem');
SET @sql := IF(@idx=0, "ALTER TABLE client_advances ADD UNIQUE KEY uq_advances_company_idem (company_id, idempotency_key)", "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='client_advances' AND index_name='idx_advances_company_client');
SET @sql := IF(@idx=0, "ALTER TABLE client_advances ADD INDEX idx_advances_company_client (company_id, client_id, status)", "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='advance_allocations' AND index_name='uq_advalloc_company_idem');
SET @sql := IF(@idx=0, "ALTER TABLE advance_allocations ADD UNIQUE KEY uq_advalloc_company_idem (company_id, idempotency_key)", "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='advance_allocations' AND index_name='idx_advalloc_advance');
SET @sql := IF(@idx=0, "ALTER TABLE advance_allocations ADD INDEX idx_advalloc_advance (advance_id)", "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='cash_refunds' AND index_name='uq_refunds_company_idem');
SET @sql := IF(@idx=0, "ALTER TABLE cash_refunds ADD UNIQUE KEY uq_refunds_company_idem (company_id, idempotency_key)", "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='cash_refunds' AND index_name='uq_refunds_company_number');
SET @sql := IF(@idx=0, "ALTER TABLE cash_refunds ADD UNIQUE KEY uq_refunds_company_number (company_id, refund_number)", "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Extend payments.source for the two new discriminators.
SET @cur := (SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payments' AND column_name='source');
SET @has := (@cur LIKE '%cash_refund%') AND (@cur LIKE '%advance_use%');
SET @sql := IF(@has=0,
    "ALTER TABLE payments MODIFY COLUMN source ENUM('cash','card','bank','transfer','return_credit','advance','reversal','cash_refund','advance_use') NOT NULL DEFAULT 'cash'",
    "SELECT 'payments.source already extended'");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Link a payments row to its advance allocation (one of them, if applicable).
SET @col := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payments' AND column_name='advance_id');
SET @sql := IF(@col=0, "ALTER TABLE payments ADD COLUMN advance_id INT UNSIGNED NULL AFTER return_id", "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='payments' AND column_name='cash_refund_id');
SET @sql := IF(@col=0, "ALTER TABLE payments ADD COLUMN cash_refund_id INT UNSIGNED NULL AFTER advance_id", "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Companies refund counter.
SET @col := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='companies' AND column_name='next_refund_number');
SET @sql := IF(@col=0, "ALTER TABLE companies ADD COLUMN next_refund_number INT UNSIGNED NOT NULL DEFAULT 1", "SELECT 1");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Seed new permission rows (scratch only). The permissions + role_permissions
-- tables are shaped by migration 017; a fresh INSERT IGNORE here keeps the
-- main DB untouched unless the owner ships this file.
INSERT IGNORE INTO permissions (slug, label) VALUES
  ('advances.manage', 'Авансы: приём и использование'),
  ('payments.refund', 'Денежный возврат');

INSERT IGNORE INTO role_permissions (role, permission_slug) VALUES
  ('owner', 'advances.manage'),
  ('admin', 'advances.manage'),
  ('manager', 'advances.manage'),
  ('cashier', 'advances.manage'),
  ('owner', 'payments.refund'),
  ('admin', 'payments.refund');
