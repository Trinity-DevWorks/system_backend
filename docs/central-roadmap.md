# Central domain roadmap

Features planned for the central (platform admin) domain that are **not built yet**.
When one is built, move it to "Done" with the date.

## On hold (decided: later)

| Feature | What it does | Notes |
|---|---|---|
| Two-factor login for central admins | A 6-digit code from an authenticator app (Google Authenticator, etc.) after the password. | Held for a future update. |
| Log in as tenant (impersonation) | A central admin opens a tenant as one of its users to see what they see, for support. | Must be audited and clearly marked while active. |
| System health email alerts | Email the platform admins when a System health check turns red (queue stopped, scheduler late, failed jobs, disk full). | Builds on the System health page. |

## Still to build

| Feature | What it does | Notes |
|---|---|---|
| Announcements | Central writes a message that appears as a banner inside tenants ("New feature…", "Planned downtime Friday 10pm"). | Choose who sees it: all tenants, or a plan / chosen tenants. |
| Default settings for new tenants | Default language, currency, timezone, etc. applied when a tenant is created. | |
| Tenant backup / export | Download one tenant's data (support, or when a customer leaves). | |
| Custom domains | A tenant uses its own domain (e.g. `erp.company.com`) instead of a subdomain. | Bigger: needs DNS checks and SSL certificates. |

## Done

- 2026-12-01 — Maintenance mode (all or chosen tenants, message in English / Arabic, optional start with warning banner and optional end).
- 2026-12-01 — System health page (database, Redis, queue, scheduler, mail, live updates, disk, failed jobs with retry / delete).
- 2026-12-01 — Active sessions (see and sign out devices; idle sessions expire after 30 days).
- 2026-11-30 — Login protection (account locked for 15 minutes after 5 wrong passwords).
- Earlier — Tenants, subscription plans and limits, tenant subscription page, owner support, usage stats, Reports module, central users / roles / permissions, audit log, profile, platform branding, platform email.
