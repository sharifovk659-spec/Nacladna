# Release checklist (Phase 13–16)

Every deploy needs the owner's explicit permission. A push only runs tests; deploying is **Actions → Deploy Nakladna Cloud → Run workflow**.

## A. Before (developer machine, scratch data)
- [ ] `composer audit` — no advisories
- [ ] `php vendor/bin/phpunit`
- [ ] `php bin/test_concurrent_payments.php`, `php bin/test_concurrent_stock.php`, `php bin/test_migration_upgrade.php`
- [ ] Browser suites in `tools/browser/` one after another (one shared database: never in parallel)
- [ ] CI green on the commit being released

## B. Owner decisions
- [ ] Privacy and terms reviewed by a lawyer (they are drafts)
- [ ] Marketing hostname, support contact, payment instructions
- [ ] Where off-server backups go

## C. Server preparation
- [ ] `.env`: `APP_KEY`, `APP_DEBUG=false`, `MOCK_LOGIN_ENABLED` absent or `false`, `TELEGRAM_BOT_USERNAME`; optional `MARKETING_HOST`, `MARKETING_GA_ID`, `TRUSTED_PROXIES`, `BACKUP_DIR` (outside the web root)
- [ ] `mysqldump` available (the deploy stops without a backup)
- [ ] An authenticator app ready for every platform admin
- [ ] A quiet hour agreed with active companies

## D. Deploy (automatic in the workflow)
backup files + database → maintenance on → extract → composer → migrations 048–053 → `bin/post_deploy_check.php` → maintenance off.
Any failure restores the application files and removes maintenance.

## E. After
- [ ] `/health` = 200, `bin/post_deploy_check.php https://<host>` all PASS
- [ ] Owner login in Telegram Web, Android and iOS; one test sale cancelled afterwards
- [ ] Admin login with TOTP; `/admin/backups`, `/admin/logs`
- [ ] Cron from `deploy/crontab.example`; next day check `storage/logs/cron-*.log`
- [ ] First restore drill on a separate machine (`DR-RUNBOOK.md`)
- [ ] External header check and security scan

## Rollback
Application files: restored automatically on a failed deploy; later, copy `BACKUP_ROOT/<stamp>/files/` back over `APP_DIR` and re-sync `public/`.
Database: migrations 048–053 only add tables, columns and enum values, so the previous code runs on the new schema — **do not restore the dump after users have worked**, that would erase their operations. Restore it only if a migration itself corrupted data, with maintenance on (`DR-RUNBOOK.md`).
The automatic rollback itself has **not** been exercised against a real server (NOT VERIFIED).
