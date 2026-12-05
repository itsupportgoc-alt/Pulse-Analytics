<?php
use App\Analytics\Geo;
use App\Core\View;

$labels = array_column($series, 'label');
$sessionsSeries = array_column($series, 'sessions');
$visitorSeries = array_column($series, 'visitors');
$totalSessions = array_sum($sessionsSeries);
?>
<?php View::partial('filters', ['range' => $range, 'siteId' => $_GET['site'] ?? 'all']); ?>

<div class="kpi-grid">
    <?php
    $cards = [
        ['Sessions', format_number($kpis['sessions']), 'fa-layer-group', $change($kpis['sessions'], $prev['sessions'])],
        ['Unique visitors', format_number($kpis['unique_visitors']), 'fa-user-check', $change($kpis['unique_visitors'], $prev['unique_visitors'])],
        ['Bounce rate', format_percent($kpis['bounce_rate']), 'fa-arrow-turn-down', $change($kpis['bounce_rate'], $prev['bounce_rate'])],
        ['Avg. session', format_duration($kpis['avg_duration']), 'fa-clock', $change($kpis['avg_duration'], $prev['avg_duration'])],
        ['Pages / session', number_format((float) $kpis['pages_per_session'], 2), 'fa-book-open', $change($kpis['pages_per_session'], $prev['pages_per_session'])],
    ];
    foreach ($cards as $card): ?>
        <div class="kpi-card">
            <div class="kpi-top"><span class="kpi-label"><?= e($card[0]) ?></span><span class="kpi-icon"><i class="fa-solid <?= e($card[2]) ?>"></i></span></div>
            <div class="kpi-value"><?= e($card[1]) ?></div>
            <div class="kpi-foot"><?php if ($card[3] !== null): ?><span class="delta <?= $card[3] > 0 ? 'up' : ($card[3] < 0 ? 'down' : 'flat') ?>"><?= ($card[3] > 0 ? '+' : '') . number_format($card[3], 1) ?>%</span><?php endif; ?><span>vs previous period</span></div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-8">
        <div class="panel h-100">
            <div class="panel-head"><h2>Sessions over time</h2><span class="panel-sub"><?= e($range->label) ?></span></div>
            <div class="panel-body"><div class="chart-box"><canvas id="chartSessions"></canvas></div></div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Traffic sources</h2></div>
            <div class="panel-body">
                <?php if ($sources): ?>
                    <div class="chart-box sm mb-3"><canvas id="chartSourceShare"></canvas></div>
                    <?php foreach ($sources as $source): $pct = $totalSessions > 0 ? ((int) $source['total'] / $totalSessions * 100) : 0; ?>
                        <div class="mb-2">
                            <div class="d-flex justify-content-between small"><span class="text-capitalize"><?= e($source['label']) ?></span><span><?= format_number((int) $source['total']) ?> · <?= number_format($pct, 1) ?>%</span></div>
                            <div class="progress-thin"><span style="width: <?= number_format($pct, 1) ?>%"></span></div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="table-empty">No traffic sources recorded.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-6">
        <div class="panel h-100">
            <div class="panel-head"><h2>Referral websites</h2></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>Referrer</th><th class="num">Sessions</th><th class="num">Visitors</th></tr></thead>
                    <tbody>
                    <?php if (!$referrers): ?><tr><td colspan="3"><div class="table-empty">No external referrals in this range.</div></td></tr><?php endif; ?>
                    <?php foreach ($referrers as $ref): ?>
                        <tr><td><?= e($ref['host']) ?></td><td class="num strong"><?= format_number((int) $ref['sessions']) ?></td><td class="num"><?= format_number((int) $ref['visitors']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-6">
        <div class="panel h-100">
            <div class="panel-head"><h2>Search engines</h2></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>Search engine</th><th class="num">Sessions</th></tr></thead>
                    <tbody>
                    <?php if (!$search): ?><tr><td colspan="2"><div class="table-empty">No organic search traffic.</div></td></tr><?php endif; ?>
                    <?php foreach ($search as $engine): ?>
                        <tr><td><?= e($engine['host']) ?></td><td class="num strong"><?= format_number((int) $engine['sessions']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-7">
        <div class="panel h-100">
            <div class="panel-head"><h2>Campaigns</h2><span class="panel-sub">UTM tagged sessions</span></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>Campaign</th><th>Source / medium</th><th class="num">Sessions</th><th class="num">Visitors</th></tr></thead>
                    <tbody>
                    <?php if (!$campaigns): ?>
                        <tr><td colspan="4"><div class="table-empty">No UTM campaigns recorded.<div class="small mt-1">Tag links with <code>?utm_source=…&amp;utm_medium=…&amp;utm_campaign=…</code>.</div></div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($campaigns as $c): ?>
                        <tr>
                            <td class="strong"><?= e($c['campaign']) ?></td>
                            <td class="small text-muted"><?= e($c['source']) ?> / <?= e($c['medium'] ?: '—') ?></td>
                            <td class="num strong"><?= format_number((int) $c['sessions']) ?></td>
                            <td class="num"><?= format_number((int) $c['visitors']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="panel h-100">
            <div class="panel-head"><h2>Locations</h2></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>Country</th><th class="num">Sessions</th><th class="num">Visitors</th></tr></thead>
                    <tbody>
                    <?php if (!$countries): ?><tr><td colspan="3"><div class="table-empty">No location data.</div></td></tr><?php endif; ?>
                    <?php foreach ($countries as $country): ?>
                        <tr>
                            <td><?= e(Geo::flag($country['label'] === 'Unknown' ? null : $country['label'])) ?> <?= e(Geo::countryName($country['label'] === 'Unknown' ? null : $country['label'])) ?></td>
                            <td class="num strong"><?= format_number((int) $country['total']) ?></td>
                            <td class="num"><?= format_number((int) $country['visitors']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-head"><h2>Landing pages</h2><span class="panel-sub">First page of each session</span></div>
    <div class="table-wrap">
        <table class="table-modern">
            <thead><tr><th>Landing page</th><th class="num">Sessions</th><th class="num">Bounces</th><th class="num">Bounce rate</th></tr></thead>
            <tbody>
            <?php if (!$landing): ?><tr><td colspan="4"><div class="table-empty">No sessions in this range.</div></td></tr><?php endif; ?>
            <?php foreach ($landing as $page): $rate = (int) $page['sessions'] > 0 ? (int) $page['bounces'] / (int) $page['sessions'] * 100 : 0; ?>
                <tr>
                    <td><span class="path"><?= e($page['path']) ?></span></td>
                    <td class="num strong"><?= format_number((int) $page['sessions']) ?></td>
                    <td class="num"><?= format_number((int) $page['bounces']) ?></td>
                    <td class="num"><?= number_format($rate, 1) ?>%</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
Pulse.lineChart('chartSessions', <?= js_json($labels) ?>, [
    { label: 'Sessions', data: <?= js_json($sessionsSeries) ?>, color: '#2563eb' },
    { label: 'Visitors', data: <?= js_json($visitorSeries) ?>, color: '#0ea5e9', fill: false }
]);
var src = <?= js_json(array_map(static fn ($s) => ['l' => ucfirst((string) $s['label']), 'v' => (int) $s['total']], $sources)) ?>;
if (src.length) { Pulse.doughnutChart('chartSourceShare', src.map(function (s) { return s.l; }), src.map(function (s) { return s.v; })); }
</script>
