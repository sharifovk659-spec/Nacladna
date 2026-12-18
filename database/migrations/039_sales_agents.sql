-- PHASE 09.1 — Sales agents: entity + access layer only.
--
-- Scope: an agent is a `company_users` row with role='sales_agent', created
-- and invited via the EXISTING employee-invite/Telegram-join mechanism
-- (same as managers/cashiers), so the architecture stays consistent with
-- Phase 07/08. No money, stock-at-agent, routes, or settlement tables yet —
-- those are later Phase 09 sub-phases (van sales, cash separation, agent_days
-- per docs/DB-SCHEMA.md §F and docs/MIGRATION-PLAN.md "032 — Agents").
--
-- By design, 'sales_agent' gets ZERO role_permissions rows here: an agent
-- must see nothing (cost price, other agents, company financials, reports)
-- beyond their own identity/cabinet until the owning sub-phase grants it.

ALTER TABLE `company_users`
  MODIFY COLUMN `role` ENUM('owner','admin','manager','cashier','accountant','sales_agent') NOT NULL DEFAULT 'cashier';

ALTER TABLE `role_permissions`
  MODIFY COLUMN `role` ENUM('owner','admin','manager','cashier','accountant','sales_agent') NOT NULL;

ALTER TABLE `employee_invites`
  MODIFY COLUMN `role` ENUM('admin','manager','cashier','accountant','sales_agent') NOT NULL;

INSERT INTO `permissions` (`slug`, `label`, `module`) VALUES
('agents.view', 'Агенты: просмотр', 'agents'),
('agents.create', 'Агенты: добавление', 'agents'),
('agents.edit', 'Агенты: редактирование', 'agents'),
('agents.block', 'Агенты: блокировка', 'agents')
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`);

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT 'owner', slug FROM permissions WHERE slug IN ('agents.view','agents.create','agents.edit','agents.block');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT 'admin', slug FROM permissions WHERE slug IN ('agents.view','agents.create','agents.edit','agents.block');
