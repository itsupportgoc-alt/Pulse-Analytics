<?php
use App\Analytics\Geo;
use App\Core\Filters;
use App\Core\View;

$cards = [
    [
        'label' => 'Total visitors',
        'value' => format_number($kpis['total_visitors']),
        'icon'  => 'fa-users',
        'foot'  => 'visitor-days in range',
        'delta' => $change($kpis['total_visitors'], $prevKpis['total_visitors']),
    ],
    [
        'label' => 'Unique visitors',
        'value' => format_number($kpis['unique_visitors']),
        'icon'  => 'fa-user-check',
        'foot'  => 'distinct first-party ids',
        'delta' => $change($kpis['unique_visitors'], $prevKpis['unique_visitors']),
    ],
    [
        'label' => 'Total page views',
        'value' => format_number($kpis['page_views']),
        'icon'  => 'fa-eye',
        'foot'  => 'tracked page loads',
        'delta' => $change($kpis['page_views'], $prevKpis['page_views']),
    ],
    [
        'label' => 'Total sessions',
        'value' => format_number($kpis['sessions']),
        'icon'  => 'fa-layer-group',
        'foot'  => 'visits in range',
        'delta' => $change($kpis['sessions'], $prevKpis['sessions']),
    ],
    [
        'label' => 'Active visitors now',
        'value' => format_number($kpis['active_now']),
        'icon'  => 'fa-signal',
        'foot'  => 'last ' . round($activeWindow / 60) . ' minutes',
        'class' => 'live',
        'live'  => true,
    ],
    [
        'label' => 'Avg session duration',
        'value' => format_duration($kpis['avg_duration']),
        'icon'  => 'fa-clock',
        'foot'  => 'across all visits',
        'delta' => $change($kpis['avg_duration'], $prevKpis['avg_duration']),
    ],
    [
        'label' => 'Bounce rate',
        'value' => format_percent($kpis['bounce_rate']),
        'icon'  => 'fa-arrow-turn-down',
        'foot'  => 'single-page sessions',
        'delta' => $change($kpis['bounce_rate'], $prevKpis['bounce_rate']),
        'goodWhenDown' => true,
    ],
    [
        'label' => 'New visitors',
        'value' => format_number($kpis['new_visitors']),
        'icon'  => 'fa-user-plus',
        'foot'  => 'first-ever visits',
        'delta' => $change($kpis['new_visitors'], $prevKpis['new_visitors']),
    ],
    [
        'label' => 'Returning visitors',
        'value' => format_number($kpis['returning_visitors']),
        'icon'  => 'fa-rotate',
        'foot'  => 'repeat visits',
        'delta' => $change($kpis['returning_visitors'], $prevKpis['returning_visitors']),
    ],
    [
        'label' => 'Connected websites',
        'value' => format_number($kpis['websites']),
        'icon'  => 'fa-globe',
        'foot'  => 'in this workspace',
    ],
    [
        'label' => 'Online websites',
        'value' => format_number($online),
        'icon'  => 'fa-circle-check',
        'foot'  => $unknown > 0 ? $unknown . ' awaiting first check' : 'latest uptime check up',
        'class' => 'accent',
    ],
    [
        'label' => 'Offline websites',
        'value' => format_number($offline),
        'icon'  => 'fa-circle-xmark',
        'foot'  => $offline > 0 ? 'needs attention' : 'all healthy',
    ],
];
$sourcesTotal = array_sum(array_map(static fn ($r) => (int) $r['total'], $sources));
?>
<?php View::partial('filters', ['range' => $range, 'siteId' => $_GET['site'] ?? 'all']); ?>

