<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Analytics\Stats;
use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Filters;
use App\Core\View;

Auth::requireLogin();

$errors = [];
$editing = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create' || $action === 'update') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $url = trim((string) ($_POST['url'] ?? ''));
        $domain = normalize_domain($url);
        $status = in_array($_POST['status'] ?? '', ['active', 'paused', 'archived'], true) ? $_POST['status'] : 'active';
        $trackingEnabled = isset($_POST['tracking_enabled']) ? 1 : 0;
        $checkUptime = isset($_POST['check_uptime']) ? 1 : 0;
        $alertEmail = trim((string) ($_POST['alert_email'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($name === '' || mb_strlen($name) > 150) {
            $errors[] = 'Website name is required (max 150 characters).';
        }
        if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array((string) parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            $errors[] = 'Enter a valid website URL including http:// or https://.';
        }
        if ($domain === '') {
            $errors[] = 'Could not determine the domain from the URL.';
        }
        if ($alertEmail !== '' && !filter_var($alertEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Alert email is not a valid address.';
        }

        if (!$errors) {
            if ($action === 'create') {
                $id = Database::insert('websites', [
                    'name'               => $name,
                    'url'                => $url,
                    'domain'             => $domain,
                    'tracking_id'        => new_tracking_id(),
                    'status'             => $status,
                    'tracking_enabled'   => $trackingEnabled,
                    'check_uptime'       => $checkUptime,
                    'alert_email'        => $alertEmail ?: null,
                    'notes'              => $notes ?: null,
                    'created_at'         => now(),
                ]);
                Audit::log('website_created', 'website', (string) $id, 'Added website ' . $name . ' (' . $domain . ')');
                flash('success', 'Website added. Install the tracking snippet to start collecting data.');
                redirect_to('install-tracking.php?site=' . $id);
            }

            $id = (int) ($_POST['id'] ?? 0);
            $site = Database::one('SELECT * FROM websites WHERE id = ?', [$id]);
            if (!$site) {
                flash('danger', 'Website not found.');
                redirect_to('websites.php');
            }
            $newTrackingId = (string) $site['tracking_id'];
            if (!empty($_POST['regenerate_tracking'])) {
                if (!Auth::isAdmin()) {
                    flash('danger', 'Only administrators can regenerate tracking ids.');
                    redirect_to('websites.php?edit=' . $id);
                }
                $newTrackingId = new_tracking_id();
            }
            Database::update('websites', [
                'name'             => $name,
                'url'              => $url,
                'domain'           => $domain,
                'tracking_id'      => $newTrackingId,
                'status'           => $status,
                'tracking_enabled' => $trackingEnabled,
                'check_uptime'     => $checkUptime,
                'alert_email'      => $alertEmail ?: null,
                'notes'            => $notes ?: null,
                'updated_at'       => now(),
            ], 'id = ?', [$id]);
            Audit::log('website_updated', 'website', (string) $id, 'Updated website ' . $name . ($newTrackingId !== $site['tracking_id'] ? ' (tracking id regenerated)' : ''));
            flash('success', 'Website updated.');
            redirect_to('websites.php');
        }
        $editing = [
            'id' => (int) ($_POST['id'] ?? 0), 'name' => $name, 'url' => $url, 'status' => $status,
            'tracking_enabled' => $trackingEnabled, 'check_uptime' => $checkUptime,
            'alert_email' => $alertEmail, 'notes' => $notes, 'tracking_id' => '',
        ];
    } elseif ($action === 'delete') {
        Auth::requireAdmin();
        $id = (int) ($_POST['id'] ?? 0);
        $site = Database::one('SELECT * FROM websites WHERE id = ?', [$id]);
        if ($site) {
            Database::delete('websites', 'id = ?', [$id]);
            Audit::log('website_deleted', 'website', (string) $id, 'Deleted website ' . $site['name'] . ' and all of its analytics data');
            flash('success', 'Website and all of its analytics data were deleted.');
        }
        redirect_to('websites.php');
    } elseif ($action === 'toggle_tracking' || $action === 'toggle_status') {
        $id = (int) ($_POST['id'] ?? 0);
        $site = Database::one('SELECT * FROM websites WHERE id = ?', [$id]);
        if ($site) {
            if ($action === 'toggle_tracking') {
                $value = (int) !(int) $site['tracking_enabled'];
                Database::update('websites', ['tracking_enabled' => $value, 'updated_at' => now()], 'id = ?', [$id]);
                Audit::log('tracking_toggled', 'website', (string) $id, ($value ? 'Enabled' : 'Disabled') . ' tracking for ' . $site['name']);
                flash('success', 'Tracking ' . ($value ? 'enabled' : 'disabled') . ' for ' . $site['name'] . '.');
            } else {
                $value = $site['status'] === 'active' ? 'paused' : 'active';
                Database::update('websites', ['status' => $value, 'updated_at' => now()], 'id = ?', [$id]);
                Audit::log('website_status', 'website', (string) $id, 'Set status to ' . $value . ' for ' . $site['name']);
                flash('success', $site['name'] . ' is now ' . $value . '.');
            }
        }
        redirect_to('websites.php');
    }
}

if (isset($_GET['edit'])) {
    $editing = Database::one('SELECT * FROM websites WHERE id = ?', [(int) $_GET['edit']]);
    if (!$editing) {
        flash('danger', 'Website not found.');
        redirect_to('websites.php');
    }
}
$showForm = $editing !== null || isset($_GET['new']);

$range = Filters::range();
$summaries = Stats::websiteSummaries($range);
$totals = Stats::websiteTotals();

$online = 0;
$offline = 0;
$unknown = 0;
foreach ($summaries as $row) {
    if ($row['status'] !== 'active') {
        continue;
    }
    if ($row['health']['class'] === 'success') {
        $online++;
    } elseif ($row['health']['class'] === 'danger') {
        $offline++;
    } else {
        $unknown++;
    }
}

$GLOBALS['pageTitle'] = 'All Websites';
$GLOBALS['pageSubtitle'] = 'Central register of every monitored property';
$active = 'websites';
View::render('websites/index', [
    'active'    => 'websites',
    'pageTitle' => 'All Websites',
    'pageSubtitle' => 'Central register of every monitored property',
    'summaries' => $summaries,
    'totals'    => $totals,
    'online'    => $online,
    'offline'   => $offline,
    'unknown'   => $unknown,
    'range'     => $range,
    'editing'   => $editing,
    'showForm'  => $showForm,
    'errors'    => $errors,
]);
