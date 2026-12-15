#!/bin/bash
# Backup do Natal Solidário: banco (gzip) + uploads (tar.gz), mantendo 14 dias. Roda pelo cron todo dia.
#   sudo bash deploy/backup.sh
set -eu

APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
ENV_FILE="${NS_ENV_FILE:-/etc/natal-solidario.env}"
set -a; . "$ENV_FILE"; set +a
DEST="${NS_BACKUP_DIR:-/var/backups/natal-solidario}"
data=$(date +%Y-%m-%d_%H%M%S)

mkdir -p "$DEST"
chmod 700 "$DEST"
mariadb-dump --single-transaction "$NS_DB_NAME" | gzip > "$DEST/db_$data.sql.gz.tmp"
mv "$DEST/db_$data.sql.gz.tmp" "$DEST/db_$data.sql.gz"
tar -czf "$DEST/uploads_$data.tar.gz" -C "$APP_DIR/public/uploads" .
find "$DEST" -type f \( -name 'db_*.sql.gz' -o -name 'uploads_*.tar.gz' \) -mtime +14 -delete
echo "$(date '+%F %T') backup ok: db_$data.sql.gz uploads_$data.tar.gz"
