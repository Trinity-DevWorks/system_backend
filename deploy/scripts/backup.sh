#!/usr/bin/env bash
# Backs up the database (central + every tenant schema, one pg_dump) and the uploaded
# files (app_storage volume) to /opt/erp/backups. Keeps 14 days. Runs nightly from cron.
#
# Lightsail automatic snapshots (turn on in the Lightsail console) copy the whole disk
# off the server daily; these files give a consistent database dump inside each snapshot.
#
# Restore (on a stopped stack, see deploy/README.md):
#   docker compose -f docker-compose.prod.yml exec -T postgres pg_restore -U erp -d erp_central --clean --if-exists < db-XXXX.dump
#   docker run --rm -v erp_app_storage:/data -v /opt/erp/backups:/b alpine sh -c 'cd /data && tar xzf /b/files-XXXX.tar.gz'
set -euo pipefail

cd "$(dirname "$0")/.."
DEST=/opt/erp/backups
STAMP=$(date -u +%Y%m%d-%H%M%S)
mkdir -p "$DEST"

docker compose -f docker-compose.prod.yml exec -T postgres \
  pg_dump -U erp -d erp_central -Fc > "$DEST/db-$STAMP.dump.tmp"
mv "$DEST/db-$STAMP.dump.tmp" "$DEST/db-$STAMP.dump"

docker run --rm -v erp_app_storage:/data:ro -v "$DEST":/b alpine \
  tar czf "/b/files-$STAMP.tar.gz" -C /data .

find "$DEST" -name 'db-*.dump' -mtime +14 -delete
find "$DEST" -name 'files-*.tar.gz' -mtime +14 -delete

echo "$(date -u) backup ok: db-$STAMP.dump files-$STAMP.tar.gz"
