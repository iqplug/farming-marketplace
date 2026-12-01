#!/usr/bin/env bash
# IQP Farms backup: database + uploads + catalog images + config. Safe to run from cron.
#   scripts/backup.sh [backup_root]        (default: <app>/../iqp-backups)    Env: KEEP_DAYS (default 14)
set -euo pipefail
APP="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ROOT="${1:-$APP/../iqp-backups}"; KEEP_DAYS="${KEEP_DAYS:-14}"
DEST="$ROOT/$(date +%Y%m%d-%H%M%S)"; umask 077; mkdir -p "$DEST"

# Credentials come from the app's own config (honours .env / real env vars / DB_PORT)
mapfile -t C < <(php -r 'require $argv[1]; foreach([DB_HOST,DB_PORT,DB_NAME,DB_USER,DB_PASS] as $v) echo $v,"\n";' "$APP/config/database.php")
DB_HOST="${C[0]}"; DB_PORT="${C[1]}"; DB_NAME="${C[2]}"; DB_USER="${C[3]}"; DB_PASS="${C[4]}"

echo "[backup] dumping $DB_NAME ..."
MYSQL_PWD="$DB_PASS" mysqldump -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" --single-transaction --routines --triggers \
  --default-character-set=utf8mb4 "$DB_NAME" | gzip -9 > "$DEST/db.sql.gz"
echo "[backup] files ..."
tar -czf "$DEST/files.tar.gz" -C "$APP" uploads assets/products
CFG=(); for f in config/database.php .env; do [ -f "$APP/$f" ] && CFG+=("$f"); done
tar -czf "$DEST/config.tar.gz" -C "$APP" "${CFG[@]}"        # contains secrets: encrypt before it leaves the server
( cd "$DEST" && sha256sum db.sql.gz files.tar.gz config.tar.gz > SHA256SUMS )
echo "[backup] OK -> $DEST"
find "$ROOT" -mindepth 1 -maxdepth 1 -type d -mtime +"$KEEP_DAYS" -exec rm -rf {} + 2>/dev/null || true
