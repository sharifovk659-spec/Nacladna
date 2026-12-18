-- PHASE 09.7 + 09.8: agent commission (flat % of net sales, accrual computed
-- live from real invoices/returns, never stored/incremented) + owner/agent
-- reports. Scratch DB only.
--
-- Commission scheme follows the approved AG15 mockup ("Пример правила · 5%
-- чистых продаж") per the owner's explicit instruction this phase — see
-- docs/DECISIONS.md for the record resolving the previously-open product
-- question in docs/PRODUCT-REQUIREMENTS.md §7.

ALTER TABLE `company_users`
  ADD COLUMN `commission_rate` DECIMAL(5,2) NULL COMMENT 'Percent of net sales, owner-set, sales_agent only' AFTER `display_name`;

CREATE TABLE IF NOT EXISTS `agent_commission_payouts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `agent_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL,
  `note` VARCHAR(255) NULL,
  `idempotency_key` VARCHAR(64) NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_acp_agent` (`agent_id`, `created_at`),
  UNIQUE KEY `uq_acp_idem` (`company_id`, `agent_id`, `idempotency_key`),
  CONSTRAINT `fk_acp_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_acp_agent`   FOREIGN KEY (`agent_id`)   REFERENCES `company_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `permissions` (`slug`, `label`, `module`) VALUES
  ('agent_commission.view',   'Просмотр комиссии агентов', 'agents'),
  ('agent_commission.manage', 'Настройка ставки и выплата комиссии', 'agents'),
  ('agent_reports.view',      'Отчёты и контроль эффективности агентов', 'agents');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT r.role, p.slug FROM (SELECT 'owner' AS role UNION ALL SELECT 'admin') r
CROSS JOIN (SELECT 'agent_commission.view' AS slug UNION ALL SELECT 'agent_commission.manage' UNION ALL SELECT 'agent_reports.view') p;
