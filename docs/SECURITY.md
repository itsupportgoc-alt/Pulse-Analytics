# Security model

## Authentication and sessions

- Passwords are stored with `password_hash()` (bcrypt/PASSWORD_DEFAULT) and verified with
  `password_verify()`; hashes are upgraded automatically when the algorithm changes.
- Login failures are counted per account. After 5 failures the account locks for 15 minutes, and
  the endpoint is also rate-limited per IP (fixed window, database-backed).
- A dummy hash is verified for unknown emails so response timing does not reveal account existence.
- Sessions use `HttpOnly`, `SameSite=Lax`, `Secure` (on HTTPS), strict mode and cookie-only ids.
  The session id is regenerated on login; the CSRF token rotates at the same time.
- Inactive sessions expire after the configured lifetime (2 hours by default).
- Roles: `admin` (full) and `viewer` (read-only; destructive actions require admin).

## CSRF

Every state-changing request is a POST with a synchroniser token (`Csrf::field()` prints the
hidden input; AJAX sends `X-CSRF-Token`). Tokens are compared with `hash_equals`. A missing or
invalid token returns HTTP 419 and performs no action. Logout is POST-only.

## SQL injection

- All queries use PDO prepared statements with bound parameters.
- Table/column names used dynamically are validated against an identifier whitelist.
- Query values from GET/POST are cast or validated before use; list filters are mapped to ints.

## XSS

- Every dynamic value is escaped with `e()` (`htmlspecialchars`, ENT_QUOTES, UTF-8).
- JSON embedded in inline scripts is encoded with `JSON_HEX_TAG/AMP/APOS/QUOT`.
- A Content-Security-Policy restricts scripts/styles to self plus the vendored assets, blocks
  frames and restricts form/connect targets. `X-Content-Type-Options`, `Referrer-Policy` and
  `X-Frame-Options` are sent on admin pages.
- No user-supplied HTML is rendered; notes and titles are escaped.

## Tracking endpoint security

- `/api/collect.php` accepts only POST JSON up to 16 KB.
- Requests are rate-limited per anonymised IP (600/min) and per tracking id (6000/min).
- A tracking id only permits **writing** events for that one website. It cannot read anything.
- The payload URL host must match the registered website domain (including subdomains).
- When the browser sends an `Origin` or `Referer`, its host must match the website domain;
  mismatches return 403. CORS is open (`*`) because the endpoint is public and cookie-free, but it
  is never used as authentication.
- Payload fields are type-checked, length-limited and normalised; UTM values are stripped of tags.
- Bots and DNT requests are discarded per settings before any write.
- Duplicate event ids are ignored (unique index), preventing replay inflation.
- Raw IP addresses are never stored; only a salted hash of the (anonymised by default) address,
  used for rate limiting and de-duplication.
- `tracking_api_keys` stores hashed server-to-server keys for future ingestion integrations; it is
  not exposed by any endpoint.

## Reporting APIs

`/api/realtime-data.php` and every dashboard page require an authenticated session and return
`Cache-Control: no-store, private`. Anonymous requests are redirected to the login page rather
than receiving data. Website filters are validated against existing websites, and every query
includes the selected website ids, preserving isolation.

## Configuration and secrets

- `config/config.php` lives outside the document root; `.htaccess` files deny access to
  `config/`, `app/`, `storage/`, `database/` and `cron/` if the document root is misconfigured.
- No database credentials, session data or secrets are embedded in JavaScript or exposed to the
  tracker.
- `app.debug` must be `false` in production. Errors are written to `storage/logs/app.log`.
- The setup page disables itself once an administrator exists.

## Audit trail

Logins (success/failure), logouts, website create/update/delete, tracking changes, goal changes,
settings changes, exports, purges, uptime checks, alert resolution and account changes are stored
in `audit_logs` with user, IP, user agent and timestamp. Audit rows are read-only in the UI.

## Transport and headers

- `security.force_https` redirects every web request to HTTPS when enabled.
- HSTS is sent when the request is already HTTPS.
- `public/.htaccess` adds headers and blocks dotfiles; PHP sends headers for every page as well.

## Operational recommendations

1. Serve the dashboard on its own HTTPS subdomain, document root = `public/`.
2. Keep `config/config.php` out of backups that are shared, or encrypt backups.
3. Rotate the database password and any administrator password immediately if exposed.
4. Regenerate a website's tracking id if a snippet leaks and you want to invalidate it.
5. Keep PHP and MySQL patched; Hostinger updates PHP per plan settings.
6. Put the dashboard behind a WAF or IP allow-list if only you need access.
7. Review **Audit Logs** and **Alerts** regularly.
8. Test restores of your database backup.

## If you suspect a compromise

1. Change all administrator passwords (Settings → Administrators/My account) and the DB password.
2. Regenerate tracking ids for affected websites and update their snippets.
3. Review `audit_logs` for `login_failed`, settings and delete actions.
4. Restore from a known-good backup if data was altered.
5. Check `storage/logs/app.log` and the host access logs for unusual requests.
