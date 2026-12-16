-- PHASE 08.4 — WAC costing & gross profit.
-- `products.purchase_price` (already nullable from migration 007) becomes the
-- running company-wide weighted-average cost, recomputed by
-- PurchaseService::confirm() on every receipt. This migration only adds the
-- historical cost SNAPSHOT columns that freeze that WAC at the moment stock
-- actually moves, so later re-averaging never rewrites already-reported
-- sales/returns:
--   invoice_items.cost_price — WAC at the moment of sale (NULL = unknown,
--     never 0 — "не заменять неизвестную стоимость нулём").
--   return_items.cost_price  — copied from the source invoice_item's
--     cost_price at return time, so a return always reverses COGS at the
--     ORIGINAL sale cost, never the product's current (possibly different) WAC.

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoice_items' AND COLUMN_NAME = 'cost_price');
SET @sql := IF(@col = 0,
  'ALTER TABLE `invoice_items` ADD COLUMN `cost_price` DECIMAL(15,2) NULL AFTER `line_total`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'return_items' AND COLUMN_NAME = 'cost_price');
SET @sql := IF(@col = 0,
  'ALTER TABLE `return_items` ADD COLUMN `cost_price` DECIMAL(15,2) NULL AFTER `line_credit`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Cost/profit visibility is its own permission (RBAC protection of purchase
-- price & profit per BUSINESS-LOGIC.md §7 "агент не видит закупочную
-- стоимость без cost.read"): owner/admin only, NOT manager — unlike
-- `reports.view` which manager already has for sales/debt/returns reports.
INSERT INTO `permissions` (`slug`, `label`, `module`) VALUES
('reports.profit.view', 'Отчёт по прибыли и себестоимости', 'reports')
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`);

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT 'owner', slug FROM permissions WHERE slug = 'reports.profit.view';

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT 'admin', slug FROM permissions WHERE slug = 'reports.profit.view';
