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
$series = Stats::timeseries($scopeIds, $range);
$sources = Stats::breakdown($scopeIds, $range, 'source', 8);
$mediums = Stats::breakdown($scopeIds, $range, 'medium', 8);
$referrers = Stats::referrers($scopeIds, $range, 12);
$search = Stats::searchEngines($scopeIds, $range, 10);
$campaigns = Stats::campaigns($scopeIds, $range, 12);
$countries = Stats::breakdown($scopeIds, $range, 'country', 10);
$landing = Stats::entryPages($scopeIds, $range, 10);

$change = static function (int|float $current, int|float $before): ?float {
    if ((float) $before === 0.0) {
        return $current > 0 ? 100.0 : null;
    }
    return round((($current - $before) / $before) * 100, 1);
};

View::render('traffic', [
    'active'       => 'traffic',
    'pageTitle'    => 'Traffic Analytics',
    'pageSubtitle' => 'Where your visitors come from',
    'range'        => $range,
    'kpis'         => $kpis,
    'prev'         => $prev,
    'change'       => $change,
    'series'       => $series,
    'sources'      => $sources,
    'mediums'      => $mediums,
    'referrers'    => $referrers,
    'search'       => $search,
    'campaigns'    => $campaigns,
    'countries'    => $countries,
    'landing'      => $landing,
], 'app');
