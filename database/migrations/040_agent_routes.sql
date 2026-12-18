-- PHASE 09.2: client assignment + routes/visits for sales agents (scratch DB only).

CREATE TABLE IF NOT EXISTS `agent_clients` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `agent_id` INT UNSIGNED NOT NULL COMMENT 'company_users.id of the sales_agent',
  `client_id` INT UNSIGNED NOT NULL,
  `assigned_by` INT UNSIGNED NOT NULL COMMENT 'users.id of the owner/admin who assigned',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_agent_client` (`company_id`, `agent_id`, `client_id`),
  KEY `idx_ac_agent` (`agent_id`),
  KEY `idx_ac_client` (`client_id`),
  CONSTRAINT `fk_ac_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ac_agent`   FOREIGN KEY (`agent_id`)   REFERENCES `company_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ac_client`  FOREIGN KEY (`client_id`)  REFERENCES `clients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_routes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `company_id` INT UNSIGNED NOT NULL,
  `agent_id` INT UNSIGNED NOT NULL COMMENT 'company_users.id of the sales_agent',
  `route_date` DATE NOT NULL,
  `created_by` INT UNSIGNED NOT NULL COMMENT 'users.id of the owner/admin who created the route',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_agent_route_date` (`company_id`, `agent_id`, `route_date`),
  KEY `idx_ar_agent_date` (`agent_id`, `route_date`),
  CONSTRAINT `fk_ar_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ar_agent`   FOREIGN KEY (`agent_id`)   REFERENCES `company_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `agent_route_visits` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `route_id` INT UNSIGNED NOT NULL,
  `client_id` INT UNSIGNED NOT NULL,
  `visit_order` INT UNSIGNED NOT NULL DEFAULT 1,
  `planned_time` TIME NULL,
  `status` ENUM('planned','done','skipped') NOT NULL DEFAULT 'planned',
  `completed_at` DATETIME NULL,
  `notes` VARCHAR(500) NULL,
  KEY `idx_arv_route` (`route_id`),
  KEY `idx_arv_client` (`client_id`),
  CONSTRAINT `fk_arv_route`  FOREIGN KEY (`route_id`)  REFERENCES `agent_routes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_arv_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `permissions` (`slug`, `label`, `module`) VALUES
  ('routes.view',   'Просмотр маршрутов агентов', 'agents'),
  ('routes.manage', 'Назначение клиентов и маршрутов агентам', 'agents');

INSERT IGNORE INTO `role_permissions` (`role`, `permission_slug`)
SELECT r.role, p.slug FROM (SELECT 'owner' AS role UNION ALL SELECT 'admin') r
CROSS JOIN (SELECT 'routes.view' AS slug UNION ALL SELECT 'routes.manage') p;
