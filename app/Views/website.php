<?php
use App\Analytics\Geo;
use App\Core\Filters;
use App\Core\View;

$labels = array_column($series, 'label');
$visitors = array_column($series, 'visitors');
$views = array_column($series, 'page_views');
$live = (int) $realtime['active'];
$statusClass = ['active' => 'success', 'paused' => 'warning', 'archived' => 'secondary'][$site['status']] ?? 'secondary';
?>
<div class="filter-bar align-items-center">
    <div class="d-flex align-items-center gap-3 flex-wrap">
        <span class="site-favicon" style="width:40px;height:40px;font-size:14px"><?= e(mb_strtoupper(mb_substr($site['name'], 0, 2))) ?></span>
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <strong style="font-size:16px"><?= e($site['name']) ?></strong>
                <span class="badge <?= e($statusClass) ?>"><?= e(ucfirst($site['status'])) ?></span>
                <?php if (!empty($site['tracking_verified_at'])): ?><span class="badge success"><i class="fa-solid fa-check"></i> Tracking verified</span><?php else: ?><span class="badge warning">Awaiting first event</span><?php endif; ?>
                <?php if ($live > 0): ?><span class="badge primary"><span class="dot"></span> <?= $live ?> live now</span><?php endif; ?>
            </div>
            <div class="small text-muted"><?= e($site['url']) ?> · added <?= e(format_datetime($site['created_at'], 'M j, Y')) ?></div>
        </div>
    </div>
    <div class="ms-auto d-flex gap-2 flex-wrap">
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('install-tracking.php?site=' . (int) $site['id'])) ?>"><i class="fa-solid fa-code"></i> Snippet</a>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('websites.php?edit=' . (int) $site['id'])) ?>"><i class="fa-solid fa-pen"></i> Edit</a>
        <a class="btn btn-primary btn-sm" href="<?= e(Filters::url('realtime.php', ['site' => (int) $site['id']])) ?>"><i class="fa-solid fa-signal"></i> Live</a>
    </div>
</div>

<?php View::partial('filters', ['range' => $range, 'siteId' => (int) $site['id'], 'sites' => [$site], 'hidden' => ['id' => (int) $site['id']]]); ?>

