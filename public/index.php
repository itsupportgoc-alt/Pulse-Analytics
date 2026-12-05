<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Analytics\Stats;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Filters;
use App\Core\Settings;
use App\Core\View;

Auth::requireLogin();

$range = Filters::range();
$scopeIds = Filters::scopeIds();
$site = Filters::site();
$previous = $range->previous();

$kpis = Stats::kpis($scopeIds, $range);
$prevKpis = Stats::kpis($scopeIds, $previous);
$series = Stats::timeseries($scopeIds, $range);
$sources = Stats::breakdown($scopeIds, $range, 'source', 6);
$devices = Stats::breakdown($scopeIds, $range, 'device_type', 5);
$countries = Stats::breakdown($scopeIds, $range, 'country', 6);
$referrers = Stats::referrers($scopeIds, $range, 5);
$newReturning = Stats::newVsReturning($scopeIds, $range);
$topPages = Stats::pages($scopeIds, $range, 8);
$summaries = Stats::websiteSummaries($range);
$realtime = Stats::realtime($scopeIds, 8);
$hourly = Stats::hourlyToday($scopeIds);

$online = 0;
$offline = 0;
$unknown = 0;
foreach ($summaries as $row) {
    if ($row['status'] !== 'active') {
        continue;
    }
    if ($row['health']['class'] === 'success') {
        $online++;
    } elseif ($row['health']['class'] === 'danger') {
        $offline++;
    } else {
        $unknown++;
    }
}

$alertSql = 'SELECT a.*, w.name AS website_name FROM website_alerts a
             JOIN websites w ON w.id = a.website_id
             WHERE a.is_resolved = 0';
$alertParams = [];
if ($scopeIds !== null) {
    $alertSql .= ' AND a.website_id IN (' . implode(',', array_map('intval', $scopeIds)) . ')';
}
$alertSql .= " ORDER BY FIELD(a.severity, 'critical', 'warning', 'info'), a.triggered_at DESC LIMIT 5";
$alerts = Database::all($alertSql, $alertParams);

$change = static function (int|float $current, int|float $before): ?float {
    if ((float) $before === 0.0) {
        return $current > 0 ? 100.0 : null;
    }
    return round((($current - $before) / $before) * 100, 1);
};

$labels = array_column($series, 'label');
$visitorSeries = array_column($series, 'visitors');
$pageViewSeries = array_column($series, 'page_views');
$sessionSeries = array_column($series, 'sessions');

View::render('dashboard', [
    'active'      => 'dashboard',
    'pageTitle'   => 'Dashboard Overview',
    'pageSubtitle'=> $site ? $site['name'] . ' · ' . $range->label : 'All websites · ' . $range->label,
    'range'       => $range,
    'site'        => $site,
    'kpis'        => $kpis,
    'prevKpis'    => $prevKpis,
    'change'      => $change,
    'series'      => $series,
    'labels'      => $labels,
    'visitorSeries' => $visitorSeries,
    'pageViewSeries' => $pageViewSeries,
    'sessionSeries' => $sessionSeries,
    'sources'     => $sources,
    'devices'     => $devices,
    'countries'   => $countries,
    'referrers'   => $referrers,
    'newReturning' => $newReturning,
    'topPages'    => $topPages,
    'summaries'   => $summaries,
    'realtime'    => $realtime,
    'hourly'      => $hourly,
    'online'      => $online,
    'offline'     => $offline,
    'unknown'     => $unknown,
    'alerts'      => $alerts,
    'activeWindow'=> max(60, Settings::int('active_window') ?: 300),
], 'app');
