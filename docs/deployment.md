# Deployment readiness (Option B)

Operator notes for running and later deploying the ERP API.  
Related issue: [Trinity-DevWorks/Issues#29](https://github.com/Trinity-DevWorks/Issues/issues/29).

This is **scaffolding only** — there is no live staging/production host wired yet.

## Repositories

| Repo | Role |
|------|------|
| `system_backend` | Laravel multi-tenant API (this repo) |
| `system_frontend` | Next.js UI, checked out next to it as `../frontend` |

```text
system/
  backend/    ← docker compose lives here
  frontend/   ← built by the `frontend` service
```

## Docker Compose (test environment)

One command runs the whole system:

```bash
docker compose up -d --build
docker compose exec app php artisan db:seed --force   # demo tenant, first time only
```

The `.env` next to `docker-compose.yml` must have `APP_KEY` (all backend containers share it). `REVERB_APP_ID`, `REVERB_APP_KEY` and `REVERB_APP_SECRET` are read from it too (defaults exist). Generate a key with `php artisan key:generate --show`.

| Service | Host port | Notes |
|---------|-----------|--------|
| `frontend` | 3000 | Next.js production build |
| `app` | 8088 → 8000 | nginx + PHP-FPM. Runs central and tenant migrations on start |
| `reverb` | 8089 → 8080 | Live updates (notifications) over WebSocket |
| `queue` | — | `queue:work` (tenant creation, emails, exports) |
| `scheduler` | — | `schedule:work` (prices, periodic accounting, prunes, digests, depreciation) |
| `postgres` | 5433 → 5432 | Central DB `erp_central`; one schema per tenant |
| `redis` | (internal) | Cache, sessions, queue |
| `mailpit` | 1025, 8025 | Profile `with-mail`; only usable with `APP_ENV=local` |

The stack runs with `APP_ENV=staging` and `APP_DEBUG=false`. Workers start only after `app` is healthy (`/api/health`), so migrations finish first.

What the containers do on start (`docker/entrypoint.sh`): write the Compose settings into `.env`, cache config/routes/events/views (`php artisan optimize`, skipped when `APP_ENV=local`), and in `app` only, run central and tenant migrations.

Production-minded defaults:

- **Passwords:** the database password comes from `DOCKER_DB_PASSWORD` in `.env` (default `secret`, test only). Set it before the first start; Postgres keeps the first one.
- **Database port** 5433 is bound to `127.0.0.1`, so only the machine itself can reach it.
- **Logs** rotate at 10 MB, 5 files per container.
- **Health checks** on `app`, `reverb`, `frontend`, `postgres` and `redis`; `docker compose ps` shows them.
- **Queue worker** restarts itself every hour (`--max-time=3600`) and gets 100 s to finish a job on stop.
- **Mail** uses the `log` driver until a company sets its own SMTP in Settings → Email.

Stop the local dev servers first (they share port 3000). Data lives in the `postgres_data`, `redis_data` and `app_storage` volumes; `docker compose down -v` wipes them.

Frontend `NEXT_PUBLIC_*` values are baked in at build time: rebuild the `frontend` image after changing them. The browser must reach the API on 8088 and Reverb on 8089.

## Migrations and tenancy

Stancl tenancy with PostgreSQL uses:

1. **Central database** (`erp_central`, schema `public`) — tenants, domains, modules (`php artisan migrate`)
2. **Per-tenant schemas** — created when a tenant is created (`PostgreSQLSchemaManager` + migrate jobs)

Typical first boot after Compose is healthy:

```bash
# Seed demo tenant + owner
docker compose exec app php artisan db:seed --force

# Health (Compose publishes the API on host 8088)
curl -s http://localhost:8088/api/health
```

Demo tenant (`TenantSeeder`): open **http://tenant.localhost:3000**, login `tenant@gmail.com` / `12345678`.

Central domains default to `app.localhost,localhost,127.0.0.1` (see `CENTRAL_DOMAIN`).  
Tenant APIs are identified by **hostname** (e.g. `tenant.localhost`). Map hosts in `/etc/hosts`:

```text
127.0.0.1 app.localhost
127.0.0.1 tenant.localhost
```

### Frontend “Network Error”

Docker frontend builds with `NODE_ENV=production`. URL helpers must honor `NEXT_PUBLIC_*` (see `system_frontend/lib/config.js`). Rebuild the frontend image after changing those build args. Browser calls must use host port **8088**.
## Environment checklist (names only — no secrets in git)

See [`.env.example`](../.env.example). Important groups:

| Area | Variables |
|------|-----------|
| App | `APP_KEY`, `APP_URL`, `APP_ENV` |
| Central tenancy | `CENTRAL_DOMAIN` |
| Database | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` |
| Redis / queue | `REDIS_*`, `QUEUE_CONNECTION`, `CACHE_STORE` |
| Auth CORS | `SANCTUM_STATEFUL_DOMAINS` |
| Mail / files | `MAIL_*`, `FILESYSTEM_DISK` |

Frontend (sibling repo) uses `NEXT_PUBLIC_*` — see `system_frontend/.env.example`.

### Production safety

- Set `APP_ENV=production` and `APP_DEBUG=false`. With `APP_ENV=local`, `config/tenancy.php` also treats `localhost`, `app.localhost` and `127.0.0.1` as central domains, and debug mode leaks stack traces.
- The central API (`/tenants`, `/modules`, `/tenants/{tenant}/modules`) requires a **super admin** token (`users.is_super_admin` in the central database). Promote an operator with `php artisan tinker` → `User::where('email', '...')->first()->forceFill(['is_super_admin' => true])->save();`.
- Central tokens expire after `CENTRAL_TOKEN_TTL_MINUTES` (default 720).

## CI

On every push/PR to `main`:

- Composer validate + audit
- PHPUnit
- Pint
- PHPStan (fails CI on any finding)

Local equivalent: `composer ci:full`

## Deploy stub

Workflow: `.github/workflows/deploy-staging.yml` (`workflow_dispatch` only).

It validates Compose and builds the API image. It does **not** push to a registry or SSH to a host. When a host exists (Option C), extend that workflow with secrets and deploy steps.

## Future host checklist (Option C)

1. Choose host (VPS, Forge, Railway, etc.) and container registry  
2. Set production secrets (`APP_KEY`, DB, Redis, domains)  
3. Point DNS: central domain + `*.tenant` wildcard  
4. TLS / reverse proxy  
5. Run central migrate; create tenants; keep **queue workers** running  
6. Wire frontend `NEXT_PUBLIC_*` to real API URLs  
7. Backups for central + all tenant databases  
