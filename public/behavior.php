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
$previous = $range->previous();
$kpis = Stats::kpis($scopeIds, $range);
$prev = Stats::kpis($scopeIds, $previous);

$change = static function (int|float $current, int|float $before): ?float {
    if ((float) $before === 0.0) {
        return $current > 0 ? 100.0 : null;
    }
    return round((($current - $before) / $before) * 100, 1);
};

View::render('behavior', [
    'active'       => 'behavior',
    'pageTitle'    => 'User Behavior',
    'pageSubtitle' => 'Navigation paths, engagement depth and events',
    'range'        => $range,
    'kpis'         => $kpis,
    'prev'         => $prev,
    'change'       => $change,
    'paths'        => Stats::navigationPaths($scopeIds, $range, 12),
    'scroll'       => Stats::scrollDepth($scopeIds, $range),
    'events'       => Stats::customEvents($scopeIds, $range, 15),
    'entry'        => Stats::entryPages($scopeIds, $range, 8),
    'exit'         => Stats::exitPages($scopeIds, $range, 8),
    'weekday'      => Stats::weekdayActivity($scopeIds, $range),
], 'app');
