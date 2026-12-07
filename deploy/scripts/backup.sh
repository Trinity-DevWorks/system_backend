#!/usr/bin/env bash
# Backs up the database (central + every tenant schema, one pg_dump) and the uploaded
# files (app_storage volume) to /opt/erp/backups. Keeps 14 days. Runs nightly from cron.
#
#   backup.sh              full backup (database + files), kept 14 days
#   backup.sh pre-deploy   database only, to backups/pre-deploy, keeps the newest 5
#                          (update.sh runs this; a deploy never touches uploaded files)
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
MODE=${1:-full}
[ "$MODE" = pre-deploy ] && DEST=$DEST/pre-deploy
mkdir -p "$DEST"

docker compose -f docker-compose.prod.yml exec -T postgres \
  pg_dump -U erp -d erp_central -Fc > "$DEST/db-$STAMP.dump.tmp"
mv "$DEST/db-$STAMP.dump.tmp" "$DEST/db-$STAMP.dump"

if [ "$MODE" = pre-deploy ]; then
  ls -1t "$DEST"/db-*.dump | tail -n +6 | xargs -r rm -f
  echo "$(date -u) pre-deploy backup ok: pre-deploy/db-$STAMP.dump"
  exit 0
fi

docker run --rm -v erp_app_storage:/data:ro -v "$DEST":/b alpine \
  tar czf "/b/files-$STAMP.tar.gz" -C /data .

find "$DEST" -name 'db-*.dump' -mtime +14 -delete
find "$DEST" -name 'files-*.tar.gz' -mtime +14 -delete

echo "$(date -u) backup ok: db-$STAMP.dump files-$STAMP.tar.gz"
