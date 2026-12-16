-- PHASE 08.2 — Suppliers & Purchases (foundation).
-- Scope: supplier CRUD, purchase draft->confirm->cancel lifecycle, atomic
-- stock receipt into the default warehouse (single-warehouse receiving —
-- multi-warehouse transfer/receiving is a later sub-phase), payable tracked
-- as a simple sum of confirmed credit-terms purchases (no supplier payments
-- / returns-to-supplier ledger yet — explicitly out of scope, not imitated).

CREATE TABLE IF NOT EXISTS `suppliers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(200) NOT NULL,
  `phone` VARCHAR(30) NULL,
  `address` VARCHAR(255) NULL,
  `tax_id` VARCHAR(50) NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_suppliers_company` (`company_id`),
  UNIQUE KEY `uq_supplier_company_taxid` (`company_id`, `tax_id`),
  CONSTRAINT `fk_suppliers_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'companies' AND COLUMN_NAME = 'next_purchase_number');
SET @sql := IF(@col = 0,
  'ALTER TABLE `companies` ADD COLUMN `next_purchase_number` INT UNSIGNED NOT NULL DEFAULT 1',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS `purchases` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `purchase_number` VARCHAR(20) NOT NULL,
  `status` ENUM('draft','confirmed','cancelled') NOT NULL DEFAULT 'draft',
  `payment_terms` ENUM('credit','paid') NOT NULL DEFAULT 'credit',
  `subtotal` DECIMAL(15,2) NOT NULL DEFAULT 0,
  `discount_amount` DECIMAL(15,2) NOT NULL DEFAULT 0,
  `total_amount` DECIMAL(15,2) NOT NULL DEFAULT 0,
  `notes` VARCHAR(255) NULL,
  `idempotency_key` VARCHAR(64) NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `confirmed_at` DATETIME NULL,
  `cancelled_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_purchase_company_number` (`company_id`, `purchase_number`),
  UNIQUE KEY `uq_purchase_company_idem` (`company_id`, `idempotency_key`),
  KEY `idx_purchases_supplier` (`supplier_id`),
  KEY `idx_purchases_company_status` (`company_id`, `status`),
  CONSTRAINT `fk_purchases_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_purchases_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`),
  CONSTRAINT `fk_purchases_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `purchase_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `purchase_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NULL,
  `product_name` VARCHAR(200) NOT NULL,
  `unit` VARCHAR(20) NOT NULL,
  `quantity` DECIMAL(12,3) NOT NULL,
  `unit_cost` DECIMAL(15,2) NOT NULL,
  `line_total` DECIMAL(15,2) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_purchase_items_purchase` (`purchase_id`),
  CONSTRAINT `fk_pi_purchase` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pi_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `permissions` (`slug`, `label`, `module`) VALUES
('suppliers.view', 'Поставщики: просмотр', 'suppliers'),
('suppliers.create', 'Поставщики: создание', 'suppliers'),
('suppliers.edit', 'Поставщики: редактирование', 'suppliers'),
('purchases.view', 'Закупки: просмотр', 'purchases'),
('purchases.create', 'Закупки: создание', 'purchases'),
('purchases.confirm', 'Закупки: подтверждение', 'purchases'),
('purchases.cancel', 'Закупки: отмена', 'purchases')
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`);

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT 'owner', slug FROM permissions WHERE slug IN
  ('suppliers.view','suppliers.create','suppliers.edit','purchases.view','purchases.create','purchases.confirm','purchases.cancel');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT 'admin', slug FROM permissions WHERE slug IN
  ('suppliers.view','suppliers.create','suppliers.edit','purchases.view','purchases.create','purchases.confirm','purchases.cancel');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`) VALUES
('manager', 'suppliers.view'), ('manager', 'suppliers.create'), ('manager', 'suppliers.edit'),
('manager', 'purchases.view'), ('manager', 'purchases.create');
