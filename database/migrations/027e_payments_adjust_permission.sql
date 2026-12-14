-- Phase: Staging-readiness audit (R-073 fix)
-- Closes R-073: `payments.adjust` was added to `PermissionRegistry::ALL` in
-- Phase 07.3 (payment reversal gate, DebtController::apiReverse) but no
-- migration ever seeded the `permissions` catalog row or the `role_permissions`
-- grants. Verified MISSING on a genuinely clean database (migration dry-run,
-- staging-readiness audit): without this file, a non-owner `admin` can never
-- reverse a mistaken payment — `Permission::effectiveForMembership()` reads
-- only `role_permissions` + `company_user_permissions`, and an owner bypasses
-- the check entirely, which is why this gap stayed invisible in every test
-- (mock-login always logs in as the company owner).
--
-- Idempotent: INSERT IGNORE, safe to apply to any DB already on 017+.

INSERT IGNORE INTO permissions (slug, label) VALUES
  ('payments.adjust', 'Сторнировать платежи');

INSERT IGNORE INTO role_permissions (role, permission_slug) VALUES
  ('owner', 'payments.adjust'),
  ('admin', 'payments.adjust');
