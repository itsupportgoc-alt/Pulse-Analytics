<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Filters;
use App\Core\View;

Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    $action = (string) ($_POST['action'] ?? '');
    $siteId = Filters::siteId();
    if ($action === 'resolve' || $action === 'reopen') {
        $id = (int) ($_POST['id'] ?? 0);
        $alert = Database::one('SELECT * FROM website_alerts WHERE id = ?', [$id]);
        if ($alert) {
            if ($action === 'resolve') {
                Database::update('website_alerts', ['is_resolved' => 1, 'resolved_at' => now()], 'id = ?', [$id]);
                Audit::log('alert_resolved', 'alert', (string) $id, 'Resolved alert: ' . $alert['alert_type']);
                flash('success', 'Alert resolved.');
            } else {
                Database::update('website_alerts', ['is_resolved' => 0, 'resolved_at' => null], 'id = ?', [$id]);
                flash('success', 'Alert reopened.');
            }
        }
    } elseif ($action === 'resolve_all') {
        $sql = 'UPDATE website_alerts SET is_resolved = 1, resolved_at = ? WHERE is_resolved = 0';
        $params = [now()];
        if ($siteId) {
            $sql .= ' AND website_id = ?';
            $params[] = $siteId;
        }
        Database::query($sql, $params);
        Audit::log('alerts_resolved_all', 'alert', '', 'Resolved all open alerts');
        flash('success', 'All open alerts were resolved.');
    }
    $query = array_filter(['site' => $_GET['site'] ?? null, 'status' => $_GET['status'] ?? null], static fn ($v) => $v !== null && $v !== '');
    redirect_to('alerts.php' . ($query ? '?' . http_build_query($query) : ''));
}

$status = $_GET['status'] ?? 'open';
if (!in_array($status, ['open', 'resolved', 'all'], true)) {
    $status = 'open';
}
$severity = $_GET['severity'] ?? '';
if (!in_array($severity, ['', 'critical', 'warning', 'info'], true)) {
    $severity = '';
}
$siteId = Filters::siteId();
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;

$where = ['1=1'];
$params = [];
if ($status === 'open') {
    $where[] = 'a.is_resolved = 0';
} elseif ($status === 'resolved') {
    $where[] = 'a.is_resolved = 1';
}
if ($severity !== '') {
    $where[] = 'a.severity = ?';
    $params[] = $severity;
}
if ($siteId) {
    $where[] = 'a.website_id = ?';
    $params[] = $siteId;
}
$whereSql = implode(' AND ', $where);

$total = (int) Database::value("SELECT COUNT(*) FROM website_alerts a WHERE $whereSql", $params);
$pages = (int) ceil($total / $perPage);
$offset = ($page - 1) * $perPage;

$alerts = Database::all(
    "SELECT a.*, w.name AS website_name, w.domain FROM website_alerts a
     JOIN websites w ON w.id = a.website_id
     WHERE $whereSql
     ORDER BY FIELD(a.severity,'critical','warning','info'), a.is_resolved ASC, a.last_seen_at DESC
     LIMIT $perPage OFFSET $offset",
    $params
);

$counts = ['open' => 0, 'critical' => 0, 'warning' => 0, 'info' => 0];
foreach (Database::all(
    'SELECT severity, COUNT(*) total FROM website_alerts WHERE is_resolved = 0 GROUP BY severity'
) as $row) {
    $counts['open'] += (int) $row['total'];
    $counts[$row['severity']] = (int) $row['total'];
}

View::render('alerts', [
    'active'   => 'alerts',
    'pageTitle'=> 'Alerts & Notifications',
    'pageSubtitle' => 'Uptime, performance, SSL and tracking problems',
    'alerts'   => $alerts,
    'status'   => $status,
    'severity' => $severity,
    'counts'   => $counts,
    'page'     => $page,
    'pages'    => $pages,
    'sites'    => Database::all('SELECT id, name FROM websites ORDER BY name'),
], 'app');
