#!/bin/bash
set -euo pipefail

APP_DIR="/home/u417315406/apps/nakladna"
BACKUP_ROOT="/home/u417315406/backups/nakladna"
STAMP="$(date +%Y%m%d_%H%M%S)"
BACKUP_DIR="${BACKUP_ROOT}/${STAMP}"

cd "$APP_DIR"
# .env contains values with literal '$' (e.g. bcrypt hashes) that bash's
# `source`/`set -a` would misinterpret as parameter expansion. Extract only
# the DB_* keys via PHP (safe string parsing, no shell evaluation) instead.
eval "$(php -r '
$lines = file(".env", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$want = ["DB_HOST","DB_PORT","DB_DATABASE","DB_USERNAME","DB_PASSWORD"];
foreach ($lines as $line) {
    if (strpos($line, "=") === false) continue;
    [$k, $v] = explode("=", $line, 2);
    $k = trim($k);
    if (!in_array($k, $want, true)) continue;
    echo $k . "=" . escapeshellarg($v) . "\n";
}
')"

echo "=== Creating backup dir: $BACKUP_DIR ==="
mkdir -p "$BACKUP_DIR/files" "$BACKUP_DIR/db"

echo "=== Backing up files ==="
rsync -a \
  --exclude='.env' \
  --exclude='storage/logs/' \
  --exclude='storage/pdfs/' \
  --exclude='storage/cache/' \
  --exclude='storage/uploads/' \
  --exclude='public/uploads/' \
  "$APP_DIR/" "$BACKUP_DIR/files/"

echo "=== Dumping production DB ==="
mysqldump -h 127.0.0.1 -P "$DB_PORT" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE" > "$BACKUP_DIR/db/database.sql"
DUMP_BYTES=$(stat -c%s "$BACKUP_DIR/db/database.sql")
echo "Dump size: $DUMP_BYTES bytes"
if [ "$DUMP_BYTES" -lt 1000 ]; then
  echo "FATAL: dump suspiciously small, aborting"
  exit 2
fi

TESTDB="${DB_DATABASE}_migtest_${STAMP}"
cleanup_testdb() {
  mysql -h 127.0.0.1 -P "$DB_PORT" -u "$DB_USERNAME" -p"$DB_PASSWORD" -e "DROP DATABASE IF EXISTS \`$TESTDB\`;" 2>/dev/null || true
}
trap cleanup_testdb EXIT

echo "=== Creating isolated migration-test DB: $TESTDB ==="
mysql -h 127.0.0.1 -P "$DB_PORT" -u "$DB_USERNAME" -p"$DB_PASSWORD" -e "CREATE DATABASE \`$TESTDB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

echo "=== Restoring dump into isolated test DB ==="
mysql -h 127.0.0.1 -P "$DB_PORT" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$TESTDB" < "$BACKUP_DIR/db/database.sql"

echo "=== Running migrate.php against isolated test DB ONLY ==="
DB_DATABASE="$TESTDB" DB_HOST="127.0.0.1" DB_PORT="$DB_PORT" DB_USERNAME="$DB_USERNAME" DB_PASSWORD="$DB_PASSWORD" php "$APP_DIR/bin/migrate.php"
MIGRATE_STATUS=$?

echo "=== Verifying isolated test DB schema after migration ==="
mysql -h 127.0.0.1 -P "$DB_PORT" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$TESTDB" -e "SHOW TABLES LIKE 'agent_commission_payouts'; DESCRIBE company_users;" | grep -c commission_rate || true

echo "BACKUP_DIR=$BACKUP_DIR"
echo "MIGRATE_TEST_EXIT=$MIGRATE_STATUS"
echo "DONE"
