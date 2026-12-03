#!/usr/bin/env bash
# Creates deploy/.env with the domain and freshly generated secrets. Run once per server.
#
#   ./scripts/init-env.sh <domain> <email-for-lets-encrypt> <reverb-app-key>
#   ./scripts/init-env.sh 13-62-92-57.sslip.io you@example.com 3f9c...
#
# The domain is the main (central) address; tenants become <tenant>.<domain>.
# The Reverb app key must be the same value as the REVERB_APP_KEY variable of the GitHub
# environment that builds the frontend image (it is public: browsers see it). The Reverb
# secret is generated here and never leaves the server.
# Keep a copy of the generated .env somewhere safe (password manager): APP_KEY and
# DB_PASSWORD are needed to restore backups.
set -euo pipefail

cd "$(dirname "$0")/.."

DOMAIN="${1:-}"
ACME_EMAIL="${2:-}"
REVERB_KEY="${3:-}"
if [ -z "$DOMAIN" ] || [ -z "$ACME_EMAIL" ] || [ -z "$REVERB_KEY" ]; then
  echo "Usage: $0 <domain> <email> <reverb-app-key>" >&2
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
REVERB_APP_KEY=${REVERB_KEY}
REVERB_APP_SECRET=$(rand 32)

# Which images to run (built by GitHub Actions). "staging" = latest build of the staging branch;
# set a commit tag (sha-xxxxxxx) to pin or roll back.
IMAGE_TAG=staging

# staging | production. Destructive tools (reset-staging.sh) refuse to run on production.
DEPLOY_ENV=staging

# Email (Amazon SES SMTP) — fill in later, then: docker compose -f docker-compose.prod.yml up -d
MAIL_MAILER=log
MAIL_HOST=
MAIL_PORT=
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=
EOF

echo "Wrote deploy/.env for ${DOMAIN}. Back it up somewhere safe."
