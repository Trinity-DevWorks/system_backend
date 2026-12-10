# Staging deployment (Amazon Lightsail, one server, images from GitHub Actions)

```
merge into `staging` ─► GitHub Actions: CI (tests) ─► build image ─► ghcr.io (GitHub Container Registry)
                                                         │
                                  deploy job: SSH ─► server: deploy-hook.sh ─► update.sh
                                                     (backup ─► download images ─► restart)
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
3. **Protect branches** (Settings → Rules → Rulesets): `main` and `staging` — require a pull
   request and passing CI.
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
  User git
  IdentityFile ~/.ssh/backend_deploy
  IdentitiesOnly yes
EOF
git clone -b staging git@github-backend:Trinity-DevWorks/system_backend.git /opt/erp/backend
chmod +x /opt/erp/backend/deploy/scripts/*.sh
```

**Images**: private GHCR images need a login. Create a GitHub **classic** personal access
token with only the `read:packages` scope (GitHub → Settings → Developer settings), then:

```bash
docker login ghcr.io -u <github-username>    # paste the token as the password
```

## B2. Automatic deploys (once)

After each image is pushed, the `deploy` job SSHes into the server with its **own** key. On the
server that key is locked to `deploy-hook.sh` (forced command + `restrict`): it cannot open a
shell, run other commands or forward ports. Two pipelines finishing together are queued
(a lock in `update.sh` makes the second one wait for the first).

1. On your PC: `ssh-keygen -t ed25519 -N "" -C github-deploy -f github_deploy`
2. On the server, append to `~/.ssh/authorized_keys` (one line):
   `command="bash /opt/erp/backend/deploy/scripts/deploy-hook.sh",restrict <contents of github_deploy.pub>`
3. Server host key: `ssh-keyscan -t ed25519 13.62.92.57` (check its fingerprint against
   `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub` on the server).
4. In **both** repos → Settings → Environments → `staging`:
   - variable `STAGING_HOST` = `13.62.92.57`
   - secret `STAGING_SSH_KEY` = contents of `github_deploy` (private key)
   - secret `STAGING_SSH_KNOWN_HOSTS` = the `ssh-keyscan` line
5. Delete the local `github_deploy` files. Revoke: remove the line from `authorized_keys`.

Log of every automatic deploy: `/opt/erp/deploy.log` (also shown in the Actions run).

### Email after every deploy

Each "Deploy staging" run ends with one email: **succeeded** (only after the server confirmed
every service healthy) or **FAILED** with the stage that broke (tests, image build, deploy).
With Gmail (needs 2-step verification; create an **app password** at
myaccount.google.com/apppasswords), in **both** repos:

```powershell
gh variable set SMTP_SERVER   --repo Trinity-DevWorks/system_backend --body smtp.gmail.com
gh variable set SMTP_PORT     --repo Trinity-DevWorks/system_backend --body 465
gh variable set SMTP_USERNAME --repo Trinity-DevWorks/system_backend --body you@gmail.com
gh variable set MAIL_TO       --repo Trinity-DevWorks/system_backend --body "you@gmail.com,friend@example.com"
gh secret   set SMTP_PASSWORD --repo Trinity-DevWorks/system_backend   # paste the app password when asked
```

(repeat with `system_frontend`). No `MAIL_TO` = no email. A mail error never fails the deploy.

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

`db:seed` creates a super admin `test@example.com` / `password` and a demo tenant fixed to
`tenant.localhost`. Instead (each script asks its questions; passwords are never shown or logged):

```bash
docker compose -f docker-compose.prod.yml exec app php artisan db:seed --class=ModuleSeeder --force
./scripts/create-admin.sh     # platform super admin (central API)
./scripts/create-tenant.sh    # a company: name, subdomain, owner email + password, all modules? (Y)
```

The company opens at `https://<subdomain>.13-62-92-57.sslip.io` (subdomain: letters, digits,
hyphens — no underscores: certificates don't allow them). Its owner signs in there.

### Start over (staging only)

```bash
./scripts/reset-staging.sh    # type RESET: backup, drop every company, rebuild empty DB, clear Redis
./scripts/create-admin.sh
./scripts/create-tenant.sh
```

It refuses to run unless `.env` has `DEPLOY_ENV=staging`. Never change things inside a running
container (e.g. `composer require`): containers are replaced on every update. Code and packages
change through Git → GitHub Actions → new image.

## Off-server backups (Lightsail bucket)

The nightly backup is also uploaded to the private Lightsail bucket `erp-staging-backups-0fa436`
(eu-north-1, 5 GB plan, $1/month), folder `nightly/`, kept 30 days. Its access key lives only on
the server in `/opt/erp/backup-s3.env` (mode 600; not in git, not in containers). Without that file
`backup.sh` only keeps local copies.

Restore from the bucket (server lost): on the new server, put the key back in
`/opt/erp/backup-s3.env` (Lightsail console → Storage → bucket → Permissions → create a new key), then

```bash
docker run --rm --env-file /opt/erp/backup-s3.env -v /opt/erp/backups:/b amazon/aws-cli:2.43.5 \
  s3 cp s3://erp-staging-backups-0fa436/nightly/ /b/ --recursive --exclude '*' --include '*-YYYYMMDD-*'
```

and follow "Restore a backup" below.

## Everyday

| Task | How |
|---|---|
| Ship a change to staging | merge a PR into `staging` → "Deploy staging" tests, builds and deploys by itself |
| Deploy again without a change | Actions → Deploy staging → Run workflow (or on the server `./scripts/update.sh`) |
| Roll back | `.env`: `IMAGE_TAG=sha-<commit>` → `./scripts/update.sh` (DB changes: restore the pre-update backup). Set it back to `staging` afterwards, or automatic deploys keep running the pinned version |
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
