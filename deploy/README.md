# Production deployment (Amazon Lightsail, one server)

One Ubuntu server runs the whole stack with Docker Compose. Only **Caddy** is open to the
internet; it handles HTTPS and routes:

| Path | Goes to |
|---|---|
| `/backend/*` | Laravel API (`/backend` removed; Laravel is told via `X-Forwarded-Prefix`) |
| `/app/*` | Reverb websockets (live updates) |
| everything else | Next.js frontend |

Addresses: main site `https://<DOMAIN>`, tenants `https://<tenant>.<DOMAIN>`.
Until there is a real domain, `<DOMAIN>` is the server IP on **sslip.io**: static IP
`13.48.10.20` → `13-48-10-20.sslip.io` (no DNS setup needed).

HTTPS certificates are issued **on demand** per hostname by Let's Encrypt, only after Laravel
confirms the hostname is the main domain or a registered tenant (`/api/internal/tls-check`).
The first visit to a new tenant takes a few seconds longer while its certificate is issued.

Files here: `docker-compose.prod.yml`, `Caddyfile`, `scripts/` (setup, env, update, backup).

---

## 1. Create the server (Lightsail console or CLI, Region eu-north-1)

- Instance: **Ubuntu 24.04**, **4 GB RAM / 2 vCPU** plan, your SSH key pair.
- **Static IP**: create one and attach it (the sslip.io address is built from it).
- Networking (firewall): allow **22, 80, 443** only.
- Snapshots: turn on **automatic daily snapshots**.

## 2. Prepare the server

```bash
ssh ubuntu@<STATIC_IP>
# copy scripts/server-setup.sh up first (scp) or paste it, then:
sudo bash server-setup.sh
exit   # log in again so the docker group applies
```

## 3. Get the code (GitHub deploy keys)

The repos are private. On the server create one read-only key per repo:

```bash
ssh-keygen -t ed25519 -N "" -f ~/.ssh/backend_deploy
ssh-keygen -t ed25519 -N "" -f ~/.ssh/frontend_deploy
cat ~/.ssh/backend_deploy.pub ~/.ssh/frontend_deploy.pub
```

Add each public key in GitHub → repo → Settings → Deploy keys (read-only), then:

```bash
cat >> ~/.ssh/config <<'EOF'
Host github-backend
  HostName github.com
  IdentityFile ~/.ssh/backend_deploy
Host github-frontend
  HostName github.com
  IdentityFile ~/.ssh/frontend_deploy
EOF
git clone -b <branch> git@github-backend:Trinity-DevWorks/system_backend.git  /opt/erp/backend
git clone -b <branch> git@github-frontend:Trinity-DevWorks/system_frontend.git /opt/erp/frontend
chmod +x /opt/erp/backend/deploy/scripts/*.sh
```

## 4. Configure and start

```bash
cd /opt/erp/backend/deploy
./scripts/init-env.sh 13-48-10-20.sslip.io you@example.com   # your static IP, dashes
cat .env    # save a copy in your password manager (needed to restore backups)
docker compose -f docker-compose.prod.yml up -d --build      # first build ~10-15 min
docker compose -f docker-compose.prod.yml ps                 # all "healthy"/"running"
```

Migrations run automatically when the `app` container starts.

## 5. First data — do NOT run `db:seed`

`db:seed` creates a super admin `test@example.com` / `password` and a demo tenant. Instead:

```bash
docker compose -f docker-compose.prod.yml exec app php artisan db:seed --class=ModuleSeeder --force

read -rp "Admin email: " ADMIN_EMAIL; read -rsp "Admin password: " ADMIN_PASSWORD; echo
docker compose -f docker-compose.prod.yml exec -T -e ADMIN_EMAIL -e ADMIN_PASSWORD app php artisan tinker --execute='
$u = App\Models\User::firstOrCreate(["email" => getenv("ADMIN_EMAIL")], ["name" => "Admin", "password" => getenv("ADMIN_PASSWORD"), "is_active" => true]);
$u->forceFill(["is_super_admin" => true])->save(); echo "super admin ready\n";'
```

Open `https://<DOMAIN>`, sign in as that admin, create a tenant with domain
`<tenant>.<DOMAIN>` (letters, digits and hyphens only — no underscores: certificates
don't allow them in hostnames). Then open `https://<tenant>.<DOMAIN>`.

## Everyday

| Task | Command (in `/opt/erp/backend/deploy`) |
|---|---|
| Deploy new code | `./scripts/update.sh` (backs up first) |
| Logs | `docker compose -f docker-compose.prod.yml logs -f --tail=100 app` |
| Status | `docker compose -f docker-compose.prod.yml ps` |
| Backup now | `./scripts/backup.sh` (also nightly 03:30 UTC, kept 14 days) |

### Restore a backup

```bash
docker compose -f docker-compose.prod.yml stop app queue scheduler reverb frontend caddy
docker compose -f docker-compose.prod.yml exec -T postgres pg_restore -U erp -d erp_central --clean --if-exists < /opt/erp/backups/db-XXXX.dump
docker run --rm -v erp_app_storage:/data -v /opt/erp/backups:/b alpine sh -c 'cd /data && tar xzf /b/files-XXXX.tar.gz'
docker compose -f docker-compose.prod.yml up -d
```

For a full disaster (server gone): create a new instance from the latest Lightsail snapshot.

## Moving to a real domain later

1. DNS: `A` record for `mysite.com` and `*.mysite.com` → the static IP.
2. In `.env` set `DOMAIN=mysite.com`, then `docker compose -f docker-compose.prod.yml up -d --build`
   (the frontend is rebuilt because the domain is baked in at build time).
3. Update each tenant's domain row to `<tenant>.mysite.com`.

## Email (optional, later)

Amazon SES SMTP: verify the sender, create SMTP credentials, put `MAIL_MAILER=smtp` and the
`MAIL_*` values in `.env`, then `up -d`. New SES accounts can only send to verified
addresses until production access is approved.
