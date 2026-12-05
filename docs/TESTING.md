# Testing

## How to run

Requirements: an installed database, an administrator account, PHP 8.2, and two local ports free.

```bash
php bin/install.php --email=admin@example.com --password='AdminPulse#2026' --name="Admin"
bash tests/run.sh
```

`tests/run.sh` starts the dashboard on `127.0.0.1:8099`, a tiny uptime target on
`127.0.0.1:8098`, runs `tests/e2e.php`, then stops both servers.

Credentials can be overridden with `PULSE_EMAIL` / `PULSE_PASSWORD`. The suite cleans up every
website, goal, schedule and report file it creates; it also removes leftovers from a previous run.

## Latest result

```
PASSED: 115   FAILED: 0
```

Environment: Windows 11, PHP 8.2.12 (XAMPP), MariaDB 10.4.32, PHP built-in web server.

## What is covered

### Authentication and access control
- Login page and CSRF token issuance.
- Wrong password rejected; valid login redirects to the dashboard.
- Fresh CSRF token after login; authenticated pages render.
- POST without a CSRF token returns 419.
- Anonymous dashboard access redirects to login; anonymous realtime API returns no data.

### Website management
- Create websites (alpha, beta, uptime target, offline target) and persist unique 24-char ids.
- Reject invalid URLs (`javascript:`).
- Edit name/status; paused websites stop writing analytics.
- Delete a website and verify analytics cascade.

### Tracking ingestion (real HTTP calls to `/api/collect.php`)
- Page views, second page view, heartbeat with scroll depth, custom event with value.
- Multiple visitors, one visitor across sessions, a second website.
- Cross-origin event rejected with 403.
- Payload URL on a different domain rejected with 400.
- Unknown tracking id gets 202 and writes nothing.
- Bot user agent accepted but discarded.
- Duplicate event id sent twice: still only one page view stored.
- Referrer `https://www.google.com/...` classified as `organic`.
- Private IP gets no fabricated country.

### Data correctness and isolation
- Website A: exactly 3 page views, 2 sessions, 2 visitors, 50% bounce rate, 1 conversion.
- Website B: 1 page view and none of A's pages.
- Goal `signup` recorded exactly once.
- `Stats` KPIs, top pages, navigation path `/home → /pricing`, source breakdown, monthly (12
  months) and realtime active counts checked against stored rows.
- Realtime counts respect the website filter.

### Pages and endpoints
All 14 dashboard pages plus a single-website overview and a session timeline are fetched and
checked for HTTP 200 and absence of PHP errors/warnings:
`/index.php`, `/websites.php`, `/website.php?id=`, `/realtime.php`, `/pages.php`, `/visitors.php`,
`/visitors.php?session=`, `/traffic.php`, `/behavior.php`, `/conversions.php`, `/monitoring.php`,
`/alerts.php`, `/reports.php`, `/install-tracking.php`, `/settings.php`, `/audit.php`.
Realtime JSON is validated (active = 2, no other website's data).

### Exports
- CSV: UTF-8 BOM, report title and sections.
- XLSX: valid ZIP, worksheet present (`xl/worksheets/sheet1.xml`).
- PDF: starts with `%PDF-`, ends with `%%EOF`.

### Uptime and alerts
- Manual check against a real local HTTP server → `is_up=1`, HTTP 200, response time recorded.
- Check against a closed port → `is_up=0`, critical `offline` alert created and shown in the UI.
- Headless cron runs, reports at least 2 checked websites.
- Alert resolution logic exercised by the cron re-check.

### Scheduled reports and maintenance
- Create a schedule through the UI endpoint.
- Cron generates the CSV in `storage/reports/` and updates `last_run_at`.
- Second cron run does not resend before the next period.
- Maintenance cron returns its JSON summary and completes.

## Not covered by automation (manual checks recommended)

These could not be exercised in the local headless environment:

1. **Visual UI review** — layout, dark mode, responsive breakpoints and chart rendering in a real
   browser. The HTML is generated and pages load without errors, but pixels were not inspected.
2. **`tracker.js` in a real browser** — the test suite posts the same payloads the tracker sends,
   but JavaScript execution (cookies, SPA navigation, sendBeacon, consent gating) needs a browser
   on a real page.
3. **Real HTTPS/SSL parsing** — the SSL code uses a direct TLS handshake; it was not run against a
   production certificate here. Verify the Monitoring page shows days remaining for one HTTPS site.
4. **Email delivery** — `mail()` is disabled locally. Enable `mail.enabled` and test one scheduled
   report / alert on Hostinger.
5. **Hostinger deployment** — paths, cron binary and document-root steps are documented but were
   not executed on your hosting account.
6. **Performance at millions of rows** — indexes and retention are in place, but no load test was
   run. Monitor slow queries after launch and tune retention if needed.
7. **Geolocation network calls** — private IPs skip lookup. Country on production depends on
   `ip-api.com` reachability or Cloudflare's header.

## Re-running targeted checks

```bash
php -l path/to/file.php                          # syntax
php tests/e2e.php                                # full suite (servers already running)
php cron/run_uptime_checks.php                   # uptime + SSL
php cron/maintenance.php                         # retention
php cron/scheduled_reports.php                   # scheduled exports
```

## Security checks performed

- CSRF rejection on state-changing POST.
- Origin/domain validation on ingestion.
- Unauthenticated API access redirected.
- Invalid website URL rejected.
- Tracking id cannot be used to read analytics (no read endpoint accepts it).
- Output escaping is applied by a single helper across views; script-bearing input was not
  reflected raw in the tested form path.
