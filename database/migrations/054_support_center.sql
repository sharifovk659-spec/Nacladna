-- Support Center: Telegram support bot, site requests and CRM tickets in one place. Additive; no data is removed.
ALTER TABLE support_tickets
    MODIFY company_id INT UNSIGNED NULL,
    MODIFY user_id INT UNSIGNED NULL,
    MODIFY status ENUM('open','answered','closed','in_progress','resolved') NOT NULL DEFAULT 'open',
    ADD COLUMN IF NOT EXISTS source ENUM('crm','telegram','site') NOT NULL DEFAULT 'crm' AFTER user_id,
    ADD COLUMN IF NOT EXISTS topic VARCHAR(20) NOT NULL DEFAULT 'general' AFTER source,
    ADD COLUMN IF NOT EXISTS lang CHAR(2) NOT NULL DEFAULT 'ru' AFTER topic,
    ADD COLUMN IF NOT EXISTS tg_user_id BIGINT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS tg_chat_id BIGINT NULL,
    ADD COLUMN IF NOT EXISTS contact_name VARCHAR(120) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS contact_username VARCHAR(64) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS contact VARCHAR(150) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS lead_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS admin_read_id INT UNSIGNED NOT NULL DEFAULT 0;

ALTER TABLE support_tickets ADD UNIQUE INDEX IF NOT EXISTS uq_ticket_lead (lead_id);
ALTER TABLE support_tickets ADD INDEX IF NOT EXISTS idx_ticket_tg (tg_user_id, id);
ALTER TABLE support_tickets ADD CONSTRAINT fk_ticket_lead FOREIGN KEY IF NOT EXISTS (lead_id) REFERENCES platform_leads (id) ON DELETE CASCADE;

ALTER TABLE support_messages
    MODIFY body TEXT NOT NULL,
    ADD COLUMN IF NOT EXISTS kind ENUM('text','photo','voice','document','video') NOT NULL DEFAULT 'text',
    ADD COLUMN IF NOT EXISTS file_path VARCHAR(160) NULL,
    ADD COLUMN IF NOT EXISTS file_name VARCHAR(150) NULL,
    ADD COLUMN IF NOT EXISTS file_mime VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS file_size INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS delivery ENUM('none','pending','sending','sent','failed') NOT NULL DEFAULT 'none',
    ADD COLUMN IF NOT EXISTS attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS next_attempt_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS error VARCHAR(200) NULL,
    ADD COLUMN IF NOT EXISTS client_key CHAR(32) NULL;

ALTER TABLE support_messages ADD UNIQUE INDEX IF NOT EXISTS uq_msg_client_key (client_key);
ALTER TABLE support_messages ADD INDEX IF NOT EXISTS idx_msg_delivery (delivery, next_attempt_at);

-- State of each person talking to the support bot.
CREATE TABLE IF NOT EXISTS support_bot_users (
    tg_user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    chat_id BIGINT NOT NULL,
    lang CHAR(2) NULL,
    first_name VARCHAR(120) NOT NULL DEFAULT '',
    username VARCHAR(64) NOT NULL DEFAULT '',
    state VARCHAR(20) NOT NULL DEFAULT '',
    draft_topic VARCHAR(20) NOT NULL DEFAULT 'general',
    draft_subject VARCHAR(150) NOT NULL DEFAULT '',
    ticket_id INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Processed update_id values: Telegram repeats an update until it is acknowledged.
CREATE TABLE IF NOT EXISTS support_bot_updates (
    update_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Private Telegram of a Super Admin for new-request alerts (one-time link, confirmed in the console).
CREATE TABLE IF NOT EXISTS support_admin_links (
    admin_username VARCHAR(60) NOT NULL PRIMARY KEY,
    token_hash CHAR(64) NULL,
    token_expires_at DATETIME NULL,
    pending_chat_id BIGINT NULL,
    pending_name VARCHAR(150) NOT NULL DEFAULT '',
    chat_id BIGINT NULL,
    name VARCHAR(150) NOT NULL DEFAULT '',
    linked_at DATETIME NULL,
    UNIQUE KEY uq_link_token (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
