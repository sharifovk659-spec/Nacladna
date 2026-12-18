-- PHASE 10.3 — cash reconciliation (K09): the owner counts the till, the system
-- records the difference as a linked append-only adjustment movement.
CREATE TABLE IF NOT EXISTS `cash_reconciliations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `cash_account_id` INT UNSIGNED NOT NULL,
  `reconciliation_number` VARCHAR(20) NOT NULL,
  `expected` DECIMAL(15,2) NOT NULL,
  `counted` DECIMAL(15,2) NOT NULL,
  `difference` DECIMAL(15,2) NOT NULL,
  `note` VARCHAR(255) NULL,
  `idempotency_key` VARCHAR(64) NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_cash_recon_number` (`company_id`, `reconciliation_number`),
  UNIQUE KEY `uq_cash_recon_idem` (`company_id`, `idempotency_key`),
  KEY `idx_cash_recon_company` (`company_id`, `created_at`),
  CONSTRAINT `fk_cash_recon_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cash_recon_account` FOREIGN KEY (`cash_account_id`) REFERENCES `cash_accounts` (`id`),
  CONSTRAINT `chk_cash_recon_counted` CHECK (`counted` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `cash_movements`
  MODIFY COLUMN `role` ENUM('payment_in','return_refund','expense','supplier_payment','handover_in','handover_out','adjustment','reconciliation') NOT NULL;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'next_cash_reconciliation_number');
SET @sql := IF(@col = 0,
  'ALTER TABLE `companies` ADD COLUMN `next_cash_reconciliation_number` INT UNSIGNED NOT NULL DEFAULT 1',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT IGNORE INTO `permissions` (`slug`, `label`, `module`) VALUES
  ('finance.reconcile', 'Касса: сверка', 'finance');
INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`) VALUES
  ('owner', 'finance.reconcile'), ('admin', 'finance.reconcile');
