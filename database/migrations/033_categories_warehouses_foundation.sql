-- PHASE 08.1 — Product catalog & warehouse foundation
-- Additive only: existing products.stock_quantity stays authoritative for
-- InvoiceService/ReturnService (untouched). product_stocks is a per-warehouse
-- mirror maintained on product create/edit, seeded here from current stock.

CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_category_company_name` (`company_id`, `name`),
  CONSTRAINT `fk_categories_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `warehouses` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_warehouse_company_name` (`company_id`, `name`),
  CONSTRAINT `fk_warehouses_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_stocks` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(12,3) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_stock_product_warehouse` (`product_id`, `warehouse_id`),
  CONSTRAINT `fk_stock_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_stock_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add category link to products (nullable, no impact on existing rows)
SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'category_id'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `products` ADD COLUMN `category_id` INT UNSIGNED NULL AFTER `company_id`, ADD KEY `idx_products_category` (`category_id`), ADD CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- One default warehouse per existing company
INSERT INTO `warehouses` (`company_id`, `name`, `is_default`, `status`)
SELECT c.id, 'Основной склад', 1, 'active'
FROM `companies` c
WHERE NOT EXISTS (SELECT 1 FROM `warehouses` w WHERE w.company_id = c.id AND w.is_default = 1);

-- Mirror current product stock into each product's default warehouse
INSERT INTO `product_stocks` (`product_id`, `warehouse_id`, `quantity`)
SELECT p.id, w.id, p.stock_quantity
FROM `products` p
JOIN `warehouses` w ON w.company_id = p.company_id AND w.is_default = 1
ON DUPLICATE KEY UPDATE `quantity` = VALUES(`quantity`);

-- Permissions
INSERT INTO `permissions` (`slug`, `label`, `module`) VALUES
('categories.view', 'Категории: просмотр', 'categories'),
('categories.create', 'Категории: создание', 'categories'),
('categories.edit', 'Категории: редактирование', 'categories'),
('warehouses.view', 'Склады: просмотр', 'warehouses'),
('warehouses.create', 'Склады: создание', 'warehouses'),
('warehouses.edit', 'Склады: редактирование', 'warehouses')
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`);

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT 'owner', slug FROM permissions WHERE slug IN
  ('categories.view','categories.create','categories.edit','warehouses.view','warehouses.create','warehouses.edit');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT 'admin', slug FROM permissions WHERE slug IN
  ('categories.view','categories.create','categories.edit','warehouses.view','warehouses.create','warehouses.edit');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`) VALUES
('manager', 'categories.view'), ('manager', 'categories.create'), ('manager', 'categories.edit'),
('manager', 'warehouses.view');
