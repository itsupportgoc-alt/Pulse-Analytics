<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Settings;
use App\Core\View;

$user = Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    $action = (string) ($_POST['action'] ?? '');
    $errors = [];

    if ($action === 'save_general') {
        $name = trim((string) ($_POST['app_name'] ?? ''));
        $timezone = (string) ($_POST['app_timezone'] ?? '');
        $trackingBase = rtrim(trim((string) ($_POST['tracking_base_url'] ?? '')), '/');
        $noticeUrl = trim((string) ($_POST['privacy_notice_url'] ?? ''));
        $contact = trim((string) ($_POST['privacy_contact_email'] ?? ''));

        if ($name === '' || mb_strlen($name) > 60) {
            $errors[] = 'Application name is required (max 60 characters).';
        }
        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            $errors[] = 'Choose a valid timezone.';
        }
        if ($trackingBase !== '' && !filter_var($trackingBase, FILTER_VALIDATE_URL)) {
            $errors[] = 'Tracking base URL must be a valid URL.';
        }
        if ($noticeUrl !== '' && !filter_var($noticeUrl, FILTER_VALIDATE_URL)) {
            $errors[] = 'Privacy notice URL must be a valid URL.';
        }
        if ($contact !== '' && !filter_var($contact, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Privacy contact must be a valid email address.';
        }

        if (!$errors) {
            Settings::setMany([
                'app_name'             => $name,
                'app_timezone'         => $timezone,
                'tracking_base_url'    => $trackingBase,
                'privacy_notice_url'   => $noticeUrl,
                'privacy_contact_email'=> $contact,
            ]);
            Audit::log('settings_updated', 'settings', 'general', 'Updated general settings');
            flash('success', 'General settings saved.');
            redirect_to('settings.php');
        }
        foreach ($errors as $error) {
            flash('danger', $error);
        }
    }

    if ($action === 'save_privacy') {
        $consent = (string) ($_POST['consent_mode'] ?? 'inherit');
        $sessionTimeout = (int) ($_POST['session_timeout'] ?? 1800);
        $activeWindow = (int) ($_POST['active_window'] ?? 300);
        $retention = [];
        foreach (['events_days', 'pageviews_days', 'visitors_days', 'sessions_days', 'alerts_days', 'audit_days'] as $key) {
            $value = (int) ($_POST['retention_' . $key] ?? 0);
            if ($value < 7 || $value > 3650) {
                $errors[] = 'Retention for ' . str_replace('_', ' ', $key) . ' must be between 7 and 3650 days.';
            }
            $retention['retention_' . $key] = (string) $value;
        }
        if (!in_array($consent, ['inherit', 'required'], true)) {
            $errors[] = 'Invalid consent mode.';
        }
        if ($sessionTimeout < 300 || $sessionTimeout > 7200) {
            $errors[] = 'Session timeout must be between 5 and 120 minutes.';
        }
        if ($activeWindow < 60 || $activeWindow > 3600) {
            $errors[] = 'Active visitor window must be between 1 and 60 minutes.';
        }

        if (!$errors) {
            Settings::setMany(array_merge($retention, [
                'anonymize_ip'    => isset($_POST['anonymize_ip']) ? '1' : '0',
                'respect_dnt'     => isset($_POST['respect_dnt']) ? '1' : '0',
                'track_bots'      => isset($_POST['track_bots']) ? '1' : '0',
                'geo_enabled'     => isset($_POST['geo_enabled']) ? '1' : '0',
                'consent_mode'    => $consent,
                'session_timeout' => (string) $sessionTimeout,
                'active_window'   => (string) $activeWindow,
            ]));
            Audit::log('settings_updated', 'settings', 'privacy', 'Updated privacy and retention settings');
            flash('success', 'Privacy and retention settings saved.');
            redirect_to('settings.php');
        }
        foreach ($errors as $error) {
            flash('danger', $error);
        }
    }

    if ($action === 'save_monitoring') {
        $timeout = (int) ($_POST['uptime_timeout'] ?? 10);
        $slow = (int) ($_POST['slow_threshold_ms'] ?? 3000);
        $sslDays = (int) ($_POST['ssl_warn_days'] ?? 21);
        $alertEmail = trim((string) ($_POST['alert_email'] ?? ''));
        if ($timeout < 3 || $timeout > 60) {
            $errors[] = 'Uptime timeout must be between 3 and 60 seconds.';
        }
        if ($slow < 500 || $slow > 60000) {
            $errors[] = 'Slow threshold must be between 500 and 60000 ms.';
        }
        if ($sslDays < 1 || $sslDays > 120) {
            $errors[] = 'SSL warning must be between 1 and 120 days.';
        }
        if ($alertEmail !== '' && !filter_var($alertEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Alert email is invalid.';
        }
        if (!$errors) {
            Settings::setMany([
                'uptime_enabled'       => isset($_POST['uptime_enabled']) ? '1' : '0',
                'uptime_timeout'       => (string) $timeout,
                'slow_threshold_ms'    => (string) $slow,
                'ssl_warn_days'        => (string) $sslDays,
                'alert_email'          => $alertEmail,
                'email_alerts_enabled' => isset($_POST['email_alerts_enabled']) ? '1' : '0',
            ]);
            Audit::log('settings_updated', 'settings', 'monitoring', 'Updated monitoring settings');
            flash('success', 'Monitoring settings saved.');
            redirect_to('settings.php');
        }
        foreach ($errors as $error) {
            flash('danger', $error);
        }
    }

    if ($action === 'save_account') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');

        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = 'Name is required.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address.';
        }
        $taken = Database::value('SELECT id FROM admin_users WHERE email = ? AND id <> ?', [$email, $user['id']]);
        if ($taken) {
            $errors[] = 'That email is already used by another account.';
        }
        if ($new !== '') {
            if (strlen($new) < 10) {
                $errors[] = 'New password must be at least 10 characters.';
            }
            $fresh = Database::one('SELECT password_hash FROM admin_users WHERE id = ?', [$user['id']]);
            if (!$fresh || !password_verify($current, (string) $fresh['password_hash'])) {
                $errors[] = 'Current password is incorrect.';
            }
        }
        if (!$errors) {
            Database::update('admin_users', ['name' => $name, 'email' => $email, 'updated_at' => now()], 'id = ?', [$user['id']]);
            if ($new !== '') {
                Auth::updatePassword((int) $user['id'], $new);
                Audit::log('password_changed', 'admin_user', (string) $user['id'], 'Password changed by user');
            }
            Audit::log('account_updated', 'admin_user', (string) $user['id'], 'Updated own account profile');
            flash('success', 'Account updated.');
            redirect_to('settings.php');
        }
        foreach ($errors as $error) {
            flash('danger', $error);
        }
    }

    if ($action === 'add_admin') {
        if (!Auth::isAdmin()) {
            flash('danger', 'Administrator access required.');
            redirect_to('settings.php');
        }
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $role = ($_POST['role'] ?? 'admin') === 'viewer' ? 'viewer' : 'admin';
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) {
            flash('danger', 'Enter a name, valid email and a password of at least 10 characters.');
        } elseif (Database::value('SELECT id FROM admin_users WHERE email = ?', [$email])) {
            flash('danger', 'An account with that email already exists.');
        } else {
            $id = Database::insert('admin_users', [
                'name'          => mb_substr($name, 0, 100),
                'email'         => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role'          => $role,
                'is_active'     => 1,
                'created_at'    => now(),
            ]);
            Audit::log('admin_created', 'admin_user', (string) $id, 'Created ' . $role . ' account ' . $email);
            flash('success', 'Account created.');
        }
        redirect_to('settings.php');
    }

    if ($action === 'toggle_admin') {
        if (!Auth::isAdmin()) {
            flash('danger', 'Administrator access required.');
            redirect_to('settings.php');
        }
        $id = (int) ($_POST['id'] ?? 0);
        $target = Database::one('SELECT * FROM admin_users WHERE id = ?', [$id]);
        if ($target) {
            if ((int) $target['id'] === (int) $user['id']) {
                flash('danger', 'You cannot deactivate your own account.');
            } else {
                $value = (int) !(int) $target['is_active'];
                if (!$value && $target['role'] === 'admin') {
                    $activeAdmins = (int) Database::value("SELECT COUNT(*) FROM admin_users WHERE role = 'admin' AND is_active = 1 AND id <> ?", [$id]);
                    if ($activeAdmins === 0) {
                        flash('danger', 'At least one active administrator is required.');
                        redirect_to('settings.php');
                    }
                }
                Database::update('admin_users', ['is_active' => $value, 'updated_at' => now()], 'id = ?', [$id]);
                Audit::log('admin_toggled', 'admin_user', (string) $id, ($value ? 'Activated' : 'Deactivated') . ' account ' . $target['email']);
                flash('success', 'Account ' . ($value ? 'activated' : 'deactivated') . '.');
            }
        }
        redirect_to('settings.php');
    }

    if ($action === 'purge_site') {
        Auth::requireAdmin();
        $siteId = (int) ($_POST['website_id'] ?? 0);
        $site = Database::one('SELECT * FROM websites WHERE id = ?', [$siteId]);
        if ($site) {
            Database::delete('conversions', 'website_id = ?', [$siteId]);
            Database::delete('tracking_events', 'website_id = ?', [$siteId]);
            Database::delete('page_views', 'website_id = ?', [$siteId]);
            Database::delete('sessions', 'website_id = ?', [$siteId]);
            Database::delete('visitors', 'website_id = ?', [$siteId]);
            Database::delete('website_uptime', 'website_id = ?', [$siteId]);
            Database::delete('website_alerts', 'website_id = ?', [$siteId]);
            Database::update('websites', ['last_event_at' => null, 'tracking_verified_at' => null], 'id = ?', [$siteId]);
            Audit::log('analytics_purged', 'website', (string) $siteId, 'Deleted all analytics data for ' . $site['name']);
            flash('success', 'All analytics data for ' . $site['name'] . ' was deleted. The website and its tracking id remain.');
        }
        redirect_to('settings.php');
    }

    if ($action === 'purge_older') {
        Auth::requireAdmin();
        $days = max(1, (int) ($_POST['older_than_days'] ?? 180));
        $cut = date('Y-m-d H:i:s', time() - 86400 * $days);
        $deleted = [
            'events'    => Database::delete('tracking_events', 'created_at < ?', [$cut]),
            'page_views'=> Database::delete('page_views', 'created_at < ?', [$cut]),
            'sessions'  => Database::delete('sessions', 'started_at < ?', [$cut]),
        ];
        Audit::log('analytics_purged', 'settings', '', 'Deleted data older than ' . $days . ' days');
        flash('success', 'Deleted ' . array_sum($deleted) . ' records older than ' . $days . ' days.');
        redirect_to('settings.php');
    }
}

$admins = Database::all('SELECT id, name, email, role, is_active, last_login_at, last_login_ip, created_at FROM admin_users ORDER BY id');
$sites = Database::all('SELECT id, name FROM websites ORDER BY name');
$timezones = timezone_identifiers_list();

View::render('settings', [
    'active'    => 'settings',
    'pageTitle' => 'Settings',
    'pageSubtitle' => 'Workspace, privacy, monitoring and account configuration',
    'currentUser' => $user,
    'admins'    => $admins,
    'sites'     => $sites,
    'timezones' => $timezones,
], 'app');
