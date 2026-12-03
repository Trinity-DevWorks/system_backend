#!/usr/bin/env bash
# Deploy the latest images built by GitHub Actions:
#   1. backup   2. refresh the deploy folder (compose, Caddyfile, scripts) from git
#   3. download new images   4. restart what changed
# Migrations run automatically when the "app" container starts (RUN_MIGRATIONS=true),
# before queue/scheduler/reverb start.
#
#   /opt/erp/backend/deploy/scripts/update.sh
#
# Roll back: set IMAGE_TAG=sha-<commit> in deploy/.env and run this again
# (database changes are not rolled back: restore the pre-update backup if needed).
set -euo pipefail

ROOT=/opt/erp

# One update at a time: the backend and frontend pipelines can both finish within seconds.
# The second run waits here, then pulls again (cheap: images already downloaded).
exec 9>"$ROOT/.update.lock"
flock 9
cd "$ROOT/backend/deploy"
COMPOSE="docker compose -f docker-compose.prod.yml"

echo "== Backup before update"
if $COMPOSE ps --status running postgres | grep -q postgres; then
  ./scripts/backup.sh
else
  echo "(database not running yet — skipping backup)"
fi

echo "== Refresh deploy files"
git -C "$ROOT/backend" pull --ff-only

echo "== Download images"
$COMPOSE pull

echo "== Restart"
$COMPOSE up -d --remove-orphans

echo "== Clean old images"
docker image prune -f >/dev/null

$COMPOSE ps
