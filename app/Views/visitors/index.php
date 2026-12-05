<?php
use App\Analytics\Geo;
use App\Core\Csrf;
use App\Core\Filters;
use App\Core\View;

$page = $sessions['page'];
$pages = $sessions['pages'];
$buildSessionUrl = static function (int $sessionId): string {
    $query = array_merge($_GET, ['session' => $sessionId]);
    return url(current_page()) . '?' . http_build_query($query);
};
?>
<?php View::partial('filters', ['range' => $range, 'siteId' => $_GET['site'] ?? 'all']); ?>

<?php if ($detail): ?>
<div class="panel">
    <div class="panel-head">
        <h2><i class="fa-solid fa-timeline me-1"></i> Session timeline</h2>
        <span class="panel-sub"><?= e($detail['website_name']) ?> · started <?= e(format_datetime($detail['started_at'])) ?></span>
        <div class="panel-actions"><a class="btn btn-outline-secondary btn-sm" href="<?= e(Filters::url('visitors.php', ['session' => null])) ?>">Back to sessions</a></div>
    </div>
    <div class="panel-body">
        <div class="stat-inline mb-4">
            <div class="item"><span class="v"><?= (int) $detail['page_views'] ?></span><span class="l">Pages viewed</span></div>
            <div class="item"><span class="v"><?= e(format_duration((int) $detail['duration'])) ?></span><span class="l">Duration</span></div>
            <div class="item"><span class="v"><?= e(Geo::flag($detail['country'])) ?> <?= e($detail['country'] ?: '—') ?></span><span class="l">Country</span></div>
            <div class="item"><span class="v"><?= e($detail['device_type']) ?></span><span class="l">Device</span></div>
            <div class="item"><span class="v"><?= e($detail['browser'] ?: '—') ?></span><span class="l">Browser</span></div>
            <div class="item"><span class="v"><?= e($detail['os'] ?: '—') ?></span><span class="l">OS</span></div>
            <div class="item"><span class="v"><?= $detail['screen_w'] ? (int) $detail['screen_w'] . '×' . (int) $detail['screen_h'] : '—' ?></span><span class="l">Screen</span></div>
            <div class="item"><span class="v"><?= e($detail['source']) ?></span><span class="l">Source</span></div>
            <div class="item"><span class="v"><?= (int) $detail['is_new_visitor'] ? 'New' : 'Returning' ?></span><span class="l">Visitor type</span></div>
        </div>
        <div class="row g-4">
            <div class="col-lg-7">
                <h3 class="section-title">Journey</h3>
                <?php foreach ($detail['pageviews'] as $i => $pv): ?>
                    <div class="d-flex gap-3 mb-3">
                        <div class="text-muted small" style="width:54px"><?= e(date('H:i:s', strtotime($pv['created_at']))) ?></div>
                        <div class="flex-grow-1 border-start ps-3" style="border-color: var(--border) !important">
                            <div class="d-flex justify-content-between gap-2">
                                <span class="path"><?= e($pv['path']) ?></span>
                                <?php if ((int) $pv['is_exit']): ?><span class="badge secondary">exit</span><?php endif; ?>
                            </div>
                            <?php if ($pv['title']): ?><div class="small text-muted"><?= e($pv['title']) ?></div><?php endif; ?>
                            <div class="tiny text-muted mt-1">
                                <?php if ($pv['duration'] !== null): ?><?= (int) $pv['duration'] ?>s on page · <?php endif; ?>
                                <?php if ($pv['scroll_depth'] !== null): ?>scroll <?= (int) $pv['scroll_depth'] ?>%<?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="col-lg-5">
                <h3 class="section-title">Events</h3>
                <?php if (!$detail['events']): ?>
                    <p class="text-muted small">No custom events in this session.</p>
                <?php endif; ?>
                <?php foreach ($detail['events'] as $event): ?>
                    <div class="d-flex justify-content-between gap-2 border-bottom py-2">
                        <div>
                            <span class="badge primary"><?= e($event['event_type']) ?></span>
                            <span class="small ms-1"><?= e($event['event_name']) ?></span>
                            <?php if ($event['value'] !== null): ?><div class="tiny text-muted">value: <?= e($event['value']) ?></div><?php endif; ?>
                        </div>
                        <span class="tiny text-muted"><?= e(date('H:i:s', strtotime($event['created_at']))) ?></span>
                    </div>
                <?php endforeach; ?>
                <h3 class="section-title mt-4">Technical</h3>
                <div class="small text-muted">
                    <div>Language: <?= e($detail['language'] ?: '—') ?></div>
                    <div>Entry URL: <span class="path"><?= e(str_limit($detail['entry_url'], 80)) ?></span></div>
                    <div>Referrer: <?= e($detail['referrer_host'] ?: 'direct / none') ?></div>
                    <div>Campaign: <?= e($detail['campaign'] ?: '—') ?></div>
                    <div>IP hash: <?= e(substr((string) $detail['ip_hash'], 0, 16)) ?>…</div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="panel mb-0"><div class="panel-body py-3">
            <div class="kpi-label">Sessions</div>
            <div class="kpi-value" style="font-size:22px"><?= format_number($sessions['total']) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="panel mb-0"><div class="panel-body py-3">
            <div class="kpi-label">New vs returning</div>
            <div class="kpi-value" style="font-size:22px"><?= format_number($newReturning['new']) ?> <span class="text-muted" style="font-size:14px">/ <?= format_number($newReturning['returning']) ?></span></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="panel mb-0"><div class="panel-body py-3">
            <div class="kpi-label">Pages / session</div>
            <div class="kpi-value" style="font-size:22px"><?= number_format((float) $kpis['pages_per_session'], 2) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="panel mb-0"><div class="panel-body py-3">
            <div class="kpi-label">Avg. duration</div>
            <div class="kpi-value" style="font-size:22px"><?= e(format_duration($kpis['avg_duration'])) ?></div>
        </div></div>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2>All sessions</h2>
        <div class="panel-actions">
            <form method="get" class="d-flex gap-2" action="<?= e(url('visitors.php')) ?>">
                <input type="hidden" name="site" value="<?= e((string) ($_GET['site'] ?? 'all')) ?>">
                <input type="hidden" name="range" value="<?= e($range->preset) ?>">
                <?php if ($range->preset === 'custom'): ?>
                    <input type="hidden" name="from" value="<?= e($range->startDate) ?>">
                    <input type="hidden" name="to" value="<?= e($range->endDate) ?>">
                <?php endif; ?>
                <input class="form-control form-control-sm" type="search" name="q" value="<?= e($search) ?>" placeholder="Search page, country, browser…" style="min-width:220px">
                <button class="btn btn-outline-secondary btn-sm" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
            </form>
        </div>
    </div>
    <div class="table-wrap">
        <table class="table-modern">
            <thead>
                <tr><th>Started</th><th>Website</th><th>Landing page</th><th>Source</th><th>Device / browser</th><th>Country</th><th class="num">Pages</th><th class="num">Duration</th><th></th></tr>
            </thead>
            <tbody>
            <?php if (!$sessions['rows']): ?><tr><td colspan="9"><div class="table-empty"><i class="fa-solid fa-users"></i>No sessions for these filters.</div></td></tr><?php endif; ?>
            <?php foreach ($sessions['rows'] as $row): ?>
                <tr>
                    <td class="small"><?= e(format_datetime($row['started_at'], 'M j, H:i')) ?></td>
                    <td class="small"><?= e($row['website_name']) ?></td>
                    <td><span class="path"><?= e($row['entry_path'] ?: '/') ?></span></td>
                    <td class="small"><?= e(ucfirst((string) $row['source'])) ?><?php if ($row['referrer_host']): ?><div class="tiny text-muted"><?= e($row['referrer_host']) ?></div><?php endif; ?></td>
                    <td class="small"><?= e($row['device_type']) ?><?php if ($row['browser']): ?><div class="tiny text-muted"><?= e($row['browser']) ?></div><?php endif; ?></td>
                    <td class="small"><?= e(Geo::flag($row['country'])) ?> <?= e($row['country'] ? Geo::countryName($row['country']) : '—') ?></td>
                    <td class="num"><?= (int) $row['page_views'] ?></td>
                    <td class="num"><?= e(format_duration((int) $row['duration'])) ?></td>
                    <td class="text-end"><a class="btn btn-outline-secondary btn-sm btn-icon" href="<?= e($buildSessionUrl((int) $row['id'])) ?>" title="Open timeline"><i class="fa-solid fa-timeline"></i></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php View::partial('pagination', ['page' => $page, 'pages' => $pages]); ?>
</div>

<div class="row g-3">
    <div class="col-md-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Devices</h2></div>
            <div class="table-wrap"><table class="table-modern"><tbody>
            <?php foreach ($devices as $row): ?>
                <tr><td class="text-capitalize"><?= e($row['label']) ?></td><td class="num strong"><?= format_number((int) $row['total']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$devices): ?><tr><td><div class="table-empty">No data.</div></td></tr><?php endif; ?>
            </tbody></table></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Browsers</h2></div>
            <div class="table-wrap"><table class="table-modern"><tbody>
            <?php foreach ($browsers as $row): ?>
                <tr><td><?= e($row['label']) ?></td><td class="num strong"><?= format_number((int) $row['total']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$browsers): ?><tr><td><div class="table-empty">No data.</div></td></tr><?php endif; ?>
            </tbody></table></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Operating systems</h2></div>
            <div class="table-wrap"><table class="table-modern"><tbody>
            <?php foreach ($oses as $row): ?>
                <tr><td><?= e($row['label']) ?></td><td class="num strong"><?= format_number((int) $row['total']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$oses): ?><tr><td><div class="table-empty">No data.</div></td></tr><?php endif; ?>
            </tbody></table></div>
        </div>
    </div>
</div>
