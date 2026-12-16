-- PHASE 08.5 — Stocktaking (Инвентаризация).
--
-- Model (BUSINESS-LOGIC.md §5): a session takes a per-line *snapshot* of the
-- book quantity (`inventory_items.book_quantity` + `snapshot_at`), the user
-- enters the *fact* (`actual_quantity`), the signed difference is computed on
-- confirm, and confirm is the only moment stock moves — a draft never touches
-- `product_stocks`/`products.stock_quantity` (same draft-is-inert rule as
-- purchases/invoices). If `product_stocks` has changed since a line's
-- snapshot (e.g. a sale happened mid-count), confirm refuses that line,
-- re-snapshots it and clears its `actual_quantity`/`discrepancy_reason`,
-- forcing a fresh recount — "требуй повторной проверки" — instead of either
-- posting against stale data or losing the concurrent sale's movement.
--
-- An inventory adjustment never touches `products.purchase_price` (WAC):
-- it is a quantity correction, not a cost-bearing receipt.

CREATE TABLE IF NOT EXISTS `inventory_sessions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `session_number` VARCHAR(20) NOT NULL,
  `scope` ENUM('full','partial') NOT NULL DEFAULT 'partial',
  `status` ENUM('draft','confirmed','cancelled') NOT NULL DEFAULT 'draft',
  `notes` VARCHAR(255) NULL,
  `idempotency_key` VARCHAR(64) NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `confirmed_by` INT UNSIGNED NULL,
  `confirmed_at` DATETIME NULL,
  `cancelled_by` INT UNSIGNED NULL,
  `cancelled_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_inv_session_number` (`company_id`, `session_number`),
  UNIQUE KEY `uq_inv_session_idem` (`company_id`, `idempotency_key`),
  KEY `idx_inv_sessions_company` (`company_id`, `status`),
  CONSTRAINT `fk_is_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_is_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `inventory_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `session_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `book_quantity` DECIMAL(12,3) NOT NULL,
  `snapshot_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `actual_quantity` DECIMAL(12,3) NULL,
  `discrepancy_reason` VARCHAR(255) NULL,
  `counted_by` INT UNSIGNED NULL,
  `counted_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_inv_item` (`session_id`, `product_id`),
  KEY `idx_inv_items_session` (`session_id`),
  CONSTRAINT `fk_ii_session` FOREIGN KEY (`session_id`) REFERENCES `inventory_sessions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ii_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'next_inventory_number');
SET @sql := IF(@col = 0,
  'ALTER TABLE `companies` ADD COLUMN `next_inventory_number` INT UNSIGNED NOT NULL DEFAULT 1',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- New ledger movement types for stocktaking adjustments (StockService::move()).
ALTER TABLE `stock_movements` MODIFY COLUMN `movement_type` ENUM(
  'purchase_receipt','sale','sale_cancel',
  'return_intact','return_damaged',
  'transfer_out','transfer_in',
  'adjustment_in','adjustment_out',
  'inventory_surplus','inventory_shortfall'
) NOT NULL;

INSERT INTO `permissions` (`slug`, `label`, `module`) VALUES
('inventory.view', 'Инвентаризация: просмотр', 'inventory'),
('inventory.create', 'Инвентаризация: создание и пересчёт', 'inventory'),
('inventory.confirm', 'Инвентаризация: проведение', 'inventory'),
('inventory.cancel', 'Инвентаризация: отмена черновика', 'inventory')
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`);

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT 'owner', slug FROM permissions WHERE slug IN ('inventory.view','inventory.create','inventory.confirm','inventory.cancel');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT 'admin', slug FROM permissions WHERE slug IN ('inventory.view','inventory.create','inventory.confirm','inventory.cancel');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`) VALUES
('manager', 'inventory.view'),
('manager', 'inventory.create');
