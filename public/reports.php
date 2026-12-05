<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Analytics\DateRange;
use App\Analytics\Stats;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Filters;
use App\Core\View;
use App\Reports\Builder;

Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_schedule') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $frequency = (string) ($_POST['frequency'] ?? 'weekly');
        $recipients = trim((string) ($_POST['recipients'] ?? ''));
        $format = (string) ($_POST['format'] ?? 'csv');
        $reportType = (string) ($_POST['report_type'] ?? 'summary');
        $selected = $_POST['sites'] ?? [];
        $selected = is_array($selected) ? array_values(array_filter(array_map('intval', $selected))) : [];

        $emails = array_values(array_filter(array_map('trim', preg_split('/[,;]+/', $recipients) ?: [])));
        $valid = $emails !== [];
        foreach ($emails as $email) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $valid = false;
            }
        }

        if ($name === '' || !$valid || !in_array($frequency, ['daily', 'weekly', 'monthly'], true)
            || !in_array($format, ['csv', 'xlsx'], true) || !isset(Builder::TYPES[$reportType])) {
            flash('danger', 'Check the schedule name, at least one valid recipient email and the options.');
        } else {
            $id = Database::insert('scheduled_reports', [
                'name'        => mb_substr($name, 0, 120),
                'frequency'   => $frequency,
                'recipients'  => mb_substr(implode(',', $emails), 0, 500),
                'website_ids' => $selected ? implode(',', $selected) : 'all',
                'report_type' => $reportType,
                'format'      => $format,
                'is_active'   => 1,
                'created_at'  => now(),
            ]);
            Audit::log('schedule_created', 'scheduled_report', (string) $id, 'Created scheduled report ' . $name);
            flash('success', 'Scheduled report created. The cron job will email it automatically.');
        }
        redirect_to('reports.php');
    }

    if ($action === 'toggle_schedule' || $action === 'delete_schedule') {
        $id = (int) ($_POST['id'] ?? 0);
        $schedule = Database::one('SELECT * FROM scheduled_reports WHERE id = ?', [$id]);
        if ($schedule) {
            if ($action === 'delete_schedule') {
                Database::delete('scheduled_reports', 'id = ?', [$id]);
                Audit::log('schedule_deleted', 'scheduled_report', (string) $id, 'Deleted scheduled report ' . $schedule['name']);
                flash('success', 'Schedule deleted.');
            } else {
                $value = (int) !(int) $schedule['is_active'];
                Database::update('scheduled_reports', ['is_active' => $value], 'id = ?', [$id]);
                Audit::log('schedule_toggled', 'scheduled_report', (string) $id, ($value ? 'Enabled' : 'Paused') . ' schedule ' . $schedule['name']);
                flash('success', 'Schedule ' . ($value ? 'enabled' : 'paused') . '.');
            }
        }
        redirect_to('reports.php');
    }
}

$range = Filters::range();
$selectedIds = array_key_exists('sites', $_GET) ? Filters::multiSiteIds() : null;
$year = (int) date('Y', strtotime($range->endDate));

View::render('reports', [
    'active'       => 'reports',
    'pageTitle'    => 'Reports',
    'pageSubtitle' => 'Compare websites, review monthly traffic and export reports',
    'range'        => $range,
    'sites'        => Database::all('SELECT id, name FROM websites ORDER BY name'),
    'selectedIds'  => $selectedIds,
    'comparison'   => Stats::comparison($selectedIds, $range),
    'monthly'      => Stats::monthlyTraffic($selectedIds, $year),
    'yearly'       => Stats::yearlyTraffic($selectedIds),
    'year'         => $year,
    'schedules'    => Database::all('SELECT * FROM scheduled_reports ORDER BY id DESC'),
    'reportTypes'  => Builder::TYPES,
    'kpis'         => Stats::kpis($selectedIds, $range),
], 'app');
