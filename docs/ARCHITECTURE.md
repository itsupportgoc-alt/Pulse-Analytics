# Architecture and data model

## Stack

- PHP 8.2 (no framework, no Composer runtime dependencies)
- MySQL/MariaDB (InnoDB, utf8mb4)
- Server-rendered HTML with Bootstrap 5, Chart.js 4 and Font Awesome, vendored locally
- Vanilla JS: tracker, dashboard shell, charts, real-time polling
- Cron scripts for uptime, retention and scheduled reports

```
Browser (tracked site)                 Browser (admin)
   tracker.js                             public/*.php
        |  POST JSON                           | session cookie
        v                                      v
  public/api/collect.php  ----------->  app/Core/Auth, Csrf, Filters
        |  origin/rate validation             |
        v                                     v
  app/Analytics/Ingest                 app/Analytics/Stats
        |  visitors, sessions,                | aggregates
        |  page_views, events, goals          |
        v                                     v
                 MySQL (pulse_analytics)
                        ^
        cron/run_uptime_checks.php (website_uptime, alerts)
        cron/maintenance.php (retention, closed sessions)
        cron/scheduled_reports.php (CSV/XLSX + email)
```

## Request flows

### Tracking a page view

1. `tracker.js` creates/reuses a first-party visitor id (cookie + localStorage) and a session id
   (30-minute inactivity window).
2. It POSTs JSON to `/api/collect.php` with the tracking id, event id, URL, title, referrer,
   screen, language and (on exit) duration.
3. `collect.php` applies CORS, size limits, IP/site rate limits, loads the website by tracking id
   and rejects unknown/disabled sites.
4. `Ingest::handle` validates the URL host and `Origin` against the registered domain, discards
   bots/DNT (per settings), parses the user agent, resolves country (cached, country only) and
   writes:
   - `visitors` (unique per website + id),
   - `sessions` (new or updated; source/UTM classification on creation),
   - `page_views` (deduplicated by website + event id),
   - `tracking_events` for custom/download/outbound events,
   - `conversions` when a goal matches.
5. Duplicate event ids are silently accepted (`204`) without writing twice. The previous page
   view is closed with a calculated duration and the session's bounce/duration/page count are
   updated. Heartbeats update activity and scroll depth without creating rows.

### Dashboard queries

All dashboards call `App\Analytics\Stats`, which composes indexed aggregate queries filtered by
the selected website ids and date range. `website_id` is always part of the filter, so data is
isolated per site; deleting a website cascades all of its analytics.

### Uptime

`cron/run_uptime_checks.php` (or the “Check now” button) performs an HTTP GET with redirects and
records status, total time and TLS certificate expiry from a direct TLS handshake. Alerts are
upserted per website + type (one open alert) and resolved automatically when the condition
clears. This is entirely separate from visitor analytics.

## Data model

| Table | Purpose | Key indexes |
|---|---|---|
| `admin_users` | Administrators, lockout state | unique email |
| `websites` | Registered properties, tracking ids, status | unique tracking id, domain |
| `tracking_api_keys` | Reserved hashed keys for server-side ingestion | unique key hash |
| `visitors` | First-party visitor identity per website | unique (website, visitor_uid), last_seen |
| `sessions` | Visits with acquisition, device and geo attributes | (website, started_at), (website, last_activity_at) |
| `page_views` | One row per tracked page view | unique (website, event_uid), (website, created_at), (website, path) |
| `tracking_events` | Custom, outbound, download, form events | unique (website, event_uid), (website, type/name, created_at) |
| `analytics_goals` | Goal definitions per website | website |
| `conversions` | Goal hits, one per goal+session | unique (goal, session), (website, created_at) |
| `website_uptime` | HTTP/TLS check history | (website, checked_at) |
| `website_alerts` | Open/resolved operational alerts | (website, is_resolved, type) |
| `audit_logs` | Administrative/security trail | created_at, user, action |
| `settings` | Key/value configuration | primary key |
| `rate_limits` | Fixed-window counters | (bucket, window_start) |
| `geo_cache` | Country lookup cache per subnet (no IPs) | primary key, expires_at |
| `scheduled_reports` | Report schedules | — |

Foreign keys cascade from `websites`, so deleting a site removes all of its data atomically.
Timestamps are stored in the application timezone (default `Asia/Manila`), which keeps
day-grouping queries simple and correct for the owner.

## Metric definitions

- **Total visitors** — sum of distinct visitors per day (visitor-days), useful for trend volume.
- **Unique visitors** — distinct first-party visitor ids in the range.
- **Sessions** — visits, split after 30 minutes of inactivity.
- **Bounce** — session with a single page view.
- **New visitor** — first-ever session for that visitor id on that website.
- **Adjusted bounce/seconds** — durations are capped (1 hour per page view, 24 hours per session)
  to avoid inflated numbers from abandoned tabs.

## Scale and retention

- Every hot query is scoped by `website_id` and a datetime range and backed by composite indexes.
- `page_views` and `tracking_events` use unique event ids for idempotent ingestion.
- `cron/maintenance.php` closes stale sessions, deletes data beyond configurable retention
  (events 180 d, page views 180 d, sessions/visitors 365 d by default), prunes uptime history,
  rate-limit buckets, geo cache and old report files.
- The tracker batches nothing beyond one request per event and uses `sendBeacon` on exit, so
  ingestion cost is one small insert set per page view.

## Directory responsibilities

- `public/` — only web-accessible directory; pages, JSON endpoints, tracker, assets.
- `app/Views/` — presentation only; no SQL beyond small lookups.
- `app/Analytics/` — ingestion, classification, statistics.
- `app/Core/` — infrastructure and security primitives.
- `app/Export/`, `app/Reports/` — export formats and report composition.
- `bin/` — install and admin CLI.
- `cron/` — scheduled jobs (CLI or key-protected HTTP).
- `storage/` — logs, settings cache, generated reports, temporary test site.
