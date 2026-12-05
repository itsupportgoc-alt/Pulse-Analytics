<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Filters;
use App\Core\View;

Auth::requireLogin();

$siteId = Filters::siteId();
$sites = Database::all('SELECT id, name FROM websites ORDER BY name');

View::render('realtime/index', [
    'active'       => 'realtime',
    'pageTitle'    => 'Real-Time Visitors',
    'pageSubtitle' => 'Live sessions from actual tracking events',
    'sites'        => $sites,
    'siteId'       => $siteId ?? 'all',
    'pageScripts'  => ['realtime.js'],
], 'app');
