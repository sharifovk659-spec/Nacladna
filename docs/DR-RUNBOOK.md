# Disaster recovery runbook

**Targets (ASSUMED, owner to confirm):** RPO 24 h (daily backup), RTO 60 min.
**Last drill:** scratch data (2026-12-20), 64 tables, checksum and row/money totals matched, 2.6 s. This says nothing about production size or hosting speed.

## Daily (cron on the server)

```
0 2 * * *  cd $APP_DIR && php bin/backup.php     >> storage/logs/backup.log 2>&1
30 2 * * * cd $APP_DIR && php bin/retention.php  >> storage/logs/retention.log 2>&1
0 9 * * *  cd $APP_DIR && php bin/notify_expiry.php >> storage/logs/notify.log 2>&1
```

`backup.php` writes `db-<stamp>.sql.gz`, a manifest with SHA-256, row counts and money totals, and `files-<stamp>.tar` (logos). Settings: `BACKUP_DIR` (put it outside the web root), `BACKUP_KEEP` (14), `MYSQLDUMP_BIN`, `MYSQL_BIN`.

**Copy every set off the server** (not configured yet). Keep `.env` — especially `APP_KEY` — and, if used, `storage/.mfa_key` in a separate secret store; they are not in the backup.

## Weekly drill

The shared-hosting DB user normally cannot `CREATE DATABASE`, so run the drill on a separate machine with a copy of the backup folder:

```
DRILL_DB_USERNAME=... DRILL_DB_PASSWORD=... BACKUP_DIR=/path/to/copy php bin/restore_drill.php
```

Exit code 0 and `"ok": true` = pass. Result is shown in `/admin/backups`. The drill database (name must contain `drill`) is dropped afterwards.

## Real recovery

1. Turn on maintenance: create `storage/maintenance.flag`. Note the time.
2. Keep the broken state: dump the current database aside before overwriting anything.
3. Pick the newest good set; check `sha256sum` against its manifest.
4. Restore into a **new** database: `gunzip -c db-<stamp>.sql.gz | mysql <new_db>`.
5. Compare row counts and money totals with the manifest.
6. Point `.env` `DB_DATABASE` at the new database; extract `files-<stamp>.tar` into the app root; restore `.env` / `APP_KEY` if the host was lost.
7. `php bin/migrate.php`, check `/health`, log in as owner and admin, check one invoice and one debt.
8. Remove the flag. Tell companies which time window (since the backup) must be re-entered.

Host lost completely: new hosting → release archive → `composer install --no-dev` → steps 3–8 → reset the Telegram webhook (needs owner approval).