<div class="kpi-grid">
    <?php
    $cards = [
        ['Total visitors', format_number($kpis['total_visitors']), 'fa-users', $change($kpis['total_visitors'], $prev['total_visitors'])],
        ['Unique visitors', format_number($kpis['unique_visitors']), 'fa-user-check', $change($kpis['unique_visitors'], $prev['unique_visitors'])],
        ['Page views', format_number($kpis['page_views']), 'fa-eye', $change($kpis['page_views'], $prev['page_views'])],
        ['Sessions', format_number($kpis['sessions']), 'fa-layer-group', $change($kpis['sessions'], $prev['sessions'])],
        ['Avg. duration', format_duration($kpis['avg_duration']), 'fa-clock', $change($kpis['avg_duration'], $prev['avg_duration'])],
        ['Bounce rate', format_percent($kpis['bounce_rate']), 'fa-arrow-turn-down', $change($kpis['bounce_rate'], $prev['bounce_rate'])],
    ];
    foreach ($cards as $card): ?>
        <div class="kpi-card">
            <div class="kpi-top"><span class="kpi-label"><?= e($card[0]) ?></span><span class="kpi-icon"><i class="fa-solid <?= e($card[2]) ?>"></i></span></div>
            <div class="kpi-value"><?= e($card[1]) ?></div>
            <div class="kpi-foot">
                <?php if ($card[3] !== null): ?>
                    <span class="delta <?= $card[3] > 0 ? 'up' : ($card[3] < 0 ? 'down' : 'flat') ?>"><?= ($card[3] > 0 ? '+' : '') . number_format($card[3], 1) ?>%</span>
                <?php endif; ?>
                <span>vs previous period</span>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-8">
        <div class="panel h-100">
            <div class="panel-head"><h2>Traffic trend</h2><span class="panel-sub"><?= e($range->label) ?></span></div>
            <div class="panel-body"><div class="chart-box"><canvas id="chartSiteTraffic"></canvas></div></div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Health</h2></div>
            <div class="panel-body">
                <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Uptime (30 days)</span><strong><?= $uptimePct !== null ? e(number_format((float) $uptimePct, 2)) . '%' : 'n/a' ?></strong></div>
                <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Last check</span><strong><?= $latestCheck ? e(time_ago($latestCheck['checked_at'])) : 'never' ?></strong></div>
                <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">HTTP status</span><strong><?= $latestCheck && $latestCheck['http_status'] ? (int) $latestCheck['http_status'] : '—' ?></strong></div>
                <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Response time</span><strong><?= $latestCheck && $latestCheck['response_time_ms'] !== null ? (int) $latestCheck['response_time_ms'] . ' ms' : '—' ?></strong></div>
                <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">SSL certificate</span>
                    <strong>
                        <?php if ($latestCheck && $latestCheck['ssl_expires_at']): ?>
                            <?= (int) $latestCheck['ssl_days_left'] ?> days left
                        <?php else: ?>—<?php endif; ?>
                    </strong>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted small">Open alerts</span><span class="badge <?= $openAlerts ? 'danger' : 'success' ?>"><?= $openAlerts ?></span></div>
                <div class="d-flex justify-content-between py-2"><span class="text-muted small">Active goals</span><strong><?= $goals ?></strong></div>
                <a class="btn btn-outline-secondary btn-sm w-100 mt-2" href="<?= e(url('monitoring.php?site=' . (int) $site['id'])) ?>">Monitoring details</a>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Traffic sources</h2></div>
            <div class="panel-body"><div class="chart-box sm"><canvas id="chartSiteSources"></canvas></div></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Devices</h2></div>
            <div class="panel-body"><div class="chart-box sm"><canvas id="chartSiteDevices"></canvas></div></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Browsers</h2></div>
            <div class="panel-body"><div class="chart-box sm"><canvas id="chartSiteBrowsers"></canvas></div></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-7">
        <div class="panel h-100">
            <div class="panel-head"><h2>Top pages</h2></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>Page</th><th class="num">Views</th><th class="num">Visitors</th><th class="num">Avg. time</th></tr></thead>
                    <tbody>
                    <?php if (!$topPages): ?><tr><td colspan="4"><div class="table-empty">No page views yet.</div></td></tr><?php endif; ?>
                    <?php foreach ($topPages as $page): ?>
                        <tr>
                            <td><span class="path"><?= e($page['path']) ?></span><?php if ($page['title']): ?><div class="tiny text-muted muted-truncate"><?= e($page['title']) ?></div><?php endif; ?></td>
                            <td class="num strong"><?= format_number((int) $page['views']) ?></td>
                            <td class="num"><?= format_number((int) $page['visitors']) ?></td>
                            <td class="num"><?= e(format_duration((int) round((float) $page['avg_duration']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="panel">
            <div class="panel-head"><h2>Top referrers</h2></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <tbody>
                    <?php if (!$referrers): ?><tr><td><div class="table-empty">No external referrers.</div></td></tr><?php endif; ?>
                    <?php foreach ($referrers as $ref): ?>
                        <tr><td><?= e($ref['host']) ?></td><td class="num strong"><?= format_number((int) $ref['sessions']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="panel">
            <div class="panel-head"><h2>Locations</h2></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <tbody>
                    <?php if (!$countries): ?><tr><td><div class="table-empty">No country data.</div></td></tr><?php endif; ?>
                    <?php foreach ($countries as $country): ?>
                        <tr><td><?= e(Geo::flag($country['label'] === 'Unknown' ? null : $country['label'])) ?> <?= e(Geo::countryName($country['label'] === 'Unknown' ? null : $country['label'])) ?></td><td class="num strong"><?= format_number((int) $country['total']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2>Recent sessions</h2>
        <div class="panel-actions"><a class="btn btn-outline-secondary btn-sm" href="<?= e(Filters::url('visitors.php', ['site' => (int) $site['id']])) ?>">All sessions</a></div>
    </div>
    <div class="table-wrap">
        <table class="table-modern">
            <thead><tr><th>Started</th><th>Landing page</th><th>Source</th><th>Device</th><th>Country</th><th class="num">Pages</th><th class="num">Duration</th><th>Type</th></tr></thead>
            <tbody>
            <?php if (!$sessions['rows']): ?><tr><td colspan="8"><div class="table-empty">No sessions in this range.</div></td></tr><?php endif; ?>
            <?php foreach ($sessions['rows'] as $row): ?>
                <tr>
                    <td class="small"><?= e(format_datetime($row['started_at'], 'M j, H:i')) ?></td>
                    <td><span class="path"><?= e($row['entry_path'] ?: '/') ?></span></td>
                    <td class="small"><?= e(ucfirst((string) $row['source'])) ?><?php if ($row['referrer_host']): ?><div class="tiny text-muted"><?= e($row['referrer_host']) ?></div><?php endif; ?></td>
                    <td class="small"><?= e($row['device_type']) ?></td>
                    <td class="small"><?= e(Geo::flag($row['country'])) ?> <?= e($row['country'] ?: '—') ?></td>
                    <td class="num"><?= (int) $row['page_views'] ?></td>
                    <td class="num"><?= e(format_duration((int) $row['duration'])) ?></td>
                    <td><span class="badge <?= (int) $row['is_new_visitor'] ? 'primary' : 'secondary' ?>"><?= (int) $row['is_new_visitor'] ? 'New' : 'Returning' ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function () {
    Pulse.lineChart('chartSiteTraffic', <?= js_json($labels) ?>, [
        { label: 'Visitors', data: <?= js_json($visitors) ?>, color: '#2563eb' },
        { label: 'Page views', data: <?= js_json($views) ?>, color: '#0ea5e9', fill: false }
    ]);
    var sources = <?= js_json(array_map(static fn ($s) => ['l' => ucfirst((string) $s['label']), 'v' => (int) $s['total']], $sources)) ?>;
    if (sources.length) { Pulse.doughnutChart('chartSiteSources', sources.map(function (s) { return s.l; }), sources.map(function (s) { return s.v; })); }
    var devices = <?= js_json(array_map(static fn ($s) => ['l' => ucfirst((string) $s['label']), 'v' => (int) $s['total']], $devices)) ?>;
    if (devices.length) { Pulse.doughnutChart('chartSiteDevices', devices.map(function (s) { return s.l; }), devices.map(function (s) { return s.v; })); }
    var browsers = <?= js_json(array_map(static fn ($s) => ['l' => (string) $s['label'], 'v' => (int) $s['total']], $browsers)) ?>;
    if (browsers.length) { Pulse.doughnutChart('chartSiteBrowsers', browsers.map(function (s) { return s.l; }), browsers.map(function (s) { return s.v; })); }
})();
</script>
