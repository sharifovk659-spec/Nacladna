-- Phase 07.2 — Returns (returns + return_items). Scratch only.
--
-- Scope here is INTENTIONALLY narrower than MIGRATION-PLAN.md § 027b, which
-- bundles returns + advances + allocations + extra payment columns. 07.2
-- ships only returns (FR-13 §5); advances and allocations are deferred to a
-- later 027c/027d when D-030 lands. The tables below are forward-compatible
-- with those future additions (no FK references to anything that doesn't
-- yet exist, all surrogate columns nullable where plans may evolve).
--
-- Idempotent re-apply: every CREATE TABLE uses IF NOT EXISTS; every index
-- is added via a prepared-statement guard so a partial earlier apply never
-- fails the second pass.

CREATE TABLE IF NOT EXISTS returns (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    source_invoice_id INT UNSIGNED NOT NULL,
    return_number VARCHAR(50) NOT NULL,
    return_date DATE NOT NULL,
    subtotal_credit DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    total_credit DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    status ENUM('draft','confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
    notes TEXT NULL,
    idempotency_key VARCHAR(64) NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS return_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    return_id INT UNSIGNED NOT NULL,
    source_invoice_item_id INT UNSIGNED NULL,
    product_id INT UNSIGNED NULL,
    product_name VARCHAR(200) NOT NULL,
    unit VARCHAR(20) NOT NULL DEFAULT 'шт',
    quantity DECIMAL(15,3) NOT NULL,
    unit_price DECIMAL(15,2) NOT NULL,
    line_discount_share DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    line_credit DECIMAL(15,2) NOT NULL,
    `condition` ENUM('intact','damaged') NOT NULL DEFAULT 'intact',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Return credit written back to the invoice flows through a synthetic
-- payments row (source='return_credit') so Σ payments on the source invoice
-- stays authoritative. Add the discriminator column iff it isn't there yet.
SET @col := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'payments' AND column_name = 'source'
);
SET @sql := IF(@col = 0,
    "ALTER TABLE payments ADD COLUMN source ENUM('cash','card','bank','transfer','return_credit','advance') NOT NULL DEFAULT 'cash' AFTER payment_method",
    "SELECT 'payments.source already present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'payments' AND column_name = 'return_id'
);
SET @sql := IF(@col = 0,
    "ALTER TABLE payments ADD COLUMN return_id INT UNSIGNED NULL AFTER invoice_id",
    "SELECT 'payments.return_id already present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Indexes — each added only if missing.
SET @idx := (SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'returns' AND index_name = 'uq_returns_company_number');
SET @sql := IF(@idx = 0,
    "ALTER TABLE returns ADD UNIQUE KEY uq_returns_company_number (company_id, return_number)",
    "SELECT 'uq_returns_company_number present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'returns' AND index_name = 'uq_returns_company_idem');
SET @sql := IF(@idx = 0,
    "ALTER TABLE returns ADD UNIQUE KEY uq_returns_company_idem (company_id, idempotency_key)",
    "SELECT 'uq_returns_company_idem present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'returns' AND index_name = 'idx_returns_source');
SET @sql := IF(@idx = 0,
    "ALTER TABLE returns ADD INDEX idx_returns_source (source_invoice_id)",
    "SELECT 'idx_returns_source present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'returns' AND index_name = 'idx_returns_company_date');
SET @sql := IF(@idx = 0,
    "ALTER TABLE returns ADD INDEX idx_returns_company_date (company_id, return_date)",
    "SELECT 'idx_returns_company_date present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'return_items' AND index_name = 'idx_return_items_return');
SET @sql := IF(@idx = 0,
    "ALTER TABLE return_items ADD INDEX idx_return_items_return (return_id)",
    "SELECT 'idx_return_items_return present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = 'return_items' AND index_name = 'idx_return_items_source_item');
SET @sql := IF(@idx = 0,
    "ALTER TABLE return_items ADD INDEX idx_return_items_source_item (source_invoice_item_id)",
    "SELECT 'idx_return_items_source_item present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Next number counter on companies (reuse the next_invoice_number idiom).
SET @col := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'companies' AND column_name = 'next_return_number'
);
SET @sql := IF(@col = 0,
    "ALTER TABLE companies ADD COLUMN next_return_number INT UNSIGNED NOT NULL DEFAULT 1",
    "SELECT 'companies.next_return_number present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
