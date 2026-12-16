-- PHASE 08.3 — Warehouse stock movements (ledger).
-- `product_stocks` becomes the real per-warehouse source of truth, driven
-- exclusively through StockService. `products.stock_quantity` stays the
-- company-wide cached total (unchanged write paths in Invoice/Return/Purchase
-- keep updating it directly) so existing financial logic is not touched —
-- this migration only adds the ledger + transfer + quarantine tables that
-- sit alongside it. No duplicate "source of truth": product_stocks rows are
-- now only ever mutated via StockService::move(), never by direct SQL.

CREATE TABLE IF NOT EXISTS `stock_movements` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `movement_type` ENUM(
    'purchase_receipt','sale','sale_cancel',
    'return_intact','return_damaged',
    'transfer_out','transfer_in',
    'adjustment_in','adjustment_out'
  ) NOT NULL,
  `condition_type` ENUM('intact','damaged') NOT NULL DEFAULT 'intact',
  `qty_signed` DECIMAL(12,3) NOT NULL,
  `balance_after` DECIMAL(12,3) NOT NULL,
  `reference_type` VARCHAR(30) NULL,
  `reference_id` INT UNSIGNED NULL,
  `reason` VARCHAR(100) NULL,
  `notes` VARCHAR(255) NULL,
  `idempotency_key` VARCHAR(64) NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_stock_movement_idem` (`company_id`, `idempotency_key`),
  KEY `idx_stock_movements_product_wh` (`product_id`, `warehouse_id`, `created_at`),
  KEY `idx_stock_movements_company` (`company_id`, `created_at`),
  CONSTRAINT `fk_sm_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sm_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`),
  CONSTRAINT `fk_sm_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `stock_transfers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `transfer_number` VARCHAR(20) NOT NULL,
  `from_warehouse_id` INT UNSIGNED NOT NULL,
  `to_warehouse_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(12,3) NOT NULL,
  `notes` VARCHAR(255) NULL,
  `idempotency_key` VARCHAR(64) NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_transfer_company_number` (`company_id`, `transfer_number`),
  UNIQUE KEY `uq_transfer_company_idem` (`company_id`, `idempotency_key`),
  CONSTRAINT `fk_st_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_st_from_wh` FOREIGN KEY (`from_warehouse_id`) REFERENCES `warehouses` (`id`),
  CONSTRAINT `fk_st_to_wh` FOREIGN KEY (`to_warehouse_id`) REFERENCES `warehouses` (`id`),
  CONSTRAINT `fk_st_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quarantine for damaged returns — tracked separately from sellable
-- `product_stocks`, per BUSINESS-LOGIC.md: "damaged уходит в quarantine ...
-- не становится доступным товаром". Visibility only in this sub-phase;
-- no write-off/disposal workflow yet.
CREATE TABLE IF NOT EXISTS `product_stock_damaged` (
  `product_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(12,3) NOT NULL DEFAULT 0,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`product_id`, `warehouse_id`),
  CONSTRAINT `fk_psd_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_psd_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'next_transfer_number');
SET @sql := IF(@col = 0,
  'ALTER TABLE `companies` ADD COLUMN `next_transfer_number` INT UNSIGNED NOT NULL DEFAULT 1',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT INTO `permissions` (`slug`, `label`, `module`) VALUES
('stock.view', 'Остатки и движения: просмотр', 'stock'),
('stock.transfer', 'Перемещения между складами', 'stock'),
('stock.adjust', 'Приход/расход (ручная корректировка)', 'stock')
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`);

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT 'owner', slug FROM permissions WHERE slug IN ('stock.view','stock.transfer','stock.adjust');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT 'admin', slug FROM permissions WHERE slug IN ('stock.view','stock.transfer','stock.adjust');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`) VALUES
('manager', 'stock.view');
