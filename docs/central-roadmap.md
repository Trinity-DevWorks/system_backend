# Central domain roadmap

Features planned for the central (platform admin) domain that are **not built yet**.
When one is built, move it to "Done" with the date.

## On hold (decided: later)

| Feature | What it does | Notes |
|---|---|---|
| Two-factor login for central admins | A 6-digit code from an authenticator app (Google Authenticator, etc.) after the password. | Held for a future update. |
| Log in as tenant (impersonation) | A central admin opens a tenant as one of its users to see what they see, for support. | Must be audited and clearly marked while active. |

## Still to build

| Feature | What it does | Notes |
|---|---|---|
| Default settings for new tenants | Default language, currency, timezone, etc. applied when a tenant is created. | |
| Tenant backup / export | Download one tenant's data (support, or when a customer leaves). | |
| Custom domains | A tenant uses its own domain (e.g. `erp.company.com`) instead of a subdomain. | Bigger: needs DNS checks and SSL certificates. |

## Done

- 2026-12-07 — Central optimizations: maintenance / announcement changes pushed over Reverb (tenant apps poll only while disconnected, re-sync on reconnect), central audit log and old announcement reads pruned, per-tenant queued jobs for usage, clean-ups and announcement emails (batches of 10), trigram search indexes on tenants / domains plus missing foreign-key indexes.
- 2026-12-03 — Modules per tenant, plans = limits only (Basic / Pro / Pro+): choose modules and the pages inside each per tenant (warnings + "Add missing pages" when a page uses a switched-off page), price = plan + per-module prices, plans add email on/off + emails per month.
- 2026-12-01 — System health email alerts (checked every 5 minutes; email to chosen central users and extra addresses when a check turns red, reminder while it stays red, note when fixed; test button).
- 2026-12-01 — Announcements (banner inside tenants in English / Arabic, 4 types, all / plans / chosen tenants, all users or owners and admins, start / end, optional link, closable or not, drafts; "What's new" list in the tenant header; seen / opened / closed stats per tenant; optional email copy when it goes live).
- 2026-12-01 — Maintenance mode (all or chosen tenants, message in English / Arabic, optional start with warning banner and optional end).
- 2026-12-01 — System health page (database, Redis, queue, scheduler, mail, live updates, disk, failed jobs with retry / delete).
- 2026-12-01 — Active sessions (see and sign out devices; idle sessions expire after 30 days).
- 2026-11-30 — Login protection (account locked for 15 minutes after 5 wrong passwords).
- Earlier — Tenants, subscription plans and limits, tenant subscription page, owner support, usage stats, Reports module, central users / roles / permissions, audit log, profile, platform branding, platform email.
