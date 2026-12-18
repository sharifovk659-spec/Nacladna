-- PHASE 09.5 + 09.6: agent cash collection, client returns via agent, cash handover to owner.
-- Scratch DB only.

ALTER TABLE `agent_stock_movements`
  MODIFY COLUMN `movement_type` ENUM('handover_in','return_out','sale_out','client_return_in') NOT NULL;

CREATE TABLE IF NOT EXISTS `agent_cash` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `agent_id` INT UNSIGNED NOT NULL COMMENT 'company_users.id of the sales_agent',
  `balance` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_agent_cash` (`company_id`, `agent_id`),
  CONSTRAINT `fk_acash_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_acash_agent`   FOREIGN KEY (`agent_id`)   REFERENCES `company_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_cash_movements` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `agent_id` INT UNSIGNED NOT NULL,
  `movement_type` ENUM('collected_in','handover_out') NOT NULL,
  `amount_signed` DECIMAL(15,2) NOT NULL,
  `balance_after` DECIMAL(15,2) NOT NULL,
  `reference_type` VARCHAR(32) NULL,
  `reference_id` INT UNSIGNED NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_acm_agent` (`agent_id`, `created_at`),
  KEY `idx_acm_reference` (`reference_type`, `reference_id`),
  CONSTRAINT `fk_acm_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_acm_agent`   FOREIGN KEY (`agent_id`)   REFERENCES `company_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_cash_handovers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `agent_id` INT UNSIGNED NOT NULL,
  `doc_number` VARCHAR(50) NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL,
  `status` ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
  `idempotency_key` VARCHAR(64) NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `confirmed_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `confirmed_at` DATETIME NULL,
  UNIQUE KEY `uq_ach_number` (`company_id`, `doc_number`),
  KEY `idx_ach_idem` (`company_id`, `idempotency_key`),
  KEY `idx_ach_agent` (`agent_id`, `status`),
  CONSTRAINT `fk_ach_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ach_agent`   FOREIGN KEY (`agent_id`)   REFERENCES `company_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `companies`
  ADD COLUMN `next_agent_cash_handover_number` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `next_agent_order_number`;

INSERT IGNORE INTO `permissions` (`slug`, `label`, `module`) VALUES
  ('agent_cash.view',   'Просмотр кассы агентов', 'agents'),
  ('agent_cash.manage', 'Подтверждение сдачи денег агентами', 'agents');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT r.role, p.slug FROM (SELECT 'owner' AS role UNION ALL SELECT 'admin') r
CROSS JOIN (SELECT 'agent_cash.view' AS slug UNION ALL SELECT 'agent_cash.manage') p;
