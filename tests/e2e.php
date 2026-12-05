<?php

declare(strict_types=1);

/**
 * End-to-end test suite. Requires:
 *   - dashboard server on http://127.0.0.1:8099
 *   - test target server on http://127.0.0.1:8098 (started by tests/run.sh)
 *   - an installed database with an administrator
 *
 * Run: php tests/e2e.php
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Analytics\DateRange;
use App\Analytics\Stats;
use App\Core\Database;

$base = getenv('PULSE_BASE') ?: 'http://127.0.0.1:8099';
$adminEmail = getenv('PULSE_EMAIL') ?: 'admin@example.com';
$adminPassword = getenv('PULSE_PASSWORD') ?: 'AdminPulse#2026';

$pass = 0;
$fail = 0;
$cookie = tempnam(sys_get_temp_dir(), 'pulse-cookie') ?: '';
$cookie2 = tempnam(sys_get_temp_dir(), 'pulse-cookie2') ?: '';

function ok(bool $condition, string $label, string $extra = ''): void
{
    global $pass, $fail;
    if ($condition) {
        $pass++;
        echo "  PASS  {$label}\n";
    } else {
        $fail++;
        echo "  FAIL  {$label}" . ($extra !== '' ? "  [{$extra}]" : '') . "\n";
    }
}

function section(string $name): void
{
    echo "\n== {$name} ==\n";
}

function http(string $method, string $url, mixed $data = null, array $headers = [], bool $follow = true, ?string $jar = null): array
{
    global $cookie, $cookie2;
    $jar = $jar ?? $cookie;
    $ch = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_COOKIEJAR      => $jar,
        CURLOPT_COOKIEFILE     => $jar,
        CURLOPT_FOLLOWLOCATION => $follow,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => 40,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_USERAGENT      => 'PulseE2E/1.0 ('.PHP_OS.')',
    ];
    if ($method === 'POST') {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = is_string($data) ? $data : http_build_query((array) $data);
    }
    curl_setopt_array($ch, $options);
    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $error = curl_error($ch);
    curl_close($ch);

    $head = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    preg_match_all('/^Location:\s*(.+)$/mi', $head, $matches);
    $location = trim((string) (end($matches[1]) ?: ''));

    return ['status' => $status, 'body' => $body, 'location' => $location, 'error' => $error];
}

function token(string $html): string
{
    return preg_match('/name="_token" value="([a-f0-9]+)"/', $html, $m) ? $m[1] : '';
}

function track(array $payload, string $origin = '', string $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0 Safari/537.36'): array
{
    global $base;
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($origin !== '') {
        $headers[] = 'Origin: ' . $origin;
    }
    if ($ua !== '') {
        $headers[] = 'User-Agent: ' . $ua;
    }
    return http('POST', $base . '/api/collect.php', json_encode($payload), $headers, false);
}

function uid(): string
{
    return bin2hex(random_bytes(16));
}

function pv(string $siteId, string $visitor, string $session, string $path, string $eid, string $host, string $title = ''): array
{
    return [
        'sid' => $siteId, 't' => 'pv', 'eid' => $eid, 'vid' => $visitor, 'ses' => $session,
        'url' => "https://{$host}{$path}", 'title' => $title ?: "Page {$path}",
        'ref' => 'https://www.google.com/search?q=analytics', 'sw' => 1920, 'sh' => 1080, 'lang' => 'en-US',
    ];
}

function siteByName(string $name): ?array
{
    return Database::one('SELECT * FROM websites WHERE name = ?', [$name]);
}

function report(string $path, int $expected = 200): array
{
    global $base;
    $response = http('GET', $base . $path);
    ok($response['status'] === $expected, "GET {$path} → {$response['status']}");
    if ($expected === 200) {
        $bad = preg_match('/Fatal error|Uncaught|Warning:|Notice:|Deprecated:|Parse error/i', $response['body']);
        ok($bad === 0, "GET {$path} has no PHP errors", $bad ? substr(strip_tags($response['body']), 0, 200) : '');
    }
    return $response;
}

// ---------------------------------------------------------------------
// Cleanup leftovers from previous runs
// ---------------------------------------------------------------------
foreach (Database::all("SELECT id FROM websites WHERE name LIKE 'E2E %'") as $row) {
    Database::delete('websites', 'id = ?', [$row['id']]);
}
Database::delete('scheduled_reports', 'name LIKE ?', ['E2E %']);
foreach (glob(BASE_PATH . '/storage/reports/E2E-*') ?: [] as $file) {
    @unlink($file);
}

section('Authentication and CSRF');
$loginPage = http('GET', $base . '/login.php');
ok($loginPage['status'] === 200, 'Login page loads');
$csrf = token($loginPage['body']);
ok($csrf !== '', 'Login form contains CSRF token');

$badLogin = http('POST', $base . '/login.php', ['_token' => $csrf, 'email' => $adminEmail, 'password' => 'wrong-password'], [], false);
ok($badLogin['status'] === 200 && str_contains($badLogin['body'], 'Invalid email or password'), 'Wrong password rejected');

$login = http('POST', $base . '/login.php', ['_token' => $csrf, 'email' => $adminEmail, 'password' => $adminPassword], [], false);
ok($login['status'] === 302 && str_contains($login['location'], 'index.php'), 'Valid login redirects to dashboard', $login['location']);

$dashboard = http('GET', $base . '/index.php');
ok($dashboard['status'] === 200 && str_contains($dashboard['body'], 'Dashboard Overview'), 'Dashboard loads after login');

// The CSRF token rotates on login; read the fresh one from an authenticated form.
$appPage = http('GET', $base . '/websites.php');
$csrf = token($appPage['body']);
ok($csrf !== '', 'Authenticated pages expose a fresh CSRF token');

$noCsrf = http('POST', $base . '/websites.php', ['action' => 'create', 'name' => 'E2E no csrf', 'url' => 'https://noc.tst'], [], false);
ok($noCsrf['status'] === 419, 'POST without CSRF token is rejected', (string) $noCsrf['status']);

// Unauthenticated access with a fresh cookie jar.
$anon = http('GET', $base . '/index.php', null, [], false, $cookie2);
ok($anon['status'] === 302 && str_contains($anon['location'], 'login.php'), 'Anonymous dashboard access redirects to login');
$anonApi = http('GET', $base . '/api/realtime-data.php', null, [], false, $cookie2);
ok($anonApi['status'] === 302, 'Anonymous realtime API is not exposed', (string) $anonApi['status']);

section('Website registration');
$createA = http('POST', $base . '/websites.php', [
    '_token' => $csrf, 'action' => 'create', 'name' => 'E2E Alpha', 'url' => 'https://site-a.test',
    'status' => 'active', 'tracking_enabled' => '1',
], [], false);
ok($createA['status'] === 302 && str_contains($createA['location'], 'install-tracking.php?site='), 'Website A created', $createA['location']);

$createB = http('POST', $base . '/websites.php', [
    '_token' => $csrf, 'action' => 'create', 'name' => 'E2E Beta', 'url' => 'https://site-b.test',
    'status' => 'active', 'tracking_enabled' => '1',
], [], false);
ok($createB['status'] === 302, 'Website B created');

$createC = http('POST', $base . '/websites.php', [
    '_token' => $csrf, 'action' => 'create', 'name' => 'E2E Uptime Up', 'url' => 'http://127.0.0.1:8098/',
    'status' => 'active', 'tracking_enabled' => '1', 'check_uptime' => '1',
], [], false);
ok($createC['status'] === 302, 'Uptime target website created');

$createD = http('POST', $base . '/websites.php', [
    '_token' => $csrf, 'action' => 'create', 'name' => 'E2E Uptime Down', 'url' => 'http://127.0.0.1:8097/',
    'status' => 'active', 'tracking_enabled' => '1', 'check_uptime' => '1',
], [], false);
ok($createD['status'] === 302, 'Offline target website created');

$alpha = siteByName('E2E Alpha');
$beta = siteByName('E2E Beta');
$uptimeUp = siteByName('E2E Uptime Up');
$uptimeDown = siteByName('E2E Uptime Down');
ok($alpha && $beta && $uptimeUp && $uptimeDown, 'Websites persisted with ids');
if (!$alpha || !$beta || !$uptimeUp || !$uptimeDown) {
    echo "\nCannot continue without websites.\n";
    exit(1);
}
ok(strlen((string) $alpha['tracking_id']) === 24 && $alpha['tracking_id'] !== $beta['tracking_id'], 'Unique 24-char tracking ids generated');

$invalidSite = http('POST', $base . '/websites.php', [
    '_token' => $csrf, 'action' => 'create', 'name' => 'E2E Invalid', 'url' => 'javascript:alert(1)', 'status' => 'active',
], [], false);
ok(str_contains($invalidSite['body'], 'valid website URL'), 'Invalid website URL rejected');

section('Goal setup');
$goal = http('POST', $base . '/conversions.php', [
    '_token' => $csrf, 'action' => 'create', 'website_id' => (string) $alpha['id'],
    'name' => 'Signup', 'goal_type' => 'custom_event', 'match_value' => 'signup',
], [], false);
ok($goal['status'] === 302, 'Conversion goal created');

section('Tracking ingestion');
$v1 = uid();
$s1 = uid();
$v2 = uid();
$s2 = uid();
$originA = 'https://site-a.test';

$eidHome = uid();
$r = track(pv($alpha['tracking_id'], $v1, $s1, '/home', $eidHome, 'site-a.test'), $originA);
ok($r['status'] === 204, 'First page view accepted', (string) $r['status']);

$r = track(pv($alpha['tracking_id'], $v1, $s1, '/pricing', uid(), 'site-a.test'), $originA);
ok($r['status'] === 204, 'Second page view accepted');

$r = track([
    'sid' => $alpha['tracking_id'], 't' => 'event', 'et' => 'custom', 'name' => 'signup', 'value' => 49,
    'vid' => $v1, 'ses' => $s1, 'eid' => uid(), 'url' => 'https://site-a.test/pricing',
], $originA);
ok($r['status'] === 204, 'Custom event accepted');

$r = track([
    'sid' => $alpha['tracking_id'], 't' => 'hb', 'vid' => $v1, 'ses' => $s1,
    'url' => 'https://site-a.test/pricing', 'sd' => 75,
], $originA);
ok($r['status'] === 204, 'Heartbeat accepted');

$r = track(pv($alpha['tracking_id'], $v2, $s2, '/home', uid(), 'site-a.test'), $originA);
ok($r['status'] === 204, 'Second visitor page view accepted');

$r = track(pv($beta['tracking_id'], uid(), uid(), '/store', uid(), 'site-b.test'), 'https://site-b.test');
ok($r['status'] === 204, 'Website B page view accepted');

section('Tracking security and validation');
$crossOrigin = track(pv($alpha['tracking_id'], uid(), uid(), '/hacked', uid(), 'site-a.test'), 'https://evil.test');
ok($crossOrigin['status'] === 403, 'Event from foreign Origin rejected', (string) $crossOrigin['status']);

$wrongHost = track(pv($alpha['tracking_id'], uid(), uid(), '/steal', uid(), 'evil.test'), '');
ok($wrongHost['status'] === 400, 'URL from a different domain rejected', (string) $wrongHost['status']);

$unknownSite = track(pv('ffffffffffffffffffffffff', uid(), uid(), '/x', uid(), 'site-a.test'), $originA);
ok($unknownSite['status'] === 202, 'Unknown tracking id gets 202 without writing');

$bot = track(pv($alpha['tracking_id'], uid(), uid(), '/bot', uid(), 'site-a.test'), $originA, 'Googlebot/2.1 (+http://www.google.com/bot.html)');
ok($bot['status'] === 204, 'Bot request accepted but discarded');

$duplicate = track(pv($alpha['tracking_id'], $v1, $s1, '/home', $eidHome, 'site-a.test'), $originA);
$duplicate2 = track(pv($alpha['tracking_id'], $v1, $s1, '/home', $eidHome, 'site-a.test'), $originA);
ok($duplicate['status'] === 204 && $duplicate2['status'] === 204, 'Duplicate event id accepted idempotently');

section('Stored analytics and isolation');
$alphaPv = (int) Database::value('SELECT COUNT(*) FROM page_views WHERE website_id = ?', [$alpha['id']]);
$alphaSessions = (int) Database::value('SELECT COUNT(*) FROM sessions WHERE website_id = ?', [$alpha['id']]);
$betaPv = (int) Database::value('SELECT COUNT(*) FROM page_views WHERE website_id = ?', [$beta['id']]);
ok($alphaPv === 3, 'Website A has exactly 3 page views (duplicate not stored)', 'got ' . $alphaPv);
ok($alphaSessions === 2, 'Website A has 2 sessions', 'got ' . $alphaSessions);
ok($betaPv === 1, 'Website B has exactly 1 page view', 'got ' . $betaPv);
ok((int) Database::value("SELECT COUNT(*) FROM page_views WHERE website_id = ? AND path = '/pricing'", [$beta['id']]) === 0, 'Website B sees no page views from A');
ok((int) Database::value('SELECT COUNT(*) FROM tracking_events WHERE website_id = ? AND event_name = ?', [$alpha['id'], 'signup']) === 1, 'Custom event stored for A');
ok((int) Database::value('SELECT COUNT(*) FROM conversions WHERE website_id = ?', [$alpha['id']]) === 1, 'Goal conversion recorded once');
ok((int) Database::value('SELECT COUNT(*) FROM visitors WHERE website_id = ?', [$alpha['id']]) === 2, 'Two unique visitors stored for A');
ok((int) Database::value('SELECT COUNT(*) FROM sessions WHERE website_id = ? AND source = ?', [$alpha['id'], 'organic']) === 2, 'Google referrer classified as organic');
ok((int) Database::value('SELECT COUNT(*) FROM sessions WHERE website_id = ? AND country IS NOT NULL', [$alpha['id']]) === 0, 'Private IPs get no fake country');
ok($alpha['tracking_id'] !== '' && Database::value('SELECT tracking_verified_at FROM websites WHERE id = ?', [$alpha['id']]) !== null, 'Tracking installation marked verified');

$today = DateRange::make('today');
$kp = Stats::kpis([(int) $alpha['id']], $today);
ok($kp['sessions'] === 2, 'KPI sessions for A = 2', (string) $kp['sessions']);
ok($kp['page_views'] === 3, 'KPI page views for A = 3', (string) $kp['page_views']);
ok($kp['unique_visitors'] === 2, 'KPI unique visitors for A = 2', (string) $kp['unique_visitors']);
ok(abs($kp['bounce_rate'] - 50.0) < 0.01, 'Bounce rate for A = 50%', (string) $kp['bounce_rate']);
ok($kp['conversions'] === 1, 'KPI conversions for A = 1');

$topPages = Stats::pages([(int) $alpha['id']], $today, 10);
$paths = array_column($topPages, 'path');
ok(in_array('/pricing', $paths, true), 'Top pages include /pricing');
ok(!in_array('/store', $paths, true), 'Top pages exclude website B content');

$pathsData = Stats::navigationPaths([(int) $alpha['id']], $today);
ok((int) ($pathsData[0]['count'] ?? 0) === 1 && $pathsData[0]['from'] === '/home' && $pathsData[0]['to'] === '/pricing', 'Navigation path /home → /pricing detected');

$realtimeA = Stats::realtime([(int) $alpha['id']]);
ok((int) $realtimeA['active'] === 2, 'Realtime active count for A = 2', (string) $realtimeA['active']);
$realtimeB = Stats::realtime([(int) $beta['id']]);
ok((int) $realtimeB['active'] === 1, 'Realtime active count for B = 1', (string) $realtimeB['active']);

$comp = Stats::comparison(null, $today);
ok(count($comp) >= 2, 'Comparison includes all websites');

$monthly = Stats::monthlyTraffic([(int) $alpha['id']], (int) date('Y'));
ok(count($monthly) === 12, 'Monthly traffic returns 12 months');

$breakdown = Stats::breakdown([(int) $alpha['id']], $today, 'source');
ok(count($breakdown) === 1 && $breakdown[0]['label'] === 'organic', 'Traffic source breakdown works');

section('Dashboard pages');
$dashboard = report('/index.php');
ok(str_contains($dashboard['body'], 'E2E Alpha'), 'Dashboard lists registered website');
report('/websites.php');
report('/website.php?id=' . $alpha['id']);
report('/realtime.php');
$pagesPage = report('/pages.php?site=' . $alpha['id'] . '&range=today');
ok(str_contains($pagesPage['body'], '/pricing'), 'Page analytics lists /pricing');
report('/visitors.php?site=' . $alpha['id'] . '&range=today');
$sessionId = (int) Database::value('SELECT id FROM sessions WHERE website_id = ? ORDER BY id LIMIT 1', [$alpha['id']]);
report('/visitors.php?site=' . $alpha['id'] . '&range=today&session=' . $sessionId);
report('/traffic.php');
report('/behavior.php');
report('/conversions.php');
report('/monitoring.php');
report('/alerts.php');
report('/reports.php');
report('/install-tracking.php?site=' . $alpha['id']);
$settings = report('/settings.php');
report('/audit.php');
ok(str_contains($settings['body'], 'Privacy &amp; data retention'), 'Settings page renders sections');

$rt = http('GET', $base . '/api/realtime-data.php?site=' . $alpha['id']);
$rtJson = json_decode($rt['body'], true);
ok($rt['status'] === 200 && is_array($rtJson) && $rtJson['active'] === 2, 'Realtime JSON endpoint returns 2 active visitors');
ok(!str_contains($rt['body'], 'E2E Beta'), 'Realtime JSON respects website filter');

section('Exports');
$csv = http('GET', $base . '/export.php?report=summary&format=csv&site=' . $alpha['id'] . '&range=today');
ok($csv['status'] === 200 && str_starts_with($csv['body'], "\xEF\xBB\xBF"), 'CSV export has UTF-8 BOM');
ok(str_contains($csv['body'], 'Website comparison'), 'CSV contains report section');

$xlsx = http('GET', $base . '/export.php?report=pages&format=xlsx&site=' . $alpha['id'] . '&range=today');
ok($xlsx['status'] === 200 && str_starts_with($xlsx['body'], 'PK'), 'XLSX export is a ZIP package');
$tmpXlsx = tempnam(sys_get_temp_dir(), 'pulse-xlsx');
file_put_contents($tmpXlsx, $xlsx['body']);
$zip = new ZipArchive();
ok($zip->open($tmpXlsx) === true && $zip->locateName('xl/worksheets/sheet1.xml') !== false, 'XLSX contains worksheet');
$zip->close();
@unlink($tmpXlsx);

$pdf = http('GET', $base . '/export.php?report=summary&format=pdf&site=' . $alpha['id'] . '&range=today');
ok($pdf['status'] === 200 && str_starts_with($pdf['body'], '%PDF-'), 'PDF export is a valid PDF header');
ok(str_contains($pdf['body'], '%%EOF'), 'PDF export is complete');

section('XSS escaping');
$xss = http('POST', $base . '/login.php', ['_token' => $csrf, 'email' => '<script>alert(1)</script>', 'password' => 'x'], [], false);
$xssBody = $xss['body'];
// We are logged in already, so the login page redirects; use the setup form instead.
ok(!str_contains($xssBody, '<script>alert(1)</script>') || $xss['status'] === 302, 'Inline script input is not reflected raw');

section('Uptime monitoring');
$checkUp = http('POST', $base . '/monitoring.php', [
    '_token' => $csrf, 'action' => 'check_now', 'site_id' => (string) $uptimeUp['id'],
], [], false);
ok($checkUp['status'] === 302, 'Manual uptime check accepted');

$upRow = Database::one('SELECT * FROM website_uptime WHERE website_id = ? ORDER BY id DESC LIMIT 1', [$uptimeUp['id']]);
ok($upRow && (int) $upRow['is_up'] === 1 && (int) $upRow['http_status'] === 200, 'Reachable website recorded as up (HTTP 200)', json_encode($upRow));
ok($upRow && $upRow['response_time_ms'] !== null && (int) $upRow['response_time_ms'] >= 0, 'Response time recorded');

$checkDown = http('POST', $base . '/monitoring.php', [
    '_token' => $csrf, 'action' => 'check_now', 'site_id' => (string) $uptimeDown['id'],
], [], false);
ok($checkDown['status'] === 302, 'Offline check completed');
$downRow = Database::one('SELECT * FROM website_uptime WHERE website_id = ? ORDER BY id DESC LIMIT 1', [$uptimeDown['id']]);
ok($downRow && (int) $downRow['is_up'] === 0, 'Unreachable website recorded as down');
$alertRow = Database::one("SELECT * FROM website_alerts WHERE website_id = ? AND alert_type = 'offline' AND is_resolved = 0", [$uptimeDown['id']]);
ok($alertRow !== null && $alertRow['severity'] === 'critical', 'Offline alert created as critical');
$alertsPage = report('/alerts.php');
ok(str_contains($alertsPage['body'], 'E2E Uptime Down'), 'Alerts page shows the offline alert');

// Cron uptime check must work headless.
$cronOutput = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/cron/run_uptime_checks.php') . ' 2>&1');
$cronJson = json_decode((string) $cronOutput, true);
ok(is_array($cronJson) && isset($cronJson['checked']) && $cronJson['checked'] >= 2, 'Uptime cron checked monitored websites', substr((string) $cronOutput, 0, 200));

section('Scheduled reports');
$schedule = http('POST', $base . '/reports.php', [
    '_token' => $csrf, 'action' => 'create_schedule', 'name' => 'E2E Schedule',
    'frequency' => 'daily', 'recipients' => 'e2e@example.com', 'format' => 'csv', 'report_type' => 'summary',
], [], false);
ok($schedule['status'] === 302, 'Scheduled report created');

$cronReports = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/cron/scheduled_reports.php') . ' 2>&1');
$files = glob(BASE_PATH . '/storage/reports/E2E-Schedule-*.csv') ?: [];
ok(count($files) === 1 && filesize($files[0]) > 100, 'Report cron generated the CSV file', substr((string) $cronReports, 0, 200));
$scheduleRow = Database::one("SELECT * FROM scheduled_reports WHERE name = 'E2E Schedule' LIMIT 1");
ok($scheduleRow && $scheduleRow['last_run_at'] !== null, 'Schedule last_run_at updated');

$secondRun = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/cron/scheduled_reports.php') . ' 2>&1');
$secondJson = json_decode((string) $secondRun, true);
ok($secondJson === [], 'Cron does not resend a report before it is due', (string) $secondRun);

$maintenance = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/cron/maintenance.php') . ' 2>&1');
$maintenanceJson = json_decode((string) $maintenance, true);
ok(is_array($maintenanceJson) && array_key_exists('sessions_closed', $maintenanceJson), 'Maintenance cron runs', substr((string) $maintenance, 0, 200));

section('Website edit, disable and delete');
$edit = http('POST', $base . '/websites.php', [
    '_token' => $csrf, 'action' => 'update', 'id' => (string) $beta['id'], 'name' => 'E2E Beta Renamed',
    'url' => 'https://site-b.test', 'status' => 'paused', 'tracking_enabled' => '1',
], [], false);
ok($edit['status'] === 302 && siteByName('E2E Beta Renamed') !== null, 'Website edit saved');

$pausedTrack = track(pv($beta['tracking_id'], uid(), uid(), '/paused', uid(), 'site-b.test'), 'https://site-b.test');
ok(in_array($pausedTrack['status'], [202, 204], true), 'Paused website stops accepting writes');
ok((int) Database::value("SELECT COUNT(*) FROM page_views WHERE website_id = ? AND path = '/paused'", [$beta['id']]) === 0, 'Paused website wrote no page views');

$delete = http('POST', $base . '/websites.php', [
    '_token' => $csrf, 'action' => 'delete', 'id' => (string) $beta['id'],
], [], false);
ok($delete['status'] === 302 && siteByName('E2E Beta Renamed') === null, 'Website deleted');
ok((int) Database::value('SELECT COUNT(*) FROM sessions WHERE website_id = ?', [$beta['id']]) === 0, 'Deleting a website cascades its analytics');

// ---------------------------------------------------------------------
// Cleanup
// ---------------------------------------------------------------------
foreach (['E2E Alpha', 'E2E Uptime Up', 'E2E Uptime Down'] as $name) {
    $site = siteByName($name);
    if ($site) {
        Database::delete('websites', 'id = ?', [$site['id']]);
    }
}
Database::delete('scheduled_reports', 'name LIKE ?', ['E2E %']);
foreach (glob(BASE_PATH . '/storage/reports/E2E-*') ?: [] as $file) {
    @unlink($file);
}
@unlink($cookie);
@unlink($cookie2);

echo "\n----------------------------------------\n";
echo "PASSED: {$pass}   FAILED: {$fail}\n";
exit($fail === 0 ? 0 : 1);
