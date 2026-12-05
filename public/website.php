<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Analytics\Sites;
use App\Analytics\Stats;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Filters;
use App\Core\View;

Auth::requireLogin();

$id = (int) ($_GET['id'] ?? 0);
$site = $id > 0 ? Sites::find($id) : null;
if (!$site) {
    flash('danger', 'Website not found.');
    redirect_to('websites.php');
}

$range = Filters::range();
$scope = [$id];
$previous = $range->previous();

$kpis = Stats::kpis($scope, $range);
$prev = Stats::kpis($scope, $previous);
$series = Stats::timeseries($scope, $range);
$sources = Stats::breakdown($scope, $range, 'source', 6);
$devices = Stats::breakdown($scope, $range, 'device_type', 5);
$browsers = Stats::breakdown($scope, $range, 'browser', 6);
$countries = Stats::breakdown($scope, $range, 'country', 6);
$topPages = Stats::pages($scope, $range, 10);
$landing = Stats::entryPages($scope, $range, 6);
$referrers = Stats::referrers($scope, $range, 8);
$sessions = Stats::sessionsPage($scope, $range, 1, 12);
$realtime = Stats::realtime($scope, 5);

$latestCheck = Database::one('SELECT * FROM website_uptime WHERE website_id = ? ORDER BY id DESC LIMIT 1', [$id]);
$uptime = Database::one(
    'SELECT COUNT(*) AS checks, SUM(is_up) AS up_checks, AVG(response_time_ms) AS avg_response
     FROM website_uptime WHERE website_id = ? AND checked_at >= ?',
    [$id, date('Y-m-d H:i:s', time() - 86400 * 30)]
);
$uptimePct = $uptime && (int) $uptime['checks'] > 0 ? round((int) $uptime['up_checks'] / (int) $uptime['checks'] * 100, 2) : null;
$openAlerts = (int) Database::value('SELECT COUNT(*) FROM website_alerts WHERE website_id = ? AND is_resolved = 0', [$id]);
$goals = (int) Database::value('SELECT COUNT(*) FROM analytics_goals WHERE website_id = ? AND is_active = 1', [$id]);

$change = static function (int|float $current, int|float $before): ?float {
    if ((float) $before === 0.0) {
        return $current > 0 ? 100.0 : null;
    }
    return round((($current - $before) / $before) * 100, 1);
};

View::render('website', [
    'active'      => 'websites',
    'pageTitle'   => $site['name'],
    'pageSubtitle'=> $site['domain'] . ' · ' . $range->label,
    'site'        => $site,
    'range'       => $range,
    'kpis'        => $kpis,
    'prev'        => $prev,
    'change'      => $change,
    'series'      => $series,
    'sources'     => $sources,
    'devices'     => $devices,
    'browsers'    => $browsers,
    'countries'   => $countries,
    'topPages'    => $topPages,
    'landing'     => $landing,
    'referrers'   => $referrers,
    'sessions'    => $sessions,
    'realtime'    => $realtime,
    'latestCheck' => $latestCheck,
    'uptimePct'   => $uptimePct,
    'uptime'      => $uptime,
    'openAlerts'  => $openAlerts,
    'goals'       => $goals,
    'snippet'     => Sites::snippet($site),
], 'app');
