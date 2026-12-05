<?php
use App\Core\Csrf;
use App\Core\Filters;
use App\Core\View;
?>
<?php View::partial('filters', ['range' => \App\Analytics\DateRange::make('7d'), 'siteId' => $_GET['site'] ?? 'all', 'showRange' => false, 'sites' => $sites]); ?>

<div class="panel">
    <div class="panel-head">
        <h2>Alert inbox</h2>
        <div class="panel-actions">
            <div class="btn-group">
                <?php foreach (['open' => 'Open', 'resolved' => 'Resolved', 'all' => 'All'] as $key => $label): ?>
                    <a class="btn btn-sm <?= $status === $key ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= e(Filters::url('alerts.php', ['status' => $key, 'page' => null])) ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </div>
            <select class="form-select form-select-sm" onchange="window.location.href=this.value" style="width:auto">
                <option value="<?= e(Filters::url('alerts.php', ['severity' => null, 'page' => null])) ?>" <?= $severity === '' ? 'selected' : '' ?>>All severities</option>
                <?php foreach (['critical', 'warning', 'info'] as $level): ?>
                    <option value="<?= e(Filters::url('alerts.php', ['severity' => $level, 'page' => null])) ?>" <?= $severity === $level ? 'selected' : '' ?>><?= ucfirst($level) ?> (<?= (int) ($counts[$level] ?? 0) ?>)</option>
                <?php endforeach; ?>
            </select>
            <?php if ($status === 'open' && $counts['open'] > 0): ?>
                <form method="post" class="m-0">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="resolve_all">
                    <button class="btn btn-outline-secondary btn-sm" data-confirm="Resolve all open alerts?"><i class="fa-solid fa-check-double"></i> Resolve all</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <div class="table-wrap">
        <table class="table-modern">
            <thead><tr><th>Severity</th><th>Website</th><th>Type</th><th>Message</th><th>First seen</th><th>Last seen</th><th></th></tr></thead>
            <tbody>
            <?php if (!$alerts): ?>
                <tr><td colspan="7"><div class="table-empty"><i class="fa-solid fa-bell-slash"></i>No <?= e($status) ?> alerts. Everything looks quiet.</div></td></tr>
            <?php endif; ?>
            <?php foreach ($alerts as $alert): ?>
                <tr>
                    <td><span class="badge <?= $alert['severity'] === 'critical' ? 'danger' : ($alert['severity'] === 'warning' ? 'warning' : 'secondary') ?>"><?= e($alert['severity']) ?></span></td>
                    <td><a href="<?= e(url('website.php?id=' . (int) $alert['website_id'])) ?>"><?= e($alert['website_name']) ?></a><div class="tiny text-muted"><?= e($alert['domain']) ?></div></td>
                    <td><span class="badge primary"><?= e(str_replace('_', ' ', $alert['alert_type'])) ?></span></td>
                    <td class="small"><?= e($alert['message']) ?></td>
                    <td class="small text-muted"><?= e(format_datetime($alert['triggered_at'], 'M j, H:i')) ?></td>
                    <td class="small text-muted"><?= e(time_ago($alert['last_seen_at'])) ?></td>
                    <td class="text-end">
                        <form method="post" class="m-0">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="<?= (int) $alert['is_resolved'] ? 'reopen' : 'resolve' ?>">
                            <input type="hidden" name="id" value="<?= (int) $alert['id'] ?>">
                            <input type="hidden" name="status" value="<?= e($status) ?>">
                            <input type="hidden" name="site" value="<?= e((string) ($_GET['site'] ?? 'all')) ?>">
                            <button class="btn btn-outline-secondary btn-sm">
                                <?= (int) $alert['is_resolved'] ? 'Reopen' : 'Resolve' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php View::partial('pagination', ['page' => $page, 'pages' => $pages]); ?>
</div>

<div class="panel">
    <div class="panel-head"><h2>How alerts work</h2></div>
    <div class="panel-body small text-muted">
        <div class="row g-3">
            <div class="col-md-4"><strong>Offline &amp; server errors</strong><p class="mb-0">Created when the scheduled check gets no response or HTTP 5xx. Automatically resolved when the site responds again.</p></div>
            <div class="col-md-4"><strong>Slow responses</strong><p class="mb-0">Created above the configured threshold and resolved when performance returns to normal.</p></div>
            <div class="col-md-4"><strong>SSL &amp; tracking</strong><p class="mb-0">Warns before certificate expiry, and when a verified website stops sending tracking data for a week.</p></div>
        </div>
    </div>
</div>
