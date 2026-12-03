# Staging deployment (Amazon Lightsail, one server, images from GitHub Actions)

```
push to `staging` ─► GitHub Actions: CI (tests) ─► build image ─► ghcr.io (GitHub Container Registry)
                                                                          │
server: ./scripts/update.sh ─► backup ─► download images ─► restart ◄────┘
```

The server never builds: it only runs Docker images. Only **Caddy** is open to the internet;
it handles HTTPS and routes:

| Path | Goes to |
|---|---|
| `/backend/*` | Laravel API (`/backend` removed; Laravel is told via `X-Forwarded-Prefix`) |
| `/app/*` | Reverb websockets (live updates) |
| everything else | Next.js frontend |

Staging server: Lightsail `erp-server` (2 GB, eu-north-1), static IP `13.62.92.57`.
Addresses: `https://13-62-92-57.sslip.io`, tenants `https://<tenant>.13-62-92-57.sslip.io`
(sslip.io turns the IP into a hostname; no DNS setup needed).

HTTPS certificates are issued **on demand** per hostname by Let's Encrypt, only after Laravel
confirms the hostname is the main domain or a registered tenant (`/api/internal/tls-check`).
The first visit to a new tenant takes a few seconds longer while its certificate is issued.

---

## A. GitHub (once)

1. **Branch**: create `staging` in both repos (`system_backend`, `system_frontend`).
2. **Frontend environment**: `system_frontend` → Settings → Environments → New environment
   `staging` → add **variables** (not secrets):
   - `STAGING_DOMAIN` = `13-62-92-57.sslip.io`
   - `REVERB_APP_KEY` = the Reverb key (same value goes into the server `.env`, step C)
3. **Protect branches** (Settings → Branches): `main` and `staging` — require a pull request
   and passing CI.
4. Push to `staging` → Actions tab → "Deploy staging" must finish green in both repos.
   The images appear under the organization's **Packages**.

## B. Server access to the code and images (once)

**Deploy folder** (compose, Caddyfile, scripts) comes from the backend repo with a read-only
deploy key. On the server:

```bash
ssh-keygen -t ed25519 -N "" -f ~/.ssh/backend_deploy
cat ~/.ssh/backend_deploy.pub     # GitHub: system_backend → Settings → Deploy keys → Add (read-only)
cat >> ~/.ssh/config <<'EOF'
Host github-backend
  HostName github.com
  IdentityFile ~/.ssh/backend_deploy
EOF
git clone -b staging git@github-backend:Trinity-DevWorks/system_backend.git /opt/erp/backend
chmod +x /opt/erp/backend/deploy/scripts/*.sh
```

**Images**: private GHCR images need a login. Create a GitHub **classic** personal access
token with only the `read:packages` scope (GitHub → Settings → Developer settings), then:

```bash
docker login ghcr.io -u <github-username>    # paste the token as the password
```

## C. Configure and start

```bash
cd /opt/erp/backend/deploy
./scripts/init-env.sh 13-62-92-57.sslip.io you@example.com <REVERB_APP_KEY>
cat .env    # save a copy in your password manager (needed to restore backups)
./scripts/update.sh                       # downloads images, starts everything
docker compose -f docker-compose.prod.yml ps   # all "healthy"/"running"
```

Migrations run automatically when the `app` container starts.

## D. First data — do NOT run `db:seed`

`db:seed` creates a super admin `test@example.com` / `password` and a demo tenant. Instead:

```bash
docker compose -f docker-compose.prod.yml exec app php artisan db:seed --class=ModuleSeeder --force

read -rp "Admin email: " ADMIN_EMAIL; read -rsp "Admin password: " ADMIN_PASSWORD; echo
docker compose -f docker-compose.prod.yml exec -T -e ADMIN_EMAIL -e ADMIN_PASSWORD app php artisan tinker --execute='
$u = App\Models\User::firstOrCreate(["email" => getenv("ADMIN_EMAIL")], ["name" => "Admin", "password" => getenv("ADMIN_PASSWORD"), "is_active" => true]);
$u->forceFill(["is_super_admin" => true])->save(); echo "super admin ready\n";'
```

Open `https://13-62-92-57.sslip.io`, sign in as that admin, create a tenant with domain
`<tenant>.13-62-92-57.sslip.io` (letters, digits, hyphens — no underscores: certificates
don't allow them). Then open `https://<tenant>.13-62-92-57.sslip.io`.

## Everyday

| Task | How |
|---|---|
| Ship a change to staging | merge into `staging` → wait for green "Deploy staging" (both repos) → on the server `./scripts/update.sh` |
| Roll back | `.env`: `IMAGE_TAG=sha-<commit>` → `./scripts/update.sh` (DB changes: restore the pre-update backup) |
| Logs | `docker compose -f docker-compose.prod.yml logs -f --tail=100 app` |
| Status | `docker compose -f docker-compose.prod.yml ps` |
| Backup now | `./scripts/backup.sh` (also nightly 03:30 UTC, kept 14 days; Lightsail snapshot 04:00 UTC) |

### Restore a backup

```bash
docker compose -f docker-compose.prod.yml stop app queue scheduler reverb frontend caddy
docker compose -f docker-compose.prod.yml exec -T postgres pg_restore -U erp -d erp_central --clean --if-exists < /opt/erp/backups/db-XXXX.dump
docker run --rm -v erp_app_storage:/data -v /opt/erp/backups:/b alpine sh -c 'cd /data && tar xzf /b/files-XXXX.tar.gz'
docker compose -f docker-compose.prod.yml up -d
```

Server gone: create a new instance from the latest Lightsail snapshot, attach the static IP.

## Memory (2 GB server)

The whole stack uses about 1–1.4 GB; a 2 GB swap file covers peaks. PHP-FPM allows up to 20
workers (`docker/php/zz-fpm.conf`) — fine for staging traffic; if `free -h` shows swap in
constant use, lower `pm.max_children` or move to the 4 GB plan.

## Later: production

A second server, its own GitHub environment (`production`) and image tag, built from `main`,
preferably on a real domain (`A` records for `mysite.com` and `*.mysite.com` → its static IP).

## Email (optional)

Amazon SES SMTP: verify the sender, create SMTP credentials, put `MAIL_MAILER=smtp` and the
`MAIL_*` values in `.env`, then `docker compose -f docker-compose.prod.yml up -d`. New SES
accounts can only send to verified addresses until production access is approved.
