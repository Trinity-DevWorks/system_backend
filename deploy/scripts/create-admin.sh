#!/usr/bin/env bash
# Creates (or promotes) a platform super admin in the central database.
# Asks for email and password interactively, so the password never appears in the
# command line, shell history or logs.
#
#   ./scripts/create-admin.sh
set -euo pipefail

cd "$(dirname "$0")/.."

read -rp "Admin name: " ADMIN_NAME
read -rp "Admin email: " ADMIN_EMAIL
read -rsp "Admin password (min 12 characters): " ADMIN_PASSWORD; echo
read -rsp "Repeat password: " ADMIN_PASSWORD2; echo

if [ "$ADMIN_PASSWORD" != "$ADMIN_PASSWORD2" ]; then
  echo "Passwords do not match." >&2
  exit 1
fi
if [ "${#ADMIN_PASSWORD}" -lt 12 ]; then
  echo "Password too short (min 12 characters)." >&2
  exit 1
fi

export ADMIN_NAME ADMIN_EMAIL ADMIN_PASSWORD
docker compose -f docker-compose.prod.yml exec -T -e ADMIN_NAME -e ADMIN_EMAIL -e ADMIN_PASSWORD app \
  php artisan tinker --execute='
$u = App\Models\User::query()->firstOrNew(["email" => getenv("ADMIN_EMAIL")]);
$u->name = getenv("ADMIN_NAME") ?: "Admin";
$u->password = getenv("ADMIN_PASSWORD");
$u->is_active = true;
$u->save();
$u->forceFill(["is_super_admin" => true])->save();
echo "Super admin ready: ".$u->email.PHP_EOL;'
