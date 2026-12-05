<?php

declare(strict_types=1);

/**
 * Uptime cron: check every active, monitored website.
 *
 * Hostinger (every 5 minutes):
 *   star-slash-5 * * * * /usr/bin/php /home/USER/domains/.../cron/run_uptime_checks.php
 * XAMPP:      C:\xampp\php\php.exe C:\path\to\cron\run_uptime_checks.php
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\RateLimiter;
use App\Monitoring\Uptime;

if (PHP_SAPI !== 'cli' && !hash_equals((string) config('cron.key', ''), (string) ($_GET['key'] ?? ''))) {
    http_response_code(403);
    exit('Forbidden');
}

set_time_limit(0);
$result = Uptime::checkAll();

if (PHP_SAPI === 'cli') {
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    header('Content-Type: application/json');
    echo json_encode($result, JSON_UNESCAPED_SLASHES);
}

RateLimiter::cleanup();
