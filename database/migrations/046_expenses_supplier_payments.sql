-- PHASE 10.2 — Expenses (FR-18) + supplier payments (FR-17 completion).
-- Both are append-only: a mistaken record is reversed by a new row that
-- points back at the original via `adjustment_of`, never edited or deleted.
-- Both draw cash OUT of a company cash account through the 10.1
-- `cash_movements` ledger in the same DB transaction.
--
-- Supplier payments are supplier-level (not per-purchase), matching the
-- already-existing supplier payable which is an aggregate across all of a
-- supplier's confirmed credit-terms purchases (Supplier::payable()) and
-- DB-SCHEMA.md §C. A purchase's own `payment_terms` flag is left untouched.

CREATE TABLE IF NOT EXISTS `expenses` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `expense_number` VARCHAR(20) NOT NULL,
  `cash_account_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL,
  `category` VARCHAR(80) NOT NULL,
  `note` VARCHAR(255) NULL,
  `expense_date` DATE NOT NULL,
  `adjustment_of` INT UNSIGNED NULL,
  `idempotency_key` VARCHAR(64) NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_expenses_company_date` (`company_id`, `expense_date`),
  UNIQUE KEY `uq_expenses_number` (`company_id`, `expense_number`),
  UNIQUE KEY `uq_expenses_idem` (`company_id`, `idempotency_key`),
  CONSTRAINT `fk_expenses_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_expenses_account` FOREIGN KEY (`cash_account_id`) REFERENCES `cash_accounts` (`id`),
  CONSTRAINT `fk_expenses_adj` FOREIGN KEY (`adjustment_of`) REFERENCES `expenses` (`id`),
  CONSTRAINT `chk_expenses_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `supplier_payments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `payment_number` VARCHAR(20) NOT NULL,
  `cash_account_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL,
  `note` VARCHAR(255) NULL,
  `adjustment_of` INT UNSIGNED NULL,
  `idempotency_key` VARCHAR(64) NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_supplier_payments_supplier` (`company_id`, `supplier_id`, `created_at`),
  UNIQUE KEY `uq_supplier_payments_number` (`company_id`, `payment_number`),
  UNIQUE KEY `uq_supplier_payments_idem` (`company_id`, `idempotency_key`),
  CONSTRAINT `fk_supplier_payments_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_supplier_payments_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`),
  CONSTRAINT `fk_supplier_payments_account` FOREIGN KEY (`cash_account_id`) REFERENCES `cash_accounts` (`id`),
  CONSTRAINT `fk_supplier_payments_adj` FOREIGN KEY (`adjustment_of`) REFERENCES `supplier_payments` (`id`),
  CONSTRAINT `chk_supplier_payments_amount` CHECK (`amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'next_expense_number');
SET @sql := IF(@col = 0,
  'ALTER TABLE `companies` ADD COLUMN `next_expense_number` INT UNSIGNED NOT NULL DEFAULT 1',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'next_supplier_payment_number');
SET @sql := IF(@col = 0,
  'ALTER TABLE `companies` ADD COLUMN `next_supplier_payment_number` INT UNSIGNED NOT NULL DEFAULT 1',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO `permissions` (`slug`, `label`, `module`) VALUES
  ('expenses.view',            'Расходы: просмотр', 'finance'),
  ('expenses.create',          'Расходы: создание и сторно', 'finance'),
  ('supplier_payments.create', 'Оплата поставщикам: создание и сторно', 'finance');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT r.role, p.slug FROM (SELECT 'owner' AS role UNION ALL SELECT 'admin') r
CROSS JOIN (SELECT 'expenses.view' AS slug UNION ALL SELECT 'expenses.create' UNION ALL SELECT 'supplier_payments.create') p;

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`) VALUES
  ('accountant', 'expenses.view');
