#!/bin/sh
set -e

cd /var/www/html

if [ ! -f .env ] && [ -f .env.example ]; then
  cp .env.example .env
fi

# Compose passes settings as environment variables. Write them into .env as well, so every
# process (php-fpm, artisan, queue, reverb) reads the same values and .env.example defaults
# never win.
upsert_env() {
  key="$1"
  val="$2"
  case "$val" in
    *" "*|*"#"*) val="\"$val\"" ;;
  esac
  if grep -qE "^${key}=" .env; then
    awk -v k="$key" -v v="$val" 'BEGIN { FS = "=" } $1 == k { print k "=" v; next } { print }' .env > .env.tmp
    mv .env.tmp .env
  else
    echo "${key}=${val}" >> .env
  fi
}

for key in $(env | sed -n 's/^\([A-Z][A-Z0-9_]*\)=.*/\1/p' \
  | grep -E '^(APP|DB|REDIS|CACHE|QUEUE|SESSION|LOG|BROADCAST|REVERB|MAIL|FRONTEND|CENTRAL|SANCTUM|FILESYSTEM|ATTACHMENT|AUDIT|EXCHANGE_RATE|CORS)_|^CENTRAL_DOMAIN$|^TRUSTED_PROXIES$|^DEPLOY_ENV$'); do
  eval "val=\${$key}"
  [ -n "$val" ] && upsert_env "$key" "$val"
done

if ! grep -qE '^APP_KEY=base64:.+' .env; then
  php artisan key:generate --force --no-interaction
fi

php artisan storage:link --no-interaction >/dev/null 2>&1 || true
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

# Outside local development, cache config, routes, events and views (much faster requests).
if [ "${APP_ENV:-production}" != "local" ]; then
  php artisan optimize --no-interaction >/dev/null
else
  php artisan optimize:clear --no-interaction >/dev/null
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  php artisan migrate --force --no-interaction
  php artisan tenants:migrate --force --no-interaction
fi

exec "$@"
