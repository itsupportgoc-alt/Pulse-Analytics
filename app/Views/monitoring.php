<?php
use App\Core\Csrf;
use App\Core\Filters;
use App\Core\Settings;
use App\Core\View;

$labels = [];
$responseSeries = [];
$upSeries = [];
foreach ($history as $check) {
    $labels[] = date('M j H:i', strtotime($check['checked_at']));
    $responseSeries[] = $check['response_time_ms'] !== null ? (int) $check['response_time_ms'] : 0;
    $upSeries[] = (int) $check['is_up'];
}
?>
<?php View::partial('filters', ['range' => \App\Analytics\DateRange::make('7d'), 'siteId' => $_GET['site'] ?? 'all', 'showRange' => false, 'sites' => $sites]); ?>

<?php if (!$uptimeEnabled): ?>
    <div class="alert alert-warning"><i class="fa-solid fa-triangle-exclamation"></i> Uptime monitoring is disabled in Settings. Enable it to start scheduled checks.</div>
<?php endif; ?>

<div class="kpi-grid">
    <div class="kpi-card accent">
        <div class="kpi-top"><span class="kpi-label">Websites online</span><span class="kpi-icon"><i class="fa-solid fa-circle-check"></i></span></div>
        <div class="kpi-value"><?= (int) $online ?></div>
        <div class="kpi-foot">latest check succeeded</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Websites offline</span><span class="kpi-icon"><i class="fa-solid fa-circle-xmark"></i></span></div>
        <div class="kpi-value"><?= (int) $offline ?></div>
        <div class="kpi-foot">latest check failed</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">SSL expiring ≤ 30 days</span><span class="kpi-icon"><i class="fa-solid fa-lock"></i></span></div>
        <div class="kpi-value"><?= (int) $sslSoon ?></div>
        <div class="kpi-foot">warn threshold <?= (int) Settings::int('ssl_warn_days') ?> days</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Slow threshold</span><span class="kpi-icon"><i class="fa-solid fa-gauge-high"></i></span></div>
        <div class="kpi-value" style="font-size:20px"><?= (int) Settings::int('slow_threshold_ms') ?> ms</div>
        <div class="kpi-foot">alerts above this response time</div>
    </div>
</div>

