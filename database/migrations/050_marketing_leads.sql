-- PHASE 14 — public-site leads (pilot signup, contact, Enterprise request, access recovery). Contains PII: see docs/SECURITY.md (retention).
CREATE TABLE IF NOT EXISTS platform_leads (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    type ENUM('pilot','contact','enterprise','recovery') NOT NULL,
    name VARCHAR(120) NOT NULL,
    company VARCHAR(200) NOT NULL DEFAULT '',
    contact VARCHAR(150) NOT NULL,
    message VARCHAR(1000) NOT NULL DEFAULT '',
    lang CHAR(2) NOT NULL DEFAULT 'ru',
    status ENUM('new','contacted','closed') NOT NULL DEFAULT 'new',
    note VARCHAR(500) NOT NULL DEFAULT '',
    consent_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_lead_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
