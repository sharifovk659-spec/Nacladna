#!/bin/bash
set -euo pipefail

APP_DIR="/home/u417315406/apps/nakladna"
PUBLIC_DIR="/home/u417315406/domains/inovaauto.com/public_html/nakladna"
APP_URL="https://nakladna.inovaauto.com"
BACKUP_DIR="$1"
RELEASE_ARCHIVE="/tmp/nakladna-release.tar.gz"

echo "=== Using backup dir: $BACKUP_DIR ==="
if [ ! -d "$BACKUP_DIR/files" ]; then
  echo "FATAL: backup dir missing, refusing to deploy without a backup"
  exit 2
fi

echo "=== Preserving runtime files ==="
STAMP="$(date +%Y%m%d_%H%M%S)"
TMP_PRESERVE="/tmp/nakladna-preserve-${STAMP}"
mkdir -p "$TMP_PRESERVE"
[ -f "$APP_DIR/.env" ] && cp "$APP_DIR/.env" "$TMP_PRESERVE/.env" || true
[ -d "$APP_DIR/storage/logs" ] && cp -a "$APP_DIR/storage/logs" "$TMP_PRESERVE/logs" || true
[ -d "$APP_DIR/storage/pdfs" ] && cp -a "$APP_DIR/storage/pdfs" "$TMP_PRESERVE/pdfs" || true
[ -d "$APP_DIR/storage/uploads" ] && cp -a "$APP_DIR/storage/uploads" "$TMP_PRESERVE/storage_uploads" || true
[ -d "$APP_DIR/public/uploads" ] && cp -a "$APP_DIR/public/uploads" "$TMP_PRESERVE/uploads" || true

echo "=== Extracting release ==="
mkdir -p "$APP_DIR"
tar -xzf "$RELEASE_ARCHIVE" -C "$APP_DIR"

echo "=== Restoring runtime files ==="
[ -f "$TMP_PRESERVE/.env" ] && cp "$TMP_PRESERVE/.env" "$APP_DIR/.env"
mkdir -p "$APP_DIR/storage/logs" "$APP_DIR/storage/pdfs" "$APP_DIR/storage/cache" "$APP_DIR/storage/uploads" "$APP_DIR/public/uploads"
[ -d "$TMP_PRESERVE/logs" ] && cp -a "$TMP_PRESERVE/logs/." "$APP_DIR/storage/logs/" || true
[ -d "$TMP_PRESERVE/pdfs" ] && cp -a "$TMP_PRESERVE/pdfs/." "$APP_DIR/storage/pdfs/" || true
[ -d "$TMP_PRESERVE/storage_uploads" ] && cp -a "$TMP_PRESERVE/storage_uploads/." "$APP_DIR/storage/uploads/" || true
[ -d "$TMP_PRESERVE/uploads" ] && cp -a "$TMP_PRESERVE/uploads/." "$APP_DIR/public/uploads/" || true
rm -rf "$TMP_PRESERVE"

echo "=== Linking public document root ==="
if [ -d "$PUBLIC_DIR" ]; then
  rm -rf "${PUBLIC_DIR:?}"/*
  cp -a "$APP_DIR/public/." "$PUBLIC_DIR/"
  printf '%s' "$APP_DIR" > "$PUBLIC_DIR/.app_root"
  chmod 640 "$PUBLIC_DIR/.app_root" 2>/dev/null || true
  mkdir -p "$PUBLIC_DIR/uploads"
  if [ -d "$APP_DIR/public/uploads" ]; then
    cp -a "$APP_DIR/public/uploads/." "$PUBLIC_DIR/uploads/" || true
  fi
fi

echo "=== Composer install ==="
cd "$APP_DIR"
if [ -x ./composer ]; then
  php ./composer install --no-dev --optimize-autoloader --no-interaction
elif command -v composer >/dev/null 2>&1; then
  composer install --no-dev --optimize-autoloader --no-interaction
else
  echo "FATAL: no composer available"
  exit 3
fi

echo "=== Running pending migrations (REAL production DB) ==="
php bin/migrate.php

echo "=== Permissions ==="
chmod 640 "$APP_DIR/.env" 2>/dev/null || true
chmod -R 775 "$APP_DIR/storage" "$APP_DIR/public/uploads" 2>/dev/null || true

echo "=== Clear cache ==="
find "$APP_DIR/storage/cache" -type f -delete 2>/dev/null || true

echo "=== Health check ==="
sleep 2
HTTP_STATUS=$(curl -s -o /dev/null -w "%{http_code}" "${APP_URL}/health" || echo "000")
echo "Health status: $HTTP_STATUS"
if [ "$HTTP_STATUS" != "200" ]; then
  echo "HEALTH CHECK FAILED: $HTTP_STATUS - rolling back application files"
  cp -a "$BACKUP_DIR/files/." "$APP_DIR/"
  if [ -d "$PUBLIC_DIR" ]; then
    rm -rf "${PUBLIC_DIR:?}"/*
    cp -a "$APP_DIR/public/." "$PUBLIC_DIR/"
  fi
  echo "ROLLBACK COMPLETE"
  exit 1
fi

echo "=== Smoke tests ==="
SMOKE_FAIL=0
for s in smoke_mvp smoke_invoice smoke_subscription smoke_settings smoke_logo smoke_roles smoke_qr; do
  if [ -f "bin/${s}.php" ]; then
    echo "--- $s ---"
    php "bin/${s}.php" || SMOKE_FAIL=1
  fi
done

if [ "$SMOKE_FAIL" -ne 0 ]; then
  echo "SMOKE TEST FAILURE - rolling back application files"
  cp -a "$BACKUP_DIR/files/." "$APP_DIR/"
  if [ -d "$PUBLIC_DIR" ]; then
    rm -rf "${PUBLIC_DIR:?}"/*
    cp -a "$APP_DIR/public/." "$PUBLIC_DIR/"
  fi
  echo "ROLLBACK COMPLETE"
  exit 4
fi

echo "=== Deploy successful ==="
echo "Health: $HTTP_STATUS"
