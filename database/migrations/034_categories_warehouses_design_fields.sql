-- PHASE 08.1 completion — align categories/warehouses with approved SAVFIN
-- mockups W02/W10/W11: category hierarchy + description, warehouse
-- address/responsible contact. Additive only, nullable, no backfill needed.

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categories' AND COLUMN_NAME = 'parent_id');
SET @sql := IF(@col = 0,
  'ALTER TABLE `categories` ADD COLUMN `parent_id` INT UNSIGNED NULL AFTER `company_id`, ADD KEY `idx_categories_parent` (`parent_id`), ADD CONSTRAINT `fk_categories_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categories' AND COLUMN_NAME = 'description');
SET @sql := IF(@col = 0,
  'ALTER TABLE `categories` ADD COLUMN `description` VARCHAR(500) NULL AFTER `name`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'warehouses' AND COLUMN_NAME = 'address');
SET @sql := IF(@col = 0,
  'ALTER TABLE `warehouses` ADD COLUMN `address` VARCHAR(255) NULL AFTER `name`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'warehouses' AND COLUMN_NAME = 'responsible_name');
SET @sql := IF(@col = 0,
  'ALTER TABLE `warehouses` ADD COLUMN `responsible_name` VARCHAR(150) NULL AFTER `address`',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
