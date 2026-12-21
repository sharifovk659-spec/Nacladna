-- 053: one expiry message per company, period end and kind (PHASE 13). Additive.
CREATE TABLE IF NOT EXISTS `subscription_notices` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `company_id` INT UNSIGNED NOT NULL,
  `kind` ENUM('expiring','expired') NOT NULL,
  `period_end` DATETIME NOT NULL,
  `sent_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notice` (`company_id`, `kind`, `period_end`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
