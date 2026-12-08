#!/usr/bin/env bash
# Prove the newest backup can be restored, without touching the live site (v12).
# Loads db.sql.gz into a throw-away database, counts key tables, unpacks files.tar.gz into a temp folder, then cleans up.
#   scripts/restore_test.sh [backup_dir]      (default: newest folder in <app>/../iqp-backups)
# The database user needs permission to CREATE and DROP a database named <DB_NAME>_restoretest.
# On cPanel that means: MySQL Databases → create "<prefix>_restoretest" and add your user to it first.
set -euo pipefail
APP="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SRC="${1:-$(ls -1d "$APP/../iqp-backups"/*/ 2>/dev/null | sort | tail -1)}"
SRC="${SRC%/}"
[ -n "$SRC" ] && [ -d "$SRC" ] || { echo "[restore-test] no backup folder found"; exit 1; }
echo "[restore-test] backup: $SRC"
( cd "$SRC" && sha256sum -c --quiet SHA256SUMS ) && echo "[restore-test] checksums OK"
mapfile -t C < <(php -r 'require $argv[1]; foreach([DB_HOST,DB_PORT,DB_NAME,DB_USER,DB_PASS] as $v) echo $v,"\n";' "$APP/config/database.php")
T="${C[2]}_restoretest"; export MYSQL_PWD="${C[4]}"
M=(mysql -h "${C[0]}" -P "${C[1]}" -u "${C[3]}" --default-character-set=utf8mb4)
TMP="$(mktemp -d)"
# Made here → dropped at the end. Made by you in cPanel → kept, only emptied (cPanel users often cannot create one).
MADE=0; "${M[@]}" -e "USE \`$T\`" >/dev/null 2>&1 || { "${M[@]}" -e "CREATE DATABASE \`$T\` CHARACTER SET utf8mb4" >/dev/null 2>&1 && MADE=1 || {
    echo "[restore-test] Cannot create database $T. In cPanel → MySQL Databases: create a database named $T,"
    echo "               add user ${C[3]} to it with ALL PRIVILEGES, then run this script again."; exit 2; }; }
cleanup() {
  if [ "$MADE" = 1 ]; then "${M[@]}" -e "DROP DATABASE IF EXISTS \`$T\`" >/dev/null 2>&1 || true
  else for x in $("${M[@]}" -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$T'" 2>/dev/null); do
         "${M[@]}" -e "SET FOREIGN_KEY_CHECKS=0; DROP TABLE IF EXISTS \`$T\`.\`$x\`" >/dev/null 2>&1 || true; done; fi
  rm -rf "$TMP"; }
trap cleanup EXIT
gunzip -c "$SRC/db.sql.gz" | "${M[@]}" "$T"
for t in users products orders payment_intents; do
  n=$("${M[@]}" -N -e "SELECT COUNT(*) FROM \`$T\`.\`$t\`" 2>/dev/null || echo MISSING)
  echo "[restore-test] $t: $n"; [ "$n" != MISSING ] || { echo "[restore-test] FAIL: table $t missing"; exit 1; }
done
tar -xzf "$SRC/files.tar.gz" -C "$TMP"
echo "[restore-test] files: $(find "$TMP" -type f | wc -l) restored to a temp folder"
echo "[restore-test] PASS: this backup restores. (Test database emptied, temp folder removed.)"
