# GitHub Actions deploy

Repository: `https://github.com/sharifovk659-spec/Nacladna`

## Branches

- **GitHub default:** `main`
- **Workflow triggers:** push to `main` or `master`, or manual `workflow_dispatch`

## Required repository secrets

| Secret | Example / notes |
|--------|------------------|
| `SSH_HOST` | `45.84.204.68` |
| `SSH_PORT` | `65002` |
| `SSH_USER` | `u417315406` |
| `SSH_PRIVATE_KEY` | Full private key (PEM), deploy key on server |
| `APP_DIR` | `/home/u417315406/apps/nakladna` |
| `PUBLIC_DIR` | `/home/u417315406/domains/inovaauto.com/public_html/nakladna` |
| `APP_URL` | `https://nakladna.inovaauto.com` |
| `DB_HOST` | `localhost` (on server) |
| `DB_PORT` | `3306` |
| `DB_NAME` | Production database name |
| `DB_USER` | Production DB user |
| `DB_PASS` | Production DB password |

Optional: `BACKUP_ROOT` (defaults to `/home/<SSH_USER>/backups/nakladna`)

## Set secrets (maintainer machine)

1. `gh auth login` (or set `GH_TOKEN` with `repo` scope)
2. Set DB password: `$env:NAK_DB_PASS = '<production-db-password>'`
3. Run:

```powershell
powershell -File bin/set-github-secrets.ps1
```

Uses `%USERPROFILE%\.ssh\nakladna_deploy`, or falls back to `id_ed25519`.

4. Re-run deploy: **Actions → Deploy Nakladna Cloud → Run workflow**

Or push to `main` / `master` after secrets exist.

## CI pipeline

1. PHP syntax lint (all app PHP files)
2. PHPUnit **CI** suite (`TelegramAuthTest`, `MockLoginGuardTest`) — **must pass** (no `|| true`)
3. Deploy job: backup → extract → composer → migrate → health → `smoke_mvp` + `smoke_invoice`

Production `.env`, uploads, PDFs, and logs are preserved on each deploy.

## Release notes for Phase 13–15 (not yet deployed)
1. Follow `RELEASE-CHECKLIST.md`. The workflow is manual (Run workflow) and applies migrations 048–053.
2. `.env`: `APP_KEY` (recommended), `TELEGRAM_BOT_USERNAME`, optional `MARKETING_HOST`, `MARKETING_GA_ID`, `BACKUP_DIR`, `TRUSTED_PROXIES`, `RATE_LIMIT_LEAD`, `ADMIN_MFA_REQUIRED`. `SESSION_SAME_SITE` now affects only the admin cookie.
3. First admin login asks to enrol an authenticator app.
4. Cron: `deploy/crontab.example` (backup, retention, expiry reminders).
5. Maintenance mode no longer blocks `/admin`.
6. After deploy: check headers externally, open the Mini App in Telegram Web, Android and iOS.
