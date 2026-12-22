-- PHASE 18.1: per-recipient read state for the tenant (CRM / Mini App) side of support.
-- Additive only; admin_read_id and existing tables are untouched.
CREATE TABLE IF NOT EXISTS support_ticket_reads (
    ticket_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    last_read_id INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (ticket_id, user_id),
    CONSTRAINT fk_support_read_ticket FOREIGN KEY (ticket_id) REFERENCES support_tickets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE support_ticket_reads ADD INDEX IF NOT EXISTS idx_support_read_user (user_id);
