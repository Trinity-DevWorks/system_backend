#!/usr/bin/env bash
# Deploy new code: pull both repos, rebuild images, restart. Migrations run automatically
# when the "app" container starts (RUN_MIGRATIONS=true), before queue/scheduler/reverb start.
#
#   /opt/erp/backend/deploy/scripts/update.sh            # branches as checked out
#
# Takes a backup first, so a bad migration can be rolled back.
set -euo pipefail

ROOT=/opt/erp
cd "$ROOT/backend/deploy"

echo "== Backup before update"
./scripts/backup.sh

echo "== Pull code"
git -C "$ROOT/backend" pull --ff-only
git -C "$ROOT/frontend" pull --ff-only

echo "== Build and restart"
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d --remove-orphans

echo "== Clean old images"
docker image prune -f >/dev/null

docker compose -f docker-compose.prod.yml ps