<?php if ($selected): ?>
    <div class="panel">
        <div class="panel-head">
            <h2><?= e($selected['name']) ?> — check history</h2>
            <span class="panel-sub"><?= e($selected['url']) ?></span>
            <div class="panel-actions">
                <form method="post" class="m-0">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="check_now">
                    <input type="hidden" name="site_id" value="<?= (int) $selected['id'] ?>">
                    <button class="btn btn-primary btn-sm" data-once><i class="fa-solid fa-rotate"></i> Check now</button>
                </form>
                <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('monitoring.php')) ?>">Clear filter</a>
            </div>
        </div>
        <div class="panel-body">
            <?php $selectedRow = null; foreach ($rows as $r) { if ((int) $r['id'] === (int) $selected['id']) { $selectedRow = $r; break; } } ?>
            <div class="stat-inline mb-4">
                <div class="item"><span class="v"><?= $selectedRow && $selectedRow['uptime_30'] !== null ? e(number_format((float) $selectedRow['uptime_30'], 2)) . '%' : '—' ?></span><span class="l">Uptime (30d)</span></div>
                <div class="item"><span class="v"><?= $selectedRow && $selectedRow['uptime_7'] !== null ? e(number_format((float) $selectedRow['uptime_7'], 2)) . '%' : '—' ?></span><span class="l">Uptime (7d)</span></div>
                <div class="item"><span class="v"><?= $selectedRow && $selectedRow['avg_response'] !== null ? (int) $selectedRow['avg_response'] . ' ms' : '—' ?></span><span class="l">Avg. response</span></div>
                <div class="item"><span class="v"><?= $lastFailure ? e(time_ago($lastFailure['checked_at'])) : 'never' ?></span><span class="l">Last failure</span></div>
                <div class="item"><span class="v"><?= $selectedRow && $selectedRow['latest_check'] && $selectedRow['latest_check']['ssl_days_left'] !== null ? (int) $selectedRow['latest_check']['ssl_days_left'] . ' days' : '—' ?></span><span class="l">SSL remaining</span></div>
            </div>
            <?php if ($labels): ?>
                <div class="chart-box sm mb-4"><canvas id="chartResponse"></canvas></div>
            <?php endif; ?>
        </div>
        <div class="table-wrap">
            <table class="table-modern">
                <thead><tr><th>Checked</th><th>Status</th><th>HTTP</th><th class="num">Response</th><th>SSL expires</th><th class="num">SSL days</th><th>Error</th></tr></thead>
                <tbody>
                <?php if (!$history): ?><tr><td colspan="7"><div class="table-empty">No checks recorded for this website yet.</div></td></tr><?php endif; ?>
                <?php foreach (array_reverse($history) as $check): ?>
                    <tr>
                        <td class="small"><?= e(format_datetime($check['checked_at'])) ?></td>
                        <td><span class="badge <?= (int) $check['is_up'] ? 'success' : 'danger' ?>"><?= (int) $check['is_up'] ? 'Up' : 'Down' ?></span></td>
                        <td><?= $check['http_status'] ? (int) $check['http_status'] : '—' ?></td>
                        <td class="num"><?= $check['response_time_ms'] !== null ? (int) $check['response_time_ms'] . ' ms' : '—' ?></td>
                        <td class="small"><?= e($check['ssl_expires_at'] ?: '—') ?></td>
                        <td class="num"><?= $check['ssl_days_left'] !== null ? (int) $check['ssl_days_left'] : '—' ?></td>
                        <td class="small text-muted"><?= e($check['error_message'] ? str_limit($check['error_message'], 50) : '') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="panel">
    <div class="panel-head">
        <h2>Monitored websites</h2>
        <div class="panel-actions">
            <form method="post" class="m-0">
                <?= Csrf::field() ?>
                <input type="hidden" name="action" value="check_now">
                <input type="hidden" name="site_id" value="0">
                <button class="btn btn-outline-secondary btn-sm" data-once data-confirm="Run an uptime check on all websites now? This can take a few seconds per site."><i class="fa-solid fa-rotate"></i> Check all now</button>
            </form>
        </div>
    </div>
    <div class="table-wrap">
        <table class="table-modern">
            <thead><tr><th>Website</th><th>Status</th><th class="num">Uptime 7d</th><th class="num">Uptime 30d</th><th class="num">Avg. response</th><th>SSL expires</th><th>Last check</th><th></th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="8"><div class="table-empty">No websites registered.</div></td></tr><?php endif; ?>
            <?php foreach ($rows as $row):
                $check = $row['latest_check'];
                $isUp = $check && (int) $check['is_up'];
                $status = !$check ? 'Not checked' : ($isUp ? ($row['open_alerts'] ? 'Degraded' : 'Online') : 'Offline');
                $cls = !$check ? 'secondary' : ($isUp ? ($row['open_alerts'] ? 'warning' : 'success') : 'danger');
            ?>
                <tr>
                    <td>
                        <div class="site-chip">
                            <span class="site-favicon"><?= e(mb_strtoupper(mb_substr($row['name'], 0, 2))) ?></span>
                            <div>
                                <a href="<?= e(url('monitoring.php?site=' . (int) $row['id'])) ?>"><?= e($row['name']) ?></a>
                                <div class="tiny text-muted"><?= e($row['domain']) ?><?= (int) $row['check_uptime'] ? '' : ' · monitoring off' ?></div>
                            </div>
                        </div>
                    </td>
                    <td><span class="badge <?= e($cls) ?>"><span class="dot"></span><?= e($status) ?></span></td>
                    <td class="num"><?= $row['uptime_7'] !== null ? e(number_format((float) $row['uptime_7'], 2)) . '%' : '—' ?></td>
                    <td class="num"><?= $row['uptime_30'] !== null ? e(number_format((float) $row['uptime_30'], 2)) . '%' : '—' ?></td>
                    <td class="num"><?= $row['avg_response'] !== null ? (int) $row['avg_response'] . ' ms' : '—' ?></td>
                    <td class="small">
                        <?php if ($check && $check['ssl_expires_at']): ?>
                            <?= e($check['ssl_expires_at']) ?>
                            <?php if ((int) $check['ssl_days_left'] <= 30): ?><span class="badge warning ms-1"><?= (int) $check['ssl_days_left'] ?>d</span><?php endif; ?>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <td class="small text-muted"><?= $check ? e(time_ago($check['checked_at'])) : 'never' ?></td>
                    <td class="text-end">
                        <form method="post" class="m-0 d-inline">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="action" value="check_now">
                            <input type="hidden" name="site_id" value="<?= (int) $row['id'] ?>">
                            <button class="btn btn-outline-secondary btn-sm btn-icon" data-once title="Check now"><i class="fa-solid fa-rotate"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="panel">
    <div class="panel-head"><h2>Scheduled monitoring</h2></div>
    <div class="panel-body">
        <p class="small text-muted mb-2">Uptime checks run from a cron job so they do not depend on anyone opening the dashboard. On Hostinger add a cron job (every 5 minutes):</p>
        <div class="code-block">/usr/bin/php <?= e(BASE_PATH) ?>/cron/run_uptime_checks.php</div>
        <p class="small text-muted mt-3 mb-0">On Windows/XAMPP schedule: <code>C:\xampp\php\php.exe <?= e(BASE_PATH) ?>\cron\run_uptime_checks.php</code></p>
    </div>
</div>

<?php if ($labels): ?>
<script>
Pulse.lineChart('chartResponse', <?= js_json($labels) ?>, [
    { label: 'Response time (ms)', data: <?= js_json($responseSeries) ?>, color: '#0ea5e9' }
]);
</script>
<?php endif; ?>
