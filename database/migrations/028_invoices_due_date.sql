-- Phase 07.1 — payment deadline column on invoices.
-- Backward compatible: new column is NULLable with no default change to existing rows.
-- Index supports upcoming overdue-debt queries without a full scan.

SET @col := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'invoices'
      AND column_name = 'due_date'
);
SET @sql := IF(@col = 0,
    "ALTER TABLE invoices ADD COLUMN due_date DATE NULL AFTER invoice_date",
    "SELECT 'due_date already present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'invoices'
      AND index_name = 'idx_invoices_company_due'
);
SET @sql := IF(@idx = 0,
    "ALTER TABLE invoices ADD INDEX idx_invoices_company_due (company_id, due_date)",
    "SELECT 'idx_invoices_company_due already present' AS note");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
