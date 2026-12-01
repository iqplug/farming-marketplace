# Backup & restore

**Backup:** `scripts/backup.sh [backup_root]` (default `../iqp-backups`). Produces a timestamped folder with `db.sql.gz`, `uploads.tar.gz`, `config.tar.gz` (includes `.env`, so protect it) and `SHA256SUMS`. Keeps `KEEP_DAYS` (default 14). Cron: `15 2 * * * /home/USER/public_html/scripts/backup.sh`. Copy backups off the server.

**Restore:** `scripts/restore.sh <backup_dir> [--db-only|--files-only] [--yes]`. Verifies checksums, asks you to type `restore`, then overwrites the DB and/or files. The backup → restore round trip was tested locally.

**Disaster recovery on a new host:** install package, create empty DB and `.env`, run `restore.sh`, run `php scripts/install_db.php` to apply any newer migrations, check `cron.php` reconciliation output.
