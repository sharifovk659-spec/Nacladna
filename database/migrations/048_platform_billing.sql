-- PHASE 13 — Super Admin & Billing. Additive only. Prices below are the EXISTING in-code tariffs (no new commercial prices).
CREATE TABLE IF NOT EXISTS platform_plans (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    months TINYINT UNSIGNED NOT NULL,
    price_som DECIMAL(10,2) NOT NULL,
    max_users INT UNSIGNED NULL,
    max_products INT UNSIGNED NULL,
    max_warehouses INT UNSIGNED NULL,
    badge VARCHAR(40) NULL,
    features VARCHAR(1000) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    active_months TINYINT UNSIGNED AS (IF(is_active = 1, months, NULL)) PERSISTENT,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_plan_active_months (active_months)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO platform_plans (name, months, price_som, badge, features)
SELECT * FROM (
    SELECT '1 месяц' AS n, 1 AS m, 100.00 AS p, CAST(NULL AS CHAR(40)) AS b, 'Накладные без лимита\nКлиенты и товары\nДолги\nPDF / Print / Share\nQR-код\n1 компания' AS f
    UNION ALL SELECT '3 месяца', 3, 270.00, NULL, 'Накладные без лимита\nКлиенты и товары\nДолги\nPDF / Print / Share\nQR-код\n1 компания'
    UNION ALL SELECT '6 месяцев', 6, 500.00, NULL, 'Накладные без лимита\nКлиенты и товары\nДолги\nPDF / Print / Share\nQR-код\n1 компания'
    UNION ALL SELECT '12 месяцев', 12, 900.00, 'Выгодно', 'Накладные без лимита\nКлиенты и товары\nДолги\nPDF / Print / Share\nQR-код\n1 компания'
) seed
WHERE NOT EXISTS (SELECT 1 FROM platform_plans);

CREATE TABLE IF NOT EXISTS platform_settings (
    skey VARCHAR(60) NOT NULL PRIMARY KEY,
    svalue VARCHAR(1000) NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO platform_settings (skey, svalue) VALUES ('trial_days', '3'), ('grace_days', '0'), ('notify_days', '3'), ('payment_instructions', '');

CREATE TABLE IF NOT EXISTS subscription_payments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    plan_id INT UNSIGNED NOT NULL,
    plan_name VARCHAR(80) NOT NULL,
    months TINYINT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    method VARCHAR(30) NULL,
    reference VARCHAR(100) NULL,
    note VARCHAR(500) NULL,
    status ENUM('pending','confirmed','rejected') NOT NULL DEFAULT 'pending',
    requested_by_user INT UNSIGNED NULL,
    decided_by VARCHAR(60) NULL,
    decided_at DATETIME NULL,
    reject_reason VARCHAR(300) NULL,
    period_start DATETIME NULL,
    period_end DATETIME NULL,
    idempotency_key VARCHAR(80) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_subpay_idem (company_id, idempotency_key),
    KEY idx_subpay_status (status, created_at),
    CONSTRAINT fk_subpay_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE,
    CONSTRAINT chk_subpay_amount CHECK (amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS platform_admins (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(60) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('superadmin','billing','support') NOT NULL DEFAULT 'support',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_audit_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    admin_username VARCHAR(60) NOT NULL,
    admin_role VARCHAR(20) NOT NULL,
    action VARCHAR(60) NOT NULL,
    company_id INT UNSIGNED NULL,
    details VARCHAR(1000) NULL,
    ip VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_created (created_at),
    KEY idx_audit_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
