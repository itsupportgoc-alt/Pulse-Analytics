# Deploying to Hostinger

This platform is plain PHP + MySQL, with no Node.js runtime, no Composer dependencies and no
background daemons. It is a good fit for Hostinger shared hosting.

## 0. Recommended layout

Use a dedicated subdomain, e.g. `analytics.example.com`, whose document root points at the
`public/` directory of the project. This keeps `config/`, `app/`, `storage/` and `database/`
outside the web root.

```
/home/uXXXXXXXX/
  analytics/                 <- upload the whole project here
    app/ config/ cron/ database/ storage/ public/ bin/ ...
  domains/
    analytics.example.com/
      public_html/           <- set document root to ../../analytics/public
```

If your plan does not allow changing the document root, create the subdomain with a custom
document root from hPanel (Websites → Subdomains → Document root). Hostinger supports choosing
any folder inside your home directory.

## 1. Create the database

hPanel → **Databases → MySQL Databases**:

1. Create a database, e.g. `u123456_pulse`.
2. Create a database user with a strong password and grant it all privileges on that database.
3. Note the host (almost always `localhost`), database name, user and password.

Then import the schema:

- **phpMyAdmin**: select the database → Import → choose `database/schema.sql` → Go.
- Or from SSH: `mysql -u USER -p DBNAME < database/schema.sql`.

## 2. Upload the files

1. Zip the project on your computer (exclude `.git`, `storage/logs/*`, `storage/cache/*`).
2. hPanel → **Files → File Manager** → open your home directory → upload and extract, e.g. into
   `/home/uXXXXXXXX/analytics/`.
3. Point the subdomain's document root to `/home/uXXXXXXXX/analytics/public` and enable SSL.

Permissions: directories `755`, files `644`; `storage/logs`, `storage/cache`, `storage/reports`
must be writable by PHP (usually `755` is enough on Hostinger).

## 3. Configure

Create `config/config.php` from `config/config.sample.php` and set:

```php
'app' => [
    'name'     => 'Pulse Analytics',
    'env'      => 'production',
    'debug'    => false,
    'timezone' => 'Asia/Manila',
    'url'      => 'https://analytics.example.com',
],
'db' => [
    'host' => 'localhost',
    'port' => 3306,
    'name' => 'u123456_pulse',
    'user' => 'u123456_pulse',
    'pass' => 'YOUR_DB_PASSWORD',
],
'security' => [
    'force_https' => true,
],
'tracking' => [
    'geo' => ['enabled' => true, 'provider' => 'ip-api', 'timeout' => 2],
],
'mail' => [
    'enabled' => false,       // enable after configuring a working sender
    'from'    => 'analytics@example.com',
],
```

Never commit or share this file. `config/.htaccess` denies web access as a second layer.

## 4. Create the administrator

Either use SSH (if your plan includes it):

```bash
cd ~/analytics
php bin/install.php --email=you@example.com --password='StrongPassword1' --name="Your Name"
```

or open `https://analytics.example.com/setup.php` once. The page works only while the
`admin_users` table is empty and locks itself immediately afterwards.

Sign in, then set the correct **Tracking base URL** in Settings → General if it is not detected
automatically.

## 5. HTTPS

1. hPanel → **Security → SSL** → install the free certificate for the subdomain.
2. Enable “Force HTTPS” (and `force_https` in config).
3. Verify `https://analytics.example.com/login.php` loads without warnings.
4. Keep the optional rewrite block in `public/.htaccess` commented unless you prefer HTTP→HTTPS at
   the web-server level too.

## 6. Cron jobs

hPanel → **Advanced → Cron Jobs**. Use the absolute PHP path shown in hPanel (often
`/usr/bin/php` or `/opt/alt/php82/usr/bin/php`).

| Name | Command | Schedule |
|---|---|---|
| Uptime checks | `/usr/bin/php /home/uXXXXXXXX/analytics/cron/run_uptime_checks.php` | every 5 minutes |
| Maintenance | `/usr/bin/php /home/uXXXXXXXX/analytics/cron/maintenance.php` | daily 03:15 |
| Scheduled reports | `/usr/bin/php /home/uXXXXXXXX/analytics/cron/scheduled_reports.php` | hourly |

Test by running a job manually in hPanel and confirming a JSON summary (or check
`storage/logs/app.log`). Cron output is JSON so it can be monitored.

> Without the uptime cron, the monitoring page only updates when you press “Check now”.
> Visitor analytics do **not** depend on cron.

## 7. Install the tracker on your 12 websites

For each site:

1. Dashboard → **Tracking Installation** → select the site.
2. Copy the generated snippet.
3. Paste it immediately before `</head>` on every page (or in the global header template).
4. Reload the site and confirm “Verified” appears in the dashboard.

The snippet always points at the public HTTPS URL of this dashboard; keep that domain stable.

## 8. Backups and restore

**Hostinger automatic backups** cover files and databases depending on your plan. Also take your
own:

```bash
# Database
mysqldump -u USER -p DBNAME > pulse-$(date +%F).sql

# Files
tar czf pulse-files-$(date +%F).tar.gz analytics/
```

Restore by importing the SQL file into an empty database and extracting the archive to the same
location. Keep `config/config.php` with the backup or re-create it.

A restore also restores tracking ids, so installed snippets keep working without changes.

## 9. Post-deployment checklist

- [ ] `https://` loads with a valid certificate and `force_https` is on.
- [ ] `config/`, `app/`, `storage/`, `database/` are not reachable over HTTP (test
      `/config/config.php` → 403).
- [ ] `setup.php` redirects to login (an administrator exists).
- [ ] `app.debug` is `false`; errors appear only in `storage/logs/app.log`.
- [ ] Login works; wrong passwords are throttled.
- [ ] A test page view appears in Real-Time Visitors.
- [ ] Uptime cron writes a new row and SSL days remaining is populated.
- [ ] Scheduled report cron generates a file in `storage/reports/`.
- [ ] Backups are scheduled and tested.

## 10. Troubleshooting

| Symptom | Fix |
|---|---|
| 500 on every page | Check `storage/logs/app.log`; usually DB credentials or a missing table. |
| 403 on the whole site | Document root points at the project root instead of `public/`, or directory permissions are wrong. |
| Login page loops | Session directory not writable, or `force_https` redirects while the proxy reports HTTP. Configure `trusted_proxies` or disable `force_https` temporarily. |
| Tracking returns 403 | The `Origin` header does not match the registered website domain. Register the exact origin (including `www`). |
| Tracking returns 0 page views | Snippet missing `data-site-id`, tracking disabled, or the website status is paused. |
| Uptime shows offline | Host firewall blocks requests, or the URL redirects to a login page returning 401/403. |
| Emails not sent | PHP `mail()` must be enabled by the host and `mail.enabled` set to `true`; check spam and logs. |

## 11. Scaling notes

The schema is indexed for large event volumes and retention is enforced by cron. If a site grows
beyond several million events per month:

- lower retention for events/page views,
- raise the cron frequency for maintenance,
- move to a VPS/dedicated MySQL and adjust `db.host`,
- keep the admin dashboard on the same database (single-writer ingestion is fine for shared
  hosting traffic levels).
