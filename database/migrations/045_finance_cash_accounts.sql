-- PHASE 10.1 — Finance foundation: company cash accounts + append-only cash
-- ledger (FR-17). One default "Касса владельца" company account is seeded
-- per existing company so the feature is usable immediately; multiple named
-- accounts (bank/cash split, per-account UI) are a documented later scope
-- (DB-SCHEMA.md §G already supports it structurally). Agent cash
-- (agent_cash / agent_cash_movements, Phase 09) is NOT touched or migrated
-- here — it stays its own ledger; this migration only adds the company-side
-- account that a confirmed agent cash handover credits into (09.6 wiring,
-- additive only, see AgentCashService::confirmHandover).

CREATE TABLE IF NOT EXISTS `cash_accounts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `owner_type` ENUM('company','agent') NOT NULL DEFAULT 'company',
  `owner_user_id` INT UNSIGNED NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'TJS',
  `opening_balance` DECIMAL(15,2) NOT NULL DEFAULT 0,
  `status` ENUM('active','archived') NOT NULL DEFAULT 'active',
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_cash_accounts_company` (`company_id`, `owner_type`),
  CONSTRAINT `fk_cash_accounts_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cash_movements` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `cash_account_id` INT UNSIGNED NOT NULL,
  `amount_in` DECIMAL(15,2) NOT NULL DEFAULT 0,
  `amount_out` DECIMAL(15,2) NOT NULL DEFAULT 0,
  `role` ENUM('payment_in','return_refund','expense','supplier_payment','handover_in','handover_out','adjustment') NOT NULL,
  `ref_type` VARCHAR(40) NULL,
  `ref_id` INT UNSIGNED NULL,
  `note` VARCHAR(255) NULL,
  `idempotency_key` VARCHAR(64) NULL,
  `adjustment_of` BIGINT UNSIGNED NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_cash_movements_account` (`company_id`, `cash_account_id`, `created_at`),
  UNIQUE KEY `uq_cash_movements_idem` (`company_id`, `idempotency_key`),
  CONSTRAINT `fk_cash_movements_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cash_movements_account` FOREIGN KEY (`cash_account_id`) REFERENCES `cash_accounts` (`id`),
  CONSTRAINT `fk_cash_movements_adj` FOREIGN KEY (`adjustment_of`) REFERENCES `cash_movements` (`id`),
  CONSTRAINT `chk_cash_movements_sides` CHECK (
    (`amount_in` > 0 AND `amount_out` = 0) OR (`amount_out` > 0 AND `amount_in` = 0)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed one default company cash account per existing company.
INSERT INTO `cash_accounts` (`company_id`, `name`, `owner_type`, `is_default`)
SELECT c.id, 'Касса владельца', 'company', 1
FROM `companies` c
WHERE NOT EXISTS (
  SELECT 1 FROM `cash_accounts` ca WHERE ca.company_id = c.id AND ca.owner_type = 'company' AND ca.is_default = 1
);

INSERT IGNORE INTO `permissions` (`slug`, `label`, `module`) VALUES
  ('finance.view',   'Касса и счета: просмотр', 'finance'),
  ('finance.manage', 'Касса и счета: внесение/выдача денег', 'finance');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT r.role, p.slug FROM (SELECT 'owner' AS role UNION ALL SELECT 'admin') r
CROSS JOIN (SELECT 'finance.view' AS slug UNION ALL SELECT 'finance.manage') p;

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`) VALUES
  ('accountant', 'finance.view');
