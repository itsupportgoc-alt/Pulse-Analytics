<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Filters;
use App\Core\View;
use App\Monitoring\Uptime;

Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    if (($_POST['action'] ?? '') === 'check_now') {
        $siteId = (int) ($_POST['site_id'] ?? 0);
        set_time_limit(180);
        if ($siteId > 0) {
            $site = Database::one('SELECT * FROM websites WHERE id = ?', [$siteId]);
            if ($site) {
                $check = Uptime::check($site);
                Audit::log('uptime_check', 'website', (string) $siteId, 'Manual uptime check: ' . ((int) $check['is_up'] ? 'up' : 'down'));
                flash((int) $check['is_up'] ? 'success' : 'danger', $site['name'] . ' checked: ' . ((int) $check['is_up'] ? 'online' : 'offline') . ' (HTTP ' . ($check['http_status'] ?: '—') . ', ' . (int) $check['response_time_ms'] . ' ms).');
            }
        } else {
            $result = Uptime::checkAll();
            Audit::log('uptime_check_all', 'website', '', 'Manual uptime check of all websites');
            $up = count(array_filter($result['results'] ?? [], static fn ($r) => !empty($r['up'])));
            flash('success', 'Checked ' . (int) ($result['checked'] ?? 0) . ' websites: ' . $up . ' online.');
        }
        redirect_to('monitoring.php' . ($siteId > 0 ? '?site=' . $siteId : ''));
    }
}

$siteId = Filters::siteId();
$sites = Database::all('SELECT * FROM websites ORDER BY name');

$latest = [];
foreach (Database::all(
    'SELECT u.* FROM website_uptime u JOIN (SELECT website_id, MAX(id) AS id FROM website_uptime GROUP BY website_id) t ON t.id = u.id'
) as $row) {
    $latest[(int) $row['website_id']] = $row;
}

$uptime30 = [];
$uptime7 = [];
$avgResponse = [];
foreach (Database::all(
    'SELECT website_id, COUNT(*) checks, SUM(is_up) up_checks, AVG(response_time_ms) avg_ms
     FROM website_uptime WHERE checked_at >= ? GROUP BY website_id',
    [date('Y-m-d H:i:s', time() - 86400 * 30)]
) as $row) {
    $uptime30[(int) $row['website_id']] = (int) $row['checks'] > 0 ? round((int) $row['up_checks'] / (int) $row['checks'] * 100, 2) : null;
    $avgResponse[(int) $row['website_id']] = $row['avg_ms'] !== null ? (int) round((float) $row['avg_ms']) : null;
}
foreach (Database::all(
    'SELECT website_id, COUNT(*) checks, SUM(is_up) up_checks FROM website_uptime
     WHERE checked_at >= ? GROUP BY website_id',
    [date('Y-m-d H:i:s', time() - 86400 * 7)]
) as $row) {
    $uptime7[(int) $row['website_id']] = (int) $row['checks'] > 0 ? round((int) $row['up_checks'] / (int) $row['checks'] * 100, 2) : null;
}

$openAlerts = [];
foreach (Database::all("SELECT website_id, COUNT(*) AS total FROM website_alerts WHERE is_resolved = 0 GROUP BY website_id") as $row) {
    $openAlerts[(int) $row['website_id']] = (int) $row['total'];
}

$rows = [];
foreach ($sites as $site) {
    $id = (int) $site['id'];
    $site['latest_check'] = $latest[$id] ?? null;
    $site['uptime_30'] = $uptime30[$id] ?? null;
    $site['uptime_7'] = $uptime7[$id] ?? null;
    $site['avg_response'] = $avgResponse[$id] ?? null;
    $site['open_alerts'] = $openAlerts[$id] ?? 0;
    $rows[] = $site;
}

$selected = $siteId ? Database::one('SELECT * FROM websites WHERE id = ?', [$siteId]) : null;
$history = $selected ? Uptime::history((int) $selected['id'], 50) : [];
$lastFailure = $selected ? Database::one(
    'SELECT * FROM website_uptime WHERE website_id = ? AND is_up = 0 ORDER BY id DESC LIMIT 1',
    [(int) $selected['id']]
) : null;

$sslSoon = 0;
foreach ($rows as $row) {
    if ($row['latest_check'] && $row['latest_check']['ssl_days_left'] !== null && (int) $row['latest_check']['ssl_days_left'] <= 30) {
        $sslSoon++;
    }
}
$online = 0;
$offline = 0;
foreach ($rows as $row) {
    if ($row['status'] !== 'active') {
        continue;
    }
    if ($row['latest_check'] && (int) $row['latest_check']['is_up']) {
        $online++;
    } elseif ($row['latest_check']) {
        $offline++;
    }
}

View::render('monitoring', [
    'active'   => 'monitoring',
    'pageTitle'=> 'Website Monitoring',
    'pageSubtitle' => 'Independent uptime, response time and SSL checks',
    'rows'     => $rows,
    'sites'    => $sites,
    'selected' => $selected,
    'history'  => array_reverse($history),
    'lastFailure' => $lastFailure,
    'online'   => $online,
    'offline'  => $offline,
    'sslSoon'  => $sslSoon,
    'uptimeEnabled' => \App\Core\Settings::bool('uptime_enabled'),
], 'app');
