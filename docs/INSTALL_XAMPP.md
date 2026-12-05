# Installing on Windows with XAMPP

## 1. Prerequisites

- **XAMPP with PHP 8.2 or newer** (8.2 is what this project was built and tested on).
- Apache and MySQL started from the XAMPP Control Panel.
- Required PHP extensions (enabled by default in XAMPP): `pdo_mysql`, `curl`, `openssl`,
  `mbstring`, `zip`, `json`, `gd` (optional).

Check from a terminal:

```bash
php -v
php -m | findstr /i "pdo_mysql curl openssl mbstring zip"
```

## 2. Place the project

Copy the project to `C:\xampp\htdocs\pulse`.

You can serve it either way:

**A. PHP built-in server (fastest for development)**

```bash
cd C:\xampp\htdocs\pulse
php -S 127.0.0.1:8099 -t public
```

Open http://127.0.0.1:8099.

**B. Apache with a virtual host (closer to production)**

Edit `C:\xampp\apache\conf\extra\httpd-vhosts.conf`:

```apache
<VirtualHost *:80>
    ServerName pulse.local
    DocumentRoot "C:/xampp/htdocs/pulse/public"
    <Directory "C:/xampp/htdocs/pulse/public">
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog "logs/pulse-error.log"
    CustomLog "logs/pulse-access.log" combined
</VirtualHost>
```

Add `127.0.0.1 pulse.local` to `C:\Windows\System32\drivers\etc\hosts`, restart Apache and open
http://pulse.local.

> The document root **must** point at `public/`. Pointing it at the project root would expose
> `config/config.php`.

## 3. Create the database

Open http://localhost/phpmyadmin and create a database named `pulse_analytics` with
`utf8mb4_unicode_ci`, **or** let the installer create it:

```bash
php bin/install.php --email=you@example.com --password='StrongPassword1' --name="Your Name"
```

The installer:

1. reads `config/config.php`,
2. creates the database if needed,
3. imports `database/schema.sql`,
4. creates the first administrator (only if none exists).

`--fresh` drops the database first (destructive, development only).

## 4. Configure

```bash
copy config\config.sample.php config\config.php
```

Edit `config/config.php`:

```php
'db' => [
    'host' => '127.0.0.1',
    'port' => 3306,
    'name' => 'pulse_analytics',
    'user' => 'root',
    'pass' => '',          // default XAMPP root password is empty
],
'app' => [
    'env'   => 'local',
    'debug' => true,       // set to false before sharing the URL
    'url'   => 'http://127.0.0.1:8099',
],
'security' => [
    'force_https' => false, // XAMPP is usually HTTP; enable behind HTTPS
],
```

If you use Apache at `http://pulse.local`, set `app.url` to that origin so generated tracking
snippets are correct (or leave it empty in Settings → Tracking base URL to auto-detect).

## 5. First sign in

- If you ran `bin/install.php`, sign in with the email/password you supplied.
- Otherwise open `http://127.0.0.1:8099/setup.php` and create the administrator.
  The setup page disables itself once an account exists.

Add a website under **All Websites → Add website**, then copy the snippet from
**Tracking Installation**.

## 6. Cron jobs on Windows

Uptime checks and retention are driven by `cron/`. Use **Task Scheduler**:

| Task | Program | Arguments | Schedule |
|---|---|---|---|
| Uptime | `C:\xampp\php\php.exe` | `C:\xampp\htdocs\pulse\cron\run_uptime_checks.php` | every 5 minutes |
| Maintenance | `C:\xampp\php\php.exe` | `C:\xampp\htdocs\pulse\cron\maintenance.php` | daily 03:15 |
| Reports | `C:\xampp\php\php.exe` | `C:\xampp\htdocs\pulse\cron\scheduled_reports.php` | hourly |

Run them manually from a terminal to confirm:

```bash
C:\xampp\php\php.exe C:\xampp\htdocs\pulse\cron\run_uptime_checks.php
```

Each job prints JSON to stdout and logs exceptions to `storage/logs/app.log`.

## 7. Testing the tracking script locally

1. Register a website whose URL is `http://127.0.0.1:8099` (domain `127.0.0.1`).
2. Put a test page in `public/test.html`:

```html
<!doctype html>
<html><head><title>Tracker test</title>
<script defer src="/tracker.js" data-site-id="PASTE_TRACKING_ID"></script>
</head><body><h1>Tracker test</h1>
<a href="/test.html?page=2">Second page view</a>
<button onclick="pulseEvent('test_click', {source:'demo'})">Custom event</button>
</body></html>
```

3. Open http://127.0.0.1:8099/test.html, then check **Real-Time Visitors**.
4. Delete `test.html` when finished.

## 8. Troubleshooting

| Symptom | Fix |
|---|---|
| “Configuration missing” | Copy `config/config.sample.php` to `config/config.php`. |
| “Database connection failed” | Start MySQL; verify host/port/user/password/name. |
| 404 on every page | Document root is wrong; it must be the `public/` folder. |
| Blank page / 500 | Set `app.debug = true` temporarily and read `storage/logs/app.log`. |
| Tracking receives nothing | Website status must be `active`, tracking enabled, and the tracking URL must be reachable from the tracked site. |
| Snippets show `http://127.0.0.1` | Set the public URL in Settings → General → Tracking base URL. |
| Permission errors on `storage/` | Ensure the web server user can write to `storage/logs`, `storage/cache`, `storage/reports`. |
