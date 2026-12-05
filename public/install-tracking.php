<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Analytics\Sites;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Filters;
use App\Core\View;

Auth::requireLogin();

$sites = Database::all('SELECT * FROM websites ORDER BY name');
$site = null;
$requested = Filters::siteId();
if ($requested) {
    $site = Sites::find($requested);
}
if (!$site && $sites) {
    $site = $sites[0];
}

$base = Sites::trackerBaseUrl();
$snippet = $site ? Sites::snippet($site) : '';
$consentSnippet = $site
    ? '<script defer src="' . e($base) . '/tracker.js" data-site-id="' . e((string) $site['tracking_id']) . '" data-consent="required"></script>'
    : '';
$eventSnippet = "// Fire after any meaningful action (signup, add-to-cart, form success)\nwindow.pulseEvent('signup_completed', { plan: 'pro' }, 49.00);";
$testCommand = $site ? "curl -X POST '" . $base . "/api/collect.php' \\\n  -H 'Content-Type: application/json' \\\n  -d '{\"sid\":\"" . $site['tracking_id'] . "\",\"t\":\"pv\",\"eid\":\"" . bin2hex(random_bytes(16)) . "\",\"vid\":\"" . bin2hex(random_bytes(16)) . "\",\"ses\":\"" . bin2hex(random_bytes(16)) . "\",\"url\":\"" . rtrim((string) $site['url'], '/') . "/pulse-verification\",\"title\":\"Tracking test\"}'" : '';

View::render('tracking/install', [
    'active'         => 'install',
    'pageTitle'      => 'Tracking Installation',
    'pageSubtitle'   => 'Copy one snippet into each website to start collecting data',
    'sites'          => $sites,
    'site'           => $site,
    'snippet'        => $snippet,
    'consentSnippet' => $consentSnippet,
    'eventSnippet'   => $eventSnippet,
    'testCommand'    => $testCommand,
    'base'           => $base,
], 'app');
