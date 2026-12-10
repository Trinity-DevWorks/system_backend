#!/usr/bin/env bash
# Backs up the database (central + every tenant schema, one pg_dump) and the uploaded
# files (app_storage volume) to /opt/erp/backups. Keeps 14 days. Runs nightly from cron.
#
#   backup.sh              full backup (database + files), kept 14 days
#   backup.sh pre-deploy   database only, to backups/pre-deploy, keeps the newest 5
#                          (update.sh runs this; a deploy never touches uploaded files)
#
# Off-server copy: when /opt/erp/backup-s3.env exists (Lightsail bucket key, see
# deploy/README.md), each full backup is also uploaded to s3://<BACKUP_BUCKET>/nightly/
# and copies there older than 30 days are deleted. The local copy is made first, so an
# upload problem never loses a backup; the script then exits with an error (see backup.log).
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

S3_ENV=/opt/erp/backup-s3.env
if [ -f "$S3_ENV" ]; then
  BUCKET=$(grep -E '^BACKUP_BUCKET=' "$S3_ENV" | cut -d= -f2-)
  aws() { docker run --rm --env-file "$S3_ENV" -v "$DEST":/b:ro amazon/aws-cli:2.43.5 "$@" </dev/null; }

  aws s3 cp "/b/db-$STAMP.dump" "s3://$BUCKET/nightly/" --only-show-errors
  aws s3 cp "/b/files-$STAMP.tar.gz" "s3://$BUCKET/nightly/" --only-show-errors

  # Names carry the date (db-YYYYMMDD-...), so old copies are found by name.
  CUTOFF=$(date -u -d '30 days ago' +%Y%m%d)
  aws s3 ls "s3://$BUCKET/nightly/" | awk '{print $4}' | while read -r name; do
    day=$(echo "$name" | sed -nE 's/^(db|files)-([0-9]{8})-.*/\2/p')
    if [ -n "$day" ] && [ "$day" -lt "$CUTOFF" ]; then
      aws s3 rm "s3://$BUCKET/nightly/$name" --only-show-errors
    fi
  done

  echo "$(date -u) off-server copy ok: s3://$BUCKET/nightly/ (db-$STAMP.dump, files-$STAMP.tar.gz)"
fi
