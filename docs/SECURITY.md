# Security & Compliance (PHASE 15)

Status 2026-12-19: implemented and verified **locally on the scratch database only**. Not deployed. Findings: [PENTEST-REPORT.md](PENTEST-REPORT.md). Recovery: [DR-RUNBOOK.md](DR-RUNBOOK.md).

## 1. Controls

| Area (OWASP 2021) | Control | Evidence |
|---|---|---|
| A01 Access control | Tenant scope on every read/write, permission middleware, three admin roles, central subscription write gate, support access only with a time-limited owner approval (no impersonation) | `phase15_security_verify.js` #8, `SecurityComplianceTest`, `rbac` checks in phase suites |
| A01 CSRF | Token on every state-changing route; the only exception is `/bot/webhook` (secret header) | `SecurityComplianceTest::testEveryStateChangingRouteVerifiesCsrf`, E2E #7 |
| A02 Crypto | `password_hash` for admins, TOTP secrets AES-256-GCM, invite tokens stored hashed, Secure/HttpOnly cookies, HSTS over HTTPS | E2E #2, #3, #5 |
| A03 Injection / XSS | PDO prepared statements; output escaped in PHP and JS | E2E #9 |
| A05 Misconfiguration | CSP, `nosniff`, Permissions-Policy, per-route framing (Telegram for CRM, self for admin), errors hidden unless `APP_DEBUG` | E2E #1–#4, #10 |
| A06 Components | `composer audit`: no advisories | run before every release |
| A07 Authentication | Telegram initData signature + max age + nonce; admin password + mandatory TOTP; rate limits; session id rotation at login; idle 30 min / absolute 8 h | `TelegramAuthTest`, `phase13_14_extras_verify.js` |
| A08 Integrity | Idempotency keys on money operations | phase suites |
| A09 Logging | Activity log, admin audit log, sanitized error viewer for admins | `/admin/logs` |
| Uploads | Logos only, MIME sniffed, 2 MB, random name | `CompanyLogoTest` |

## 2. Secrets

- Only in the server `.env` (never in git, never in reports). `.env*`, `storage/.mfa_key`, `backups/` are ignored.
- Set `APP_KEY` (32+ random characters) in production. Without it the MFA key is generated into `storage/.mfa_key`; losing either means admins must re-enrol (`php bin/admin_mfa_reset.php <username>`).
- `ADMIN_MFA_REQUIRED=false` is a break-glass switch only.
- Behind a CDN or proxy set `TRUSTED_PROXIES`, otherwise all visitors share one rate-limit bucket.

## 3. Personal data (Tajikistan law on personal data — ASSUMED scope, needs a lawyer)

| Data | Where | Retention | Erasure |
|---|---|---|---|
| Website leads (name, contact, message) | `platform_leads` | 12 months, `php bin/retention.php` daily | button in `/admin/leads` |
| Telegram profile (id, name, username, photo URL) | `users` | while the company account exists | manual, on request |
| Company clients / suppliers (name, phone, address) | tenant tables | controlled by the tenant; financial records kept while required | by the tenant |
| Support tickets | `support_*` | while the account exists | manual |

Consent is mandatory on public forms (`consent_at` stored). Analytics loads only after opt-in and only when `MARKETING_GA_ID` is set. Privacy and terms pages are **drafts pending legal review**.

## 4. Incident response

1. Contain: maintenance mode (`/admin/settings`) or `storage/maintenance.flag`.
2. Rotate: bot token, webhook secret, DB password, admin password and MFA, `APP_KEY`; delete session files.
3. Investigate: `/admin/logs`, admin audit log, `activity_logs`, hosting access logs.
4. Recover: [DR-RUNBOOK.md](DR-RUNBOOK.md). 5. Notify affected companies and record the incident in `RISK-REGISTER.md`.

## 5. Release checklist

See [RELEASE-CHECKLIST.md](RELEASE-CHECKLIST.md). Log lines pass through `Logger::redact` (bot tokens, passwords, secrets, hashes).

## 6. Accepted / open limitations

See the residual table in [PENTEST-REPORT.md](PENTEST-REPORT.md).
