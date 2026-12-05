# Implementation status by phase

Every phase is implemented in the delivered code. Database schema version: **1**
(`database/schema.sql`).

## Phase 1 — Architecture and database
**Done.** Modular `app/` structure, PDO wrapper, config outside the web root, 15 tables with
primary keys, foreign keys, composite indexes, unique event ids, retention settings and audit
infrastructure. `database/schema.sql` imports cleanly into MariaDB 10.4 / MySQL 5.7+.
`bin/install.php` creates the database, imports the schema and seeds the first administrator.

## Phase 2 — Authentication and dashboard shell
**Done.** Secure login with lockout, session regeneration, CSRF tokens, role support, dark/light
theme, responsive sidebar, 12 KPI cards with previous-period deltas, filters (today, yesterday,
7/30/90 days, this/last month, custom), charts for visitors, page views, sources, devices, new vs
returning and hourly activity, plus live visitor and alert panels.

## Phase 3 — Website registration and tracking ids
**Done.** Add/edit/delete websites, pause/archive, enable/disable tracking, regenerate tracking id
(admin), uptime toggle, per-site alert email, installation status, unique 24-char ids, automatic
snippet generation and a dedicated Tracking Installation page. Deleting a website cascades its
analytics.

## Phase 4 — Tracker and collection API
**Done.** `public/tracker.js` (page views, sessions, heartbeats, scroll depth, SPA navigation,
outbound/download events, custom events, consent gating, `sendBeacon` on exit) and
`public/api/collect.php` with size limits, rate limits, origin/domain validation, bot and DNT
handling, duplicate suppression and idempotent writes. Tested with real HTTP calls.

## Phase 5 — Analytics and page views
**Done.** Visitors, sessions, page views with durations, landing/exit flags, dedupe, referrers,
UTM campaigns, search engines, device/browser/OS parsing, country lookup with caching, page
analytics (most/least visited, landing, exit), traffic analytics and session timelines.

## Phase 6 — Real-time monitoring
**Done.** Active window (default 5 minutes), sessions listed with website, current page, device,
country, browser/OS, session length and last activity. JSON endpoint polled every 5 seconds with
pause/resume; no page reload. Only visitors with real events appear.

## Phase 7 — Behavior, traffic sources, goals
**Done.** Navigation path transitions, entry/exit pages, scroll depth buckets, custom event
reporting, weekday activity, sources (direct/organic/social/referral/paid/email/campaign),
referrer list and campaign table. Goals for custom events, page views, downloads, outbound clicks,
session duration and pages-per-session produce deduplicated conversions.

## Phase 8 — Uptime and SSL monitoring
**Done.** Independent HTTP checks with redirect following, status, response time, uptime 7d/30d,
TLS certificate expiry via direct handshake, per-website health, manual “Check now”, cron job and
alert lifecycle (offline, server error, slow, SSL expiring/expired, tracking inactive) with
automatic resolution. Alerts are listed, filtered and resolvable in the UI.

## Phase 9 — Reports and exports
**Done.** Website comparison (current vs previous range), monthly and yearly traffic, scheduled
reports, CSV (UTF-8 BOM), XLSX (dependency-free writer) and server-generated PDF reports. Report
cron writes files to `storage/reports/` and emails them when mail is enabled.

## Phase 10 — Security, performance, deployment
**Done.** Prepared statements, CSRF, output escaping, CSP/security headers, HTTPS enforcement,
login throttling, ingestion rate limits, origin validation, audit logs, data deletion, retention
cron, docs for XAMPP and Hostinger, backup/restore procedure. End-to-end suite: 115 assertions
passing (see `docs/TESTING.md`).

## Known limitations / operational notes

- Scheduled report email requires a working `mail()` transport and `mail.enabled = true`.
- Country lookup depends on the optional `ip-api.com` provider (or Cloudflare's header).
- `tracking_api_keys` exists for hashed server-to-server keys but no ingestion endpoint currently
  consumes them; browser tracking uses the public tracking id plus origin validation.
- Visual layout and real-browser tracker behaviour were not inspected headlessly; see the manual
  checklist in `docs/TESTING.md`.
- Hostinger deployment steps are documented but must be performed on your account with your own
  database credentials.
