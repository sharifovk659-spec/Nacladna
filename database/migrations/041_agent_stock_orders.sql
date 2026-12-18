-- PHASE 09.3 + 09.4: agent stock handover/return + agent orders/delivery (scratch DB only).

CREATE TABLE IF NOT EXISTS `agent_stock` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `agent_id` INT UNSIGNED NOT NULL COMMENT 'company_users.id of the sales_agent',
  `product_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
  `avg_cost` DECIMAL(15,2) NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_agent_stock` (`company_id`, `agent_id`, `product_id`),
  KEY `idx_as_agent` (`agent_id`),
  CONSTRAINT `fk_as_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_as_agent`   FOREIGN KEY (`agent_id`)   REFERENCES `company_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_as_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_stock_transfers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `agent_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `direction` ENUM('handover','return') NOT NULL,
  `status` ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
  `doc_number` VARCHAR(50) NOT NULL,
  `idempotency_key` VARCHAR(64) NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `confirmed_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `confirmed_at` DATETIME NULL,
  UNIQUE KEY `uq_ast_number` (`company_id`, `doc_number`),
  KEY `idx_ast_idem` (`company_id`, `idempotency_key`),
  KEY `idx_ast_agent` (`agent_id`, `status`),
  CONSTRAINT `fk_ast_company`   FOREIGN KEY (`company_id`)   REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ast_agent`     FOREIGN KEY (`agent_id`)     REFERENCES `company_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ast_warehouse` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_stock_transfer_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `transfer_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(15,3) NOT NULL,
  `cost_price` DECIMAL(15,2) NULL,
  KEY `idx_asti_transfer` (`transfer_id`),
  CONSTRAINT `fk_asti_transfer` FOREIGN KEY (`transfer_id`) REFERENCES `agent_stock_transfers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_asti_product`  FOREIGN KEY (`product_id`)  REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_stock_movements` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `agent_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `movement_type` ENUM('handover_in','return_out','sale_out') NOT NULL,
  `qty_signed` DECIMAL(15,3) NOT NULL,
  `balance_after` DECIMAL(15,3) NOT NULL,
  `reference_type` VARCHAR(32) NULL,
  `reference_id` INT UNSIGNED NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_asm_agent_product` (`agent_id`, `product_id`),
  KEY `idx_asm_reference` (`reference_type`, `reference_id`),
  CONSTRAINT `fk_asm_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_asm_agent`   FOREIGN KEY (`agent_id`)   REFERENCES `company_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_asm_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `companies`
  ADD COLUMN `next_agent_transfer_number` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `next_invoice_number`;

-- PHASE 09.4

CREATE TABLE IF NOT EXISTS `agent_orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `agent_id` INT UNSIGNED NOT NULL,
  `client_id` INT UNSIGNED NOT NULL,
  `order_number` VARCHAR(50) NOT NULL,
  `status` ENUM('new','confirmed','in_delivery','delivered','cancelled') NOT NULL DEFAULT 'new',
  `idempotency_key` VARCHAR(64) NULL,
  `invoice_id` INT UNSIGNED NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `confirmed_at` DATETIME NULL,
  `delivered_at` DATETIME NULL,
  `cancelled_at` DATETIME NULL,
  UNIQUE KEY `uq_ao_number` (`company_id`, `order_number`),
  KEY `idx_ao_idem` (`company_id`, `idempotency_key`),
  KEY `idx_ao_agent` (`agent_id`, `status`),
  KEY `idx_ao_client` (`client_id`),
  CONSTRAINT `fk_ao_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ao_agent`   FOREIGN KEY (`agent_id`)   REFERENCES `company_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ao_client`  FOREIGN KEY (`client_id`)  REFERENCES `clients` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ao_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_order_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `product_name` VARCHAR(255) NOT NULL,
  `unit` VARCHAR(20) NOT NULL DEFAULT 'шт',
  `quantity` DECIMAL(15,3) NOT NULL,
  `unit_price` DECIMAL(15,2) NOT NULL,
  `delivered_quantity` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
  `line_total` DECIMAL(15,2) NOT NULL,
  KEY `idx_aoi_order` (`order_id`),
  CONSTRAINT `fk_aoi_order`   FOREIGN KEY (`order_id`)   REFERENCES `agent_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_aoi_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `companies`
  ADD COLUMN `next_agent_order_number` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `next_agent_transfer_number`;

ALTER TABLE `invoices`
  ADD COLUMN `source_type` VARCHAR(32) NULL AFTER `idempotency_key`,
  ADD COLUMN `source_id` INT UNSIGNED NULL AFTER `source_type`,
  ADD KEY `idx_invoices_source` (`source_type`, `source_id`);

INSERT IGNORE INTO `permissions` (`slug`, `label`, `module`) VALUES
  ('agent_stock.view',   'Просмотр остатков у агентов', 'agents'),
  ('agent_stock.manage', 'Передача и возврат товара агентам', 'agents'),
  ('agent_orders.view',  'Просмотр заказов агентов', 'agents');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT r.role, p.slug FROM (SELECT 'owner' AS role UNION ALL SELECT 'admin') r
CROSS JOIN (SELECT 'agent_stock.view' AS slug UNION ALL SELECT 'agent_stock.manage' UNION ALL SELECT 'agent_orders.view') p;
