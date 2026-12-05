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
$sort = ($_GET['sort'] ?? 'top') === 'least' ? 'least' : 'top';
$search = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($search) > 120) {
    $search = mb_substr($search, 0, 120);
}

$result = Stats::pages($scopeIds, $range, 100, 0, $sort === 'least', true, $search);

View::render('pages', [
    'active'    => 'pages',
    'pageTitle' => 'Page Analytics',
    'pageSubtitle' => 'Most and least visited pages, landing pages and exits',
    'range'     => $range,
    'pagesData' => $result,
    'sort'      => $sort,
    'search'    => $search,
    'landing'   => Stats::entryPages($scopeIds, $range, 10),
    'exits'     => Stats::exitPages($scopeIds, $range, 10),
    'landingPages' => Stats::landingPages($scopeIds, $range, 10),
    'kpis'      => Stats::kpis($scopeIds, $range),
], 'app');
