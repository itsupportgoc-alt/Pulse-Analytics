<?php use App\Core\View; ?>
<?php View::partial('filters', ['range' => $range, 'siteId' => $_GET['site'] ?? 'all']); ?>

<div class="kpi-grid">
    <?php
    $cards = [
        ['Avg. session duration', format_duration($kpis['avg_duration']), 'fa-clock', $change($kpis['avg_duration'], $prev['avg_duration'])],
        ['Pages per session', number_format((float) $kpis['pages_per_session'], 2), 'fa-book-open', $change($kpis['pages_per_session'], $prev['pages_per_session'])],
        ['Bounce rate', format_percent($kpis['bounce_rate']), 'fa-arrow-turn-down', $change($kpis['bounce_rate'], $prev['bounce_rate'])],
        ['Returning visitor share', $kpis['sessions'] > 0 ? number_format($kpis['returning_visitors'] / $kpis['sessions'] * 100, 1) . '%' : '0%', 'fa-rotate', null],
        ['Conversions', format_number($kpis['conversions']), 'fa-bullseye', null],
        ['Custom events', format_number($kpis['events']), 'fa-bolt', null],
    ];
    foreach ($cards as $card): ?>
        <div class="kpi-card">
            <div class="kpi-top"><span class="kpi-label"><?= e($card[0]) ?></span><span class="kpi-icon"><i class="fa-solid <?= e($card[2]) ?>"></i></span></div>
            <div class="kpi-value"><?= e($card[1]) ?></div>
            <div class="kpi-foot">
                <?php if ($card[3] !== null): ?><span class="delta <?= $card[3] > 0 ? 'up' : ($card[3] < 0 ? 'down' : 'flat') ?>"><?= ($card[3] > 0 ? '+' : '') . number_format($card[3], 1) ?>%</span><?php endif; ?>
                <span>vs previous period</span>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-7">
        <div class="panel h-100">
            <div class="panel-head"><h2>Navigation paths</h2><span class="panel-sub">Most common page-to-page transitions</span></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>From</th><th>To</th><th class="num">Visits</th></tr></thead>
                    <tbody>
                    <?php if (!$paths): ?><tr><td colspan="3"><div class="table-empty">Not enough page views to build navigation paths yet.</div></td></tr><?php endif; ?>
                    <?php foreach ($paths as $path): ?>
                        <tr>
                            <td><span class="path"><?= e(str_limit($path['from'], 42)) ?></span></td>
                            <td><i class="fa-solid fa-arrow-right text-muted tiny me-1"></i><span class="path"><?= e(str_limit($path['to'], 42)) ?></span></td>
                            <td class="num strong"><?= format_number((int) $path['count']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="panel h-100">
            <div class="panel-head"><h2>Scroll depth</h2></div>
            <div class="panel-body">
                <?php if (array_sum(array_column($scroll, 'total')) > 0): ?>
                    <div class="chart-box sm"><canvas id="chartScroll"></canvas></div>
                <?php else: ?>
                    <div class="table-empty"><i class="fa-solid fa-scroll"></i>No scroll data yet. Scroll depth is sent with visitor heartbeats.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="panel h-100">
            <div class="panel-head"><h2>Entry pages</h2></div>
            <div class="table-wrap"><table class="table-modern">
                <tbody>
                <?php if (!$entry): ?><tr><td><div class="table-empty">No sessions.</div></td></tr><?php endif; ?>
                <?php foreach ($entry as $row): ?>
                    <tr><td class="path"><?= e($row['path']) ?></td><td class="num strong"><?= format_number((int) $row['sessions']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="panel h-100">
            <div class="panel-head"><h2>Exit pages</h2></div>
            <div class="table-wrap"><table class="table-modern">
                <tbody>
                <?php if (!$exit): ?><tr><td><div class="table-empty">No sessions.</div></td></tr><?php endif; ?>
                <?php foreach ($exit as $row): ?>
                    <tr><td class="path"><?= e($row['path']) ?></td><td class="num strong"><?= format_number((int) $row['exits']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-head"><h2>Custom, download and outbound events</h2></div>
    <div class="table-wrap">
        <table class="table-modern">
            <thead><tr><th>Type</th><th>Name</th><th class="num">Events</th><th class="num">Visitors</th><th class="num">Value</th></tr></thead>
            <tbody>
            <?php if (!$events): ?>
                <tr><td colspan="5"><div class="table-empty"><i class="fa-solid fa-bolt"></i>No custom events recorded. Fire them with <code>window.pulseEvent('name', {…})</code>.</div></td></tr>
            <?php endif; ?>
            <?php foreach ($events as $event): ?>
                <tr>
                    <td><span class="badge primary"><?= e($event['event_type']) ?></span></td>
                    <td class="path"><?= e($event['event_name']) ?></td>
                    <td class="num strong"><?= format_number((int) $event['total']) ?></td>
                    <td class="num"><?= format_number((int) $event['visitors']) ?></td>
                    <td class="num"><?= (float) $event['total_value'] > 0 ? e(number_format((float) $event['total_value'], 2)) : '—' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="panel">
    <div class="panel-head"><h2>Visits by weekday</h2></div>
    <div class="panel-body"><div class="chart-box sm"><canvas id="chartWeekday"></canvas></div></div>
</div>

<script>
var scroll = <?= js_json(array_map(static fn ($s) => ['l' => $s['label'], 'v' => (int) $s['total']], $scroll)) ?>;
if (scroll.length) { Pulse.barChart('chartScroll', scroll.map(function (s) { return s.l; }), scroll.map(function (s) { return s.v; }), { label: 'Page views' }); }
var weekday = <?= js_json(array_map(static fn ($s) => ['l' => $s['label'], 'v' => (int) $s['sessions']], $weekday)) ?>;
Pulse.barChart('chartWeekday', weekday.map(function (s) { return s.l; }), weekday.map(function (s) { return s.v; }), { label: 'Sessions' });
</script>
