<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Analytics\DateRange;
use App\Core\Auth;
use App\Core\Database;
use App\Core\View;

Auth::requireLogin();

$range = DateRange::fromRequest($_GET);
$search = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($search) > 100) {
    $search = mb_substr($search, 0, 100);
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

$where = 'a.created_at >= ? AND a.created_at < ?';
$params = [$range->start(), $range->endExclusive()];
if ($search !== '') {
    $where .= ' AND (a.action LIKE ? OR a.description LIKE ? OR u.email LIKE ? OR a.entity_type LIKE ?)';
    $like = '%' . $search . '%';
    $params = array_merge($params, [$like, $like, $like, $like]);
}

$total = (int) Database::value("SELECT COUNT(*) FROM audit_logs a LEFT JOIN admin_users u ON u.id = a.admin_user_id WHERE $where", $params);
$pages = (int) ceil($total / $perPage);

$rows = Database::all(
    "SELECT a.*, u.name AS user_name, u.email AS user_email
     FROM audit_logs a LEFT JOIN admin_users u ON u.id = a.admin_user_id
     WHERE $where ORDER BY a.id DESC LIMIT $perPage OFFSET $offset",
    $params
);

$actions = Database::all('SELECT action, COUNT(*) total FROM audit_logs WHERE created_at >= ? GROUP BY action ORDER BY total DESC LIMIT 12', [date('Y-m-d H:i:s', time() - 86400 * 30)]);

View::render('audit', [
    'active'   => 'audit',
    'pageTitle'=> 'Audit Logs',
    'pageSubtitle' => 'Every administrative and security-relevant action',
    'range'    => $range,
    'rows'     => $rows,
    'total'    => $total,
    'page'     => $page,
    'pages'    => $pages,
    'search'   => $search,
    'actions'  => $actions,
], 'app');
