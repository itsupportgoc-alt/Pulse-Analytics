<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Analytics\Stats;
use App\Core\Auth;
use App\Core\Filters;
use App\Core\View;

Auth::requireLogin();

$range = Filters::range();
$scopeIds = Filters::scopeIds();
$page = max(1, (int) ($_GET['page'] ?? 1));
$search = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($search) > 100) {
    $search = mb_substr($search, 0, 100);
}

$sessions = Stats::sessionsPage($scopeIds, $range, $page, 25, $search);
$detail = null;
if (isset($_GET['session'])) {
    $detail = Stats::sessionDetail((int) $_GET['session'], $scopeIds);
}

View::render('visitors/index', [
    'active'     => 'visitors',
    'pageTitle'  => 'Visitor Analytics',
    'pageSubtitle' => 'Every session, device and visit timeline',
    'range'      => $range,
    'sessions'   => $sessions,
    'search'     => $search,
    'detail'     => $detail,
    'browsers'   => Stats::breakdown($scopeIds, $range, 'browser', 7),
    'oses'       => Stats::breakdown($scopeIds, $range, 'os', 7),
    'devices'    => Stats::breakdown($scopeIds, $range, 'device_type', 5),
    'countries'  => Stats::breakdown($scopeIds, $range, 'country', 7),
    'languages'  => Stats::breakdown($scopeIds, $range, 'language', 6),
    'newReturning' => Stats::newVsReturning($scopeIds, $range),
    'kpis'       => Stats::kpis($scopeIds, $range),
], 'app');
