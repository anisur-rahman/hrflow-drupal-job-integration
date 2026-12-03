#!/usr/bin/env bash
# Local backup: database dump, config export and private/public files.
# Production backups use RDS snapshots, EFS backups and S3 versioning
# (see docs/backup-rollback.md).
set -euo pipefail
cd "$(dirname "$0")/.."
STAMP=$(date +%Y%m%d-%H%M%S)
DEST=backups/$STAMP
mkdir -p "$DEST"
ddev export-db --file="$DEST/database.sql.gz"
ddev drush config:export --destination=/var/www/html/"$DEST"/config -y >/dev/null
tar -czf "$DEST/files.tar.gz" web/sites/default/files private --exclude='private/perf' --exclude='*/php/twig' 2>/dev/null || true
echo "Backup written to $DEST"
