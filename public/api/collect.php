<?php

declare(strict_types=1);

/**
 * Public tracking ingestion endpoint.
 * Accepts only write events for a valid tracking id; never exposes analytics.
 */

require dirname(dirname(__DIR__)) . '/app/bootstrap.php';

use App\Analytics\Ingest;
use App\Analytics\Sites;
use App\Core\RateLimiter;

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Max-Age: 86400');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function track_response(int $status, string $reason = ''): never
{
    http_response_code($status);
    if ($reason !== '' && $status >= 400) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'reason' => $reason]);
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    track_response(405, 'method_not_allowed');
}

$length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($length > 16384) {
    track_response(413, 'payload_too_large');
}

$raw = file_get_contents('php://input', false, null, 0, 16385);
if (!is_string($raw) || $raw === '' || strlen($raw) > 16384) {
    track_response(400, 'empty_payload');
}

$payload = json_decode($raw, true);
if (!is_array($payload)) {
    track_response(400, 'invalid_json');
}

$trackingId = strtolower(trim((string) ($payload['sid'] ?? '')));
if (!preg_match('/^[a-f0-9]{24}$/', $trackingId)) {
    track_response(400, 'invalid_site_id');
}

$site = Sites::findByTrackingId($trackingId);
if (!$site) {
    track_response(202, 'unknown_site');
}

$ip = client_ip();
if (!RateLimiter::allow('track:ip:' . ip_hash($ip), 600, 60)) {
    track_response(429, 'rate_limited');
}
if (!RateLimiter::allow('track:site:' . $trackingId, 6000, 60)) {
    track_response(429, 'rate_limited');
}

$result = Ingest::handle(
    $site,
    $payload,
    $ip,
    (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
    isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : null,
    isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : null
);

track_response($result['status'], $result['reject'] ?? '');
