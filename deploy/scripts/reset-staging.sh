#!/usr/bin/env bash
# Wipes ALL data on STAGING and rebuilds an empty system (replaces the old manual
# "DROP SCHEMA ...; migrate:fresh; db:seed" routine):
#   1. backup   2. drop every company schema + rebuild central tables + load modules
#   3. clear Redis (cache, sessions, queued jobs)
# Afterwards: ./scripts/create-admin.sh and ./scripts/create-tenant.sh
#
# Refuses to run unless deploy/.env has DEPLOY_ENV=staging.
set -euo pipefail

cd "$(dirname "$0")/.."
COMPOSE="docker compose -f docker-compose.prod.yml"

DEPLOY_ENV=$(grep -E '^DEPLOY_ENV=' .env | cut -d= -f2- || true)
if [ "$DEPLOY_ENV" != "staging" ]; then
  echo "Refused: deploy/.env has DEPLOY_ENV='${DEPLOY_ENV:-<missing>}'. This only runs on staging." >&2
  exit 1
fi

echo "This deletes ALL companies, users and data on this staging server."
read -rp "Type RESET to continue: " CONFIRM
if [ "$CONFIRM" != "RESET" ]; then
  echo "Cancelled."
  exit 1
fi

echo "== Backup first (in /opt/erp/backups)"
./scripts/backup.sh

echo "== Reset database"
$COMPOSE exec -T app php artisan staging:reset --force

echo "== Clear Redis"
$COMPOSE exec -T redis redis-cli FLUSHALL >/dev/null

echo "== Restart workers (forget old state)"
$COMPOSE restart queue scheduler reverb >/dev/null

echo "Done. Next: ./scripts/create-admin.sh, then ./scripts/create-tenant.sh"
