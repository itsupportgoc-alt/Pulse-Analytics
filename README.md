# Pulse Analytics

A centralised, multi-website analytics platform built with plain PHP 8.2, MySQL/MariaDB,
vanilla JavaScript, Bootstrap 5 and Chart.js. It runs on Hostinger shared hosting and on
Windows XAMPP. There is no Node.js build step and no external analytics service.

One private dashboard monitors every registered website through a small first-party tracking
snippet. **All statistics are aggregated from real tracking records** — no seeded or demo
visitor data exists anywhere in the codebase.

## What is included

- **Dashboard** with 12 KPI cards, period-over-period deltas, 8 charts and a live visitor panel.
- **Multi-website management**: add, edit, pause, delete, regenerate tracking ids, isolated data.
- **Tracking**: `public/tracker.js` + `public/api/collect.php` collect page views, sessions,
  unique visitors, landing/exit pages, referrers, UTM campaigns, search engines, devices,
  browsers, operating systems, screen size, language, country and custom events.
- **Real-time monitor** polling every 5 seconds (no page reloads).
- **Reports**: top/least pages, landing/exit pages, navigation paths, scroll depth, events,
  goals and conversions, monthly/yearly traffic, website comparison, CSV/XLSX/PDF exports,
  scheduled emailed reports.
- **Uptime monitoring** independent of web analytics: HTTP status, response time, uptime %,
  SSL expiry and alerts, driven by cron.
- **Security**: hashed passwords, CSRF tokens, prepared statements everywhere, output escaping,
  session hardening, login throttling, request rate limits, origin validation, audit logging,
  HTTPS enforcement, CSP and security headers.
- **Privacy**: anonymised IP hashing, optional Do-Not-Track, consent-first tracker mode,
  configurable retention, per-website data deletion.

## Download and install on Windows

1. Download the repository ZIP: <https://github.com/itsupportgoc-alt/Pulse-Analytics/archive/refs/heads/main.zip>
   (or `git clone https://github.com/itsupportgoc-alt/Pulse-Analytics.git`).
2. Unzip it anywhere and start MySQL from the XAMPP Control Panel.
3. Right-click `install-windows.ps1` → **Run with PowerShell** (or run
   `powershell -NoProfile -ExecutionPolicy Bypass -File install-windows.ps1`).
   It asks for your MySQL details, creates the database and first administrator,
   then installs the **Pulse Analytics** desktop app on your Desktop and Start Menu.

Prefer the manual route? Follow *Quick start* below and run
`desktop/install-app.ps1` afterwards for the desktop app.

## Requirements

- PHP 8.2+ with `pdo_mysql`, `curl`, `openssl`, `mbstring`, `zip`, `json`
- MySQL 5.7+ or MariaDB 10.3+
- Apache (Hostinger, XAMPP) or PHP's built-in server for development

## Quick start (XAMPP / local)

```bash
# 1. Create config/config.php from the sample and set DB credentials
cp config/config.sample.php config/config.php

# 2. Create the database, tables and the first administrator
php bin/install.php --email=you@example.com --password='StrongPassword1' --name="Your Name"

# 3. Run
php -S 127.0.0.1:8099 -t public
```

Open http://127.0.0.1:8099, sign in, add a website, copy its snippet from
**Tracking Installation** and paste it before `</head>` on the website.

Detailed guides:

- [XAMPP installation](docs/INSTALL_XAMPP.md)
- [Hostinger deployment](docs/DEPLOY_HOSTINGER.md)
- [Tracking installation](docs/TRACKING.md)
- [Architecture and data model](docs/ARCHITECTURE.md)
- [Security](docs/SECURITY.md)
- [Privacy & consent template](docs/PRIVACY.md)
- [Testing results](docs/TESTING.md)
- [Phase-by-phase status](docs/PHASES.md)

## Cron jobs

| Purpose | Command | Suggested schedule |
|---|---|---|
| Uptime + SSL checks | `php cron/run_uptime_checks.php` | every 5 minutes |
| Retention / cleanup | `php cron/maintenance.php` | daily, 03:15 |
| Scheduled reports | `php cron/scheduled_reports.php` | hourly or daily |

## Project structure

```
app/            application code (never web-accessible)
  Analytics/    tracking ingestion, statistics, sources, geo, user agents
  Core/         database, auth, CSRF, settings, rate limiting, views
  Export/       CSV, XLSX and PDF writers
  Monitoring/   uptime + SSL checker and alert lifecycle
  Reports/      report data builder
  Views/        server-rendered templates and layouts
bin/            CLI installer and admin manager
config/         configuration (config.php is git-ignored)
cron/           scheduled jobs
database/       schema.sql
public/         the only web-accessible directory
  api/          tracking ingestion + realtime JSON
  assets/       CSS, JS and vendored libraries
tests/          end-to-end HTTP test suite
storage/        logs, cache, reports (not web-accessible)
```

## Verifying the build

```bash
php bin/install.php --fresh --email=admin@example.com --password='AdminPulse#2026'
bash tests/run.sh
```

The suite performs real HTTP requests, registers websites, sends tracking events, checks data
isolation, CSRF rejection, origin validation, duplicate suppression, exports, uptime checks and
cron jobs. Latest result: **115 passed, 0 failed** (see [docs/TESTING.md](docs/TESTING.md)).

## Licence / ownership

Delivered as your private project. Keep `config/config.php` out of version control and rotate the
database password if it was ever shared.
