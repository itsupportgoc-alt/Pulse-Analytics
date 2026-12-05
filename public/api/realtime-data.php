<?php

declare(strict_types=1);

require dirname(dirname(__DIR__)) . '/app/bootstrap.php';

use App\Analytics\Stats;
use App\Core\Auth;
use App\Core\Filters;
use App\Core\View;

Auth::requireLogin();

header('Cache-Control: no-store, private');
View::json(Stats::realtime(Filters::scopeIds(), 100));
