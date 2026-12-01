#!/usr/bin/env bash
# Restore from a backup.sh directory.   scripts/restore.sh <backup_dir> [--db-only|--files-only] [--yes]
set -euo pipefail
APP="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SRC="${1:-}"; shift || true; MODE=all; YES=0
for a in "$@"; do case "$a" in --db-only) MODE=db;; --files-only) MODE=files;; --yes) YES=1;; esac; done
[ -d "$SRC" ] || { echo "Usage: $0 <backup_dir> [--db-only|--files-only] [--yes]"; exit 1; }
echo "[restore] verifying checksums ..."; ( cd "$SRC" && sha256sum -c SHA256SUMS )
if [ "$YES" -ne 1 ]; then echo "This OVERWRITES the database and/or files in $APP."; read -r -p "Type 'restore' to continue: " a; [ "$a" = restore ] || { echo aborted; exit 1; }; fi
mapfile -t C < <(php -r 'require $argv[1]; foreach([DB_HOST,DB_PORT,DB_NAME,DB_USER,DB_PASS] as $v) echo $v,"\n";' "$APP/config/database.php")
if [ "$MODE" != files ]; then
  echo "[restore] importing into ${C[2]} ..."
  gunzip -c "$SRC/db.sql.gz" | MYSQL_PWD="${C[4]}" mysql -h "${C[0]}" -P "${C[1]}" -u "${C[3]}" --default-character-set=utf8mb4 "${C[2]}"
fi
if [ "$MODE" != db ]; then echo "[restore] files ..."; tar -xzf "$SRC/files.tar.gz" -C "$APP"
  echo "[restore] config.tar.gz NOT auto-applied (secrets). Manually: tar -xzf $SRC/config.tar.gz -C $APP"; fi
echo "[restore] done."
