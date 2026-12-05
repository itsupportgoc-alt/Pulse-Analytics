<?php

declare(strict_types=1);

/**
 * Scheduled report cron: builds due reports, stores them in storage/reports and
 * emails them with mail() (only when mail is enabled in config).
 *
 * Hostinger:  30 6 * * * /usr/bin/php /path/cron/scheduled_reports.php
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Analytics\DateRange;
use App\Core\Database;
use App\Export\Csv;
use App\Export\Xlsx;
use App\Reports\Builder;

if (PHP_SAPI !== 'cli' && !hash_equals((string) config('cron.key', ''), (string) ($_GET['key'] ?? ''))) {
    http_response_code(403);
    exit('Forbidden');
}

set_time_limit(0);

$schedules = Database::all('SELECT * FROM scheduled_reports WHERE is_active = 1');
$results = [];

foreach ($schedules as $schedule) {
    $lastRun = $schedule['last_run_at'] ? strtotime((string) $schedule['last_run_at']) : 0;
    $nextDue = match ($schedule['frequency']) {
        'daily'   => $lastRun + 86400,
        'weekly'  => $lastRun + 604800,
        'monthly' => strtotime('+1 month', $lastRun ?: time()),
        default   => $lastRun + 604800,
    };
    if ($lastRun > 0 && $nextDue > time()) {
        continue;
    }

    $preset = match ($schedule['frequency']) {
        'daily'   => 'yesterday',
        'monthly' => '30d',
        default   => '7d',
    };
    $range = DateRange::make($preset);
    $siteIds = $schedule['website_ids'] === 'all'
        ? null
        : array_values(array_filter(array_map('intval', explode(',', (string) $schedule['website_ids']))));

    try {
        $report = Builder::build((string) $schedule['report_type'], $siteIds, $range);
        $contents = $schedule['format'] === 'xlsx' ? Xlsx::build($report) : Csv::build($report);
        $extension = $schedule['format'] === 'xlsx' ? 'xlsx' : 'csv';

        $dir = BASE_PATH . '/storage/reports';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $safeName = preg_replace('/[^a-z0-9\-_]+/i', '-', (string) $schedule['name']) ?: 'report';
        $file = $dir . '/' . $safeName . '-' . date('Y-m-d-His') . '.' . $extension;
        file_put_contents($file, $contents);

        $emailed = false;
        if ((bool) config('mail.enabled', false)) {
            $subject = config('app.name', 'Pulse Analytics') . ' — ' . $schedule['name'] . ' (' . $range->label . ')';
            $emailed = self_send_report((string) $schedule['recipients'], $subject, $report, $contents, $extension);
        }

        Database::update('scheduled_reports', ['last_run_at' => now()], 'id = ?', [$schedule['id']]);
        $results[] = ['schedule' => $schedule['name'], 'file' => basename($file), 'emailed' => $emailed, 'ok' => true];
    } catch (Throwable $e) {
        log_exception($e);
        $results[] = ['schedule' => $schedule['name'], 'ok' => false, 'error' => $e->getMessage()];
    }
}

if (PHP_SAPI === 'cli') {
    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    header('Content-Type: application/json');
    echo json_encode($results, JSON_UNESCAPED_SLASHES);
}

/** @param array<string,mixed> $report */
function self_send_report(string $recipients, string $subject, array $report, string $contents, string $extension): bool
{
    $list = array_values(array_filter(array_map('trim', preg_split('/[,;]+/', $recipients) ?: []), static fn ($email) => (bool) filter_var($email, FILTER_VALIDATE_EMAIL)));
    if (!$list) {
        return false;
    }
    $boundary = '=_pulse_' . bin2hex(random_bytes(8));
    $safeSubject = preg_replace('/[\r\n]+/', ' ', $subject) ?? 'Analytics report';

    $text = $report['title'] . "\n" . $report['subtitle'] . "\n\n";
    foreach ($report['kpis'] as $kpi) {
        $text .= $kpi['label'] . ': ' . $kpi['value'] . "\n";
    }
    $text .= "\nThe full report is attached.\n";

    $body = "--$boundary\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n" . $text . "\r\n";
    $body .= "--$boundary\r\nContent-Type: " . ($extension === 'xlsx'
        ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        : 'text/csv') . "\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"report.$extension\"\r\n\r\n";
    $body .= chunk_split(base64_encode($contents)) . "\r\n--$boundary--";

    $headers = 'From: ' . (string) config('mail.from', 'analytics@localhost') . "\r\n"
        . 'MIME-Version: 1.0' . "\r\n"
        . 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';

    return @mail(implode(',', $list), $safeSubject, $body, $headers);
}
