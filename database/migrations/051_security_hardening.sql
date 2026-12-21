-- PHASE 15 — platform-admin MFA (TOTP). The secret is stored encrypted (libsodium); last_step blocks code replay.
CREATE TABLE IF NOT EXISTS platform_admin_mfa (
    username VARCHAR(60) NOT NULL PRIMARY KEY,
    secret_enc VARCHAR(255) NOT NULL,
    last_step BIGINT UNSIGNED NOT NULL DEFAULT 0,
    enabled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
