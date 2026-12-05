<?php

declare(strict_types=1);

/**
 * Daily maintenance:
 *  - closes stale sessions (final duration)
 *  - applies configurable data retention
 *  - cleans rate-limit buckets, geo cache, old uptime checks and reports
 *
 * Hostinger:  15 3 * * * /usr/bin/php /path/cron/maintenance.php
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Core\RateLimiter;
use App\Core\Settings;

if (PHP_SAPI !== 'cli' && !hash_equals((string) config('cron.key', ''), (string) ($_GET['key'] ?? ''))) {
    http_response_code(403);
    exit('Forbidden');
}

set_time_limit(0);
$report = [];

// Close sessions that have been idle longer than the timeout (max 2 hours).
$timeout = max(300, Settings::int('session_timeout') ?: 1800);
$closed = Database::query(
    'UPDATE sessions SET ended_at = last_activity_at,
        duration = GREATEST(duration, LEAST(86400, TIMESTAMPDIFF(SECOND, started_at, last_activity_at)))
     WHERE ended_at IS NULL AND last_activity_at < ?',
    [date('Y-m-d H:i:s', time() - $timeout)]
)->rowCount();
$report['sessions_closed'] = $closed;

$days = static fn (string $key, int $fallback): int => max(1, Settings::int($key) ?: $fallback);

$cut = static fn (int $d): string => date('Y-m-d H:i:s', time() - 86400 * $d);

$report['events_deleted'] = Database::delete('tracking_events', 'created_at < ?', [$cut($days('retention_events_days', 180))]);
$report['pageviews_deleted'] = Database::delete('page_views', 'created_at < ?', [$cut($days('retention_pageviews_days', 180))]);
$report['conversions_deleted'] = Database::delete('conversions', 'created_at < ?', [$cut($days('retention_sessions_days', 365))]);
$report['sessions_deleted'] = Database::delete('sessions', 'started_at < ?', [$cut($days('retention_sessions_days', 365))]);
$report['visitors_deleted'] = Database::delete(
    'visitors',
    'last_seen_at < ? AND id NOT IN (SELECT visitor_id FROM sessions WHERE started_at >= ?)',
    [$cut($days('retention_visitors_days', 365)), $cut($days('retention_visitors_days', 365))]
);
$report['alerts_deleted'] = Database::delete('website_alerts', 'is_resolved = 1 AND last_seen_at < ?', [$cut($days('retention_alerts_days', 180))]);
$report['audit_deleted'] = Database::delete('audit_logs', 'created_at < ?', [$cut($days('retention_audit_days', 365))]);
$report['uptime_deleted'] = Database::delete('website_uptime', 'checked_at < ?', [$cut((int) config('uptime.max_checks_keep', 60))]);
$report['geo_deleted'] = Database::delete('geo_cache', 'expires_at < ?', [now()]);
$report['rate_limits'] = RateLimiter::cleanup();

// Remove generated report files older than 90 days.
$reportsDir = BASE_PATH . '/storage/reports';
$removedFiles = 0;
if (is_dir($reportsDir)) {
    foreach (glob($reportsDir . '/*') ?: [] as $file) {
        if (is_file($file) && filemtime($file) < time() - 86400 * 90) {
            @unlink($file);
            $removedFiles++;
        }
    }
}
$report['report_files_deleted'] = $removedFiles;

if (PHP_SAPI === 'cli') {
    echo json_encode($report, JSON_PRETTY_PRINT) . PHP_EOL;
} else {
    header('Content-Type: application/json');
    echo json_encode($report, JSON_UNESCAPED_SLASHES);
}