<div class="kpi-grid">
    <?php foreach ($cards as $card): ?>
        <div class="kpi-card <?= e($card['class'] ?? '') ?>">
            <div class="kpi-top">
                <span class="kpi-label"><?= e($card['label']) ?></span>
                <span class="kpi-icon"><i class="fa-solid <?= e($card['icon']) ?>"></i></span>
            </div>
            <div class="kpi-value"><?= e($card['value']) ?></div>
            <div class="kpi-foot">
                <?php if (!empty($card['live'])): ?>
                    <span class="badge success"><span class="dot"></span> Live</span>
                <?php endif; ?>
                <?php if (isset($card['delta']) && $card['delta'] !== null): ?>
                    <?php $delta = $card['delta']; ?>
                    <span class="delta <?= $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'flat') ?>">
                        <i class="fa-solid <?= $delta > 0 ? 'fa-arrow-trend-up' : ($delta < 0 ? 'fa-arrow-trend-down' : 'fa-minus') ?>"></i>
                        <?= ($delta > 0 ? '+' : '') . number_format($delta, 1) ?>%
                    </span>
                <?php endif; ?>
                <span><?= e($card['foot']) ?></span>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-8">
        <div class="panel h-100">
            <div class="panel-head">
                <h2>Visitors &amp; page views</h2>
                <span class="panel-sub"><?= e($range->label) ?></span>
                <div class="panel-actions">
                    <span class="badge primary"><?= format_number(array_sum($visitorSeries)) ?> visitor-days</span>
                </div>
            </div>
            <div class="panel-body">
                <div class="chart-box"><canvas id="chartTraffic"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Traffic sources</h2></div>
            <div class="panel-body">
                <?php if ($sourcesTotal > 0): ?>
                    <div class="chart-box sm"><canvas id="chartSources"></canvas></div>
                <?php else: ?>
                    <div class="table-empty"><i class="fa-solid fa-diagram-project"></i>No traffic recorded in this range.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Devices</h2></div>
            <div class="panel-body">
                <?php if (array_sum(array_map(static fn ($r) => (int) $r['total'], $devices)) > 0): ?>
                    <div class="chart-box sm"><canvas id="chartDevices"></canvas></div>
                <?php else: ?>
                    <div class="table-empty"><i class="fa-solid fa-mobile-screen"></i>No device data.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>New vs returning</h2></div>
            <div class="panel-body">
                <?php if (($newReturning['new'] + $newReturning['returning']) > 0): ?>
                    <div class="chart-box sm"><canvas id="chartReturning"></canvas></div>
                <?php else: ?>
                    <div class="table-empty"><i class="fa-solid fa-user-plus"></i>No sessions yet.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Visits by hour</h2><span class="panel-sub">Today</span></div>
            <div class="panel-body">
                <div class="chart-box sm"><canvas id="chartHourly"></canvas></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-7">
        <div class="panel h-100">
            <div class="panel-head">
                <h2>Top pages</h2>
                <div class="panel-actions"><a class="btn btn-outline-secondary btn-sm" href="<?= e(Filters::url('pages.php')) ?>">All pages</a></div>
            </div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>Page</th><th class="num">Views</th><th class="num">Visitors</th><th class="num">Avg. time</th></tr></thead>
                    <tbody>
                    <?php if (!$topPages): ?>
                        <tr><td colspan="4"><div class="table-empty"><i class="fa-solid fa-file-lines"></i>No page views recorded yet.</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($topPages as $page): ?>
                        <tr>
                            <td>
                                <span class="path"><?= e($page['path']) ?></span>
                                <?php if (!empty($page['title'])): ?><div class="tiny text-muted muted-truncate"><?= e($page['title']) ?></div><?php endif; ?>
                            </td>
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
        <div class="panel h-100">
            <div class="panel-head">
                <h2>Website performance</h2>
                <div class="panel-actions"><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('websites.php')) ?>">Manage</a></div>
            </div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>Website</th><th class="num">Sessions</th><th class="num">Views</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php if (!$summaries): ?>
                        <tr><td colspan="4"><div class="table-empty"><i class="fa-solid fa-globe"></i>No websites registered.</div></td></tr>
                    <?php endif; ?>
                    <?php foreach (array_slice($summaries, 0, 7) as $row): ?>
                        <tr>
                            <td>
                                <div class="site-chip">
                                    <span class="site-favicon"><?= e(mb_strtoupper(mb_substr($row['name'], 0, 2))) ?></span>
                                    <div>
                                        <a href="<?= e(url('website.php?id=' . (int) $row['id'])) ?>"><?= e($row['name']) ?></a>
                                        <div class="tiny text-muted"><?= e($row['domain']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="num strong"><?= format_number((int) $row['sessions']) ?></td>
                            <td class="num"><?= format_number((int) $row['page_views']) ?></td>
                            <td><span class="badge <?= e($row['health']['class']) ?>"><span class="dot"></span><?= e($row['health']['label']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-xl-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Live visitors</h2><span class="badge success"><span class="dot"></span> <?= (int) $realtime['active'] ?> active</span></div>
            <div class="panel-body">
                <?php if (!$realtime['sessions']): ?>
                    <p class="text-muted small mb-0">Nobody is browsing right now. New visits appear here automatically.</p>
                <?php else: ?>
                    <?php foreach ($realtime['sessions'] as $live): ?>
                        <div class="d-flex align-items-start justify-content-between gap-2 border-bottom py-2">
                            <div class="min-w-0">
                                <div class="small fw-semibold"><?= e($live['website_name']) ?></div>
                                <div class="path small muted-truncate"><?= e($live['current_path'] ?: $live['entry_path'] ?: '/') ?></div>
                            </div>
                            <span class="tiny text-muted text-nowrap"><?= e(Geo::flag($live['country'])) ?> <?= e(time_ago($live['last_activity_at'])) ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                <a class="btn btn-outline-secondary btn-sm w-100 mt-3" href="<?= e(Filters::url('realtime.php')) ?>"><i class="fa-solid fa-satellite-dish"></i> Open real-time monitor</a>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Top countries</h2></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <tbody>
                    <?php if (!$countries): ?>
                        <tr><td><div class="table-empty"><i class="fa-solid fa-earth-asia"></i>No location data yet.</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($countries as $country): ?>
                        <tr>
                            <td><span class="me-1"><?= e(Geo::flag($country['label'] === 'Unknown' ? null : $country['label'])) ?></span> <?= e(Geo::countryName($country['label'] === 'Unknown' ? null : $country['label'])) ?></td>
                            <td class="num strong"><?= format_number((int) $country['total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="panel h-100">
            <div class="panel-head">
                <h2>Open alerts</h2>
                <div class="panel-actions"><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('alerts.php')) ?>">All alerts</a></div>
            </div>
            <div class="panel-body">
                <?php if (!$alerts): ?>
                    <p class="text-muted small mb-0"><i class="fa-solid fa-circle-check me-1" style="color:var(--success)"></i> No unresolved alerts. Monitoring is quiet.</p>
                <?php else: ?>
                    <?php foreach ($alerts as $alert): ?>
                        <div class="d-flex gap-2 align-items-start py-2 border-bottom">
                            <span class="badge <?= $alert['severity'] === 'critical' ? 'danger' : ($alert['severity'] === 'warning' ? 'warning' : 'secondary') ?>"><?= e($alert['severity']) ?></span>
                            <div class="small min-w-0">
                                <strong><?= e($alert['website_name']) ?></strong>
                                <div class="text-muted"><?= e(str_limit($alert['message'], 90)) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var labels = <?= js_json($labels) ?>;
    Pulse.lineChart('chartTraffic', labels, [
        { label: 'Visitors', data: <?= js_json($visitorSeries) ?>, color: '#2563eb', fill: true },
        { label: 'Page views', data: <?= js_json($pageViewSeries) ?>, color: '#0ea5e9', fill: false },
        { label: 'Sessions', data: <?= js_json($sessionSeries) ?>, color: '#8b5cf6', fill: false }
    ]);
    var sources = <?= js_json(array_map(static fn ($r) => ['label' => ucfirst((string) $r['label']), 'value' => (int) $r['total']], $sources)) ?>;
    if (sources.length) {
        Pulse.doughnutChart('chartSources', sources.map(function (s) { return s.label; }), sources.map(function (s) { return s.value; }));
    }
    var devices = <?= js_json(array_map(static fn ($r) => ['label' => ucfirst((string) $r['label']), 'value' => (int) $r['total']], $devices)) ?>;
    if (devices.length) {
        Pulse.doughnutChart('chartDevices', devices.map(function (d) { return d.label; }), devices.map(function (d) { return d.value; }));
    }
    var newRet = <?= js_json([$newReturning['new'], $newReturning['returning']]) ?>;
    if (newRet[0] + newRet[1] > 0) {
        Pulse.doughnutChart('chartReturning', ['New', 'Returning'], newRet);
    }
    var hourly = <?= js_json(array_map(static fn ($r) => (int) $r['sessions'], $hourly)) ?>;
    var hourlyLabels = <?= js_json(array_map(static fn ($r) => $r['label'], $hourly)) ?>;
    Pulse.barChart('chartHourly', hourlyLabels, hourly, { label: 'Sessions' });
})();
</script>
