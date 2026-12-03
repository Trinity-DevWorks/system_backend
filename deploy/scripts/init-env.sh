#!/usr/bin/env bash
# Creates deploy/.env with the domain and freshly generated secrets. Run once per server.
#
#   ./scripts/init-env.sh <domain> <email-for-lets-encrypt>
#   ./scripts/init-env.sh 13-48-10-20.sslip.io you@example.com
#
# The domain is the main (central) address; tenants become <tenant>.<domain>.
# Keep a copy of the generated .env somewhere safe (password manager): APP_KEY and
# DB_PASSWORD are needed to restore backups.
set -euo pipefail

cd "$(dirname "$0")/.."

DOMAIN="${1:-}"
ACME_EMAIL="${2:-}"
if [ -z "$DOMAIN" ] || [ -z "$ACME_EMAIL" ]; then
  echo "Usage: $0 <domain> <email>" >&2
  exit 1
fi

if [ -f .env ]; then
  echo ".env already exists; not overwriting (secrets would change). Edit it by hand instead." >&2
  exit 1
fi

rand() { openssl rand -hex "$1"; }

umask 077
cat > .env <<EOF
# Generated $(date -u +%Y-%m-%dT%H:%M:%SZ) by scripts/init-env.sh — keep secret, never commit.
DOMAIN=${DOMAIN}
ACME_EMAIL=${ACME_EMAIL}
APP_KEY=base64:$(openssl rand -base64 32)
DB_PASSWORD=$(rand 24)
REVERB_APP_ID=erp
REVERB_APP_KEY=$(rand 16)
REVERB_APP_SECRET=$(rand 32)

# Email (Amazon SES SMTP) — fill in later, then: docker compose -f docker-compose.prod.yml up -d
MAIL_MAILER=log
MAIL_HOST=
MAIL_PORT=
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=
EOF

echo "Wrote deploy/.env for ${DOMAIN}. Back it up somewhere safe."
