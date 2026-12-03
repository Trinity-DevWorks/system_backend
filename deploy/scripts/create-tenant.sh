#!/usr/bin/env bash
# Creates a company (tenant) and its owner account (role Owner, full access), with every module
# turned on or only the default ones. Asks for everything; the password never appears on the
# command line, in shell history or in logs. The company starts empty (no demo data).
#
#   ./scripts/create-tenant.sh
#
# The address becomes https://<subdomain>.<DOMAIN> (DOMAIN from deploy/.env).
set -euo pipefail

cd "$(dirname "$0")/.."
DOMAIN=$(grep -E '^DOMAIN=' .env | cut -d= -f2-)

read -rp "Company name: " TENANT_NAME
read -rp "Subdomain (letters, digits, hyphens; e.g. demo -> demo.${DOMAIN}): " TENANT_SUBDOMAIN
read -rp "Owner email: " TENANT_EMAIL
read -rsp "Owner password: " TENANT_OWNER_PASSWORD; echo
read -rsp "Repeat password: " TENANT_OWNER_PASSWORD2; echo

if [ "$TENANT_OWNER_PASSWORD" != "$TENANT_OWNER_PASSWORD2" ]; then
  echo "Passwords do not match." >&2
  exit 1
fi

read -rp "Turn on ALL modules? [Y/n]: " ALL_MODULES
EXTRA=()
case "${ALL_MODULES:-Y}" in
  [Nn]*) ;;
  *) EXTRA=(--all-modules) ;;
esac

export TENANT_OWNER_PASSWORD
docker compose -f docker-compose.prod.yml exec -T -e TENANT_OWNER_PASSWORD app \
  php artisan tenants:create "$TENANT_NAME" "$TENANT_SUBDOMAIN" "$TENANT_EMAIL" "${EXTRA[@]}"
