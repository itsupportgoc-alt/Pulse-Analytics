<?php use App\Core\View; ?>
<?php View::partial('filters', ['range' => $range, 'siteId' => $_GET['site'] ?? 'all']); ?>

<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="panel mb-0"><div class="panel-body py-3">
            <div class="kpi-label">Unique pages seen</div>
            <div class="kpi-value" style="font-size:24px"><?= format_number($pagesData['total']) ?></div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="panel mb-0"><div class="panel-body py-3">
            <div class="kpi-label">Total page views</div>
            <div class="kpi-value" style="font-size:24px"><?= format_number($kpis['page_views']) ?></div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="panel mb-0"><div class="panel-body py-3">
            <div class="kpi-label">Pages / session</div>
            <div class="kpi-value" style="font-size:24px"><?= number_format((float) $kpis['pages_per_session'], 2) ?></div>
        </div></div>
    </div>
    <div class="col-md-3">
        <div class="panel mb-0"><div class="panel-body py-3">
            <div class="kpi-label">Bounce rate</div>
            <div class="kpi-value" style="font-size:24px"><?= format_percent($kpis['bounce_rate']) ?></div>
        </div></div>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2><?= $sort === 'least' ? 'Least visited pages' : 'Most visited pages' ?></h2>
        <div class="panel-actions">
            <div class="btn-group" role="group">
                <a class="btn btn-sm <?= $sort === 'top' ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= e(\App\Core\Filters::url('pages.php', ['sort' => 'top', 'q' => $search ?: null])) ?>">Most visited</a>
                <a class="btn btn-sm <?= $sort === 'least' ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= e(\App\Core\Filters::url('pages.php', ['sort' => 'least', 'q' => $search ?: null])) ?>">Least visited</a>
            </div>
            <form method="get" action="<?= e(url('pages.php')) ?>" class="d-flex gap-2">
                <input type="hidden" name="site" value="<?= e((string) ($_GET['site'] ?? 'all')) ?>">
                <input type="hidden" name="range" value="<?= e($range->preset) ?>">
                <?php if ($range->preset === 'custom'): ?>
                    <input type="hidden" name="from" value="<?= e($range->startDate) ?>">
                    <input type="hidden" name="to" value="<?= e($range->endDate) ?>">
                <?php endif; ?>
                <input type="hidden" name="sort" value="<?= e($sort) ?>">
                <input class="form-control form-control-sm" type="search" name="q" value="<?= e($search) ?>" placeholder="Filter by path…" style="min-width:200px">
                <button class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-magnifying-glass"></i></button>
            </form>
        </div>
    </div>
    <div class="table-wrap">
        <table class="table-modern">
            <thead>
                <tr><th>Page</th><th class="num">Views</th><th class="num">Visitors</th><th class="num">Avg. time</th><th class="num">Scroll</th><th class="num">Exits</th><th class="num">Exit rate</th></tr>
            </thead>
            <tbody>
            <?php if (!$pagesData['rows']): ?>
                <tr><td colspan="7"><div class="table-empty"><i class="fa-solid fa-file-lines"></i>No page views match these filters.</div></td></tr>
            <?php endif; ?>
            <?php foreach ($pagesData['rows'] as $row):
                $views = (int) $row['views'];
                $exitRate = $views > 0 ? (int) $row['exits'] / $views * 100 : 0;
            ?>
                <tr>
                    <td>
                        <span class="path"><?= e($row['path']) ?></span>
                        <?php if ($row['title']): ?><div class="tiny text-muted muted-truncate"><?= e($row['title']) ?></div><?php endif; ?>
                    </td>
                    <td class="num strong"><?= format_number($views) ?></td>
                    <td class="num"><?= format_number((int) $row['visitors']) ?></td>
                    <td class="num"><?= e(format_duration((int) round((float) $row['avg_duration']))) ?></td>
                    <td class="num"><?= $row['avg_scroll'] !== null ? (int) round((float) $row['avg_scroll']) . '%' : '—' ?></td>
                    <td class="num"><?= format_number((int) $row['exits']) ?></td>
                    <td class="num"><?= number_format($exitRate, 1) ?>%</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="panel h-100">
            <div class="panel-head"><h2>Popular landing pages</h2></div>
            <div class="table-wrap"><table class="table-modern">
                <thead><tr><th>Page</th><th class="num">Sessions</th><th class="num">Bounce rate</th></tr></thead>
                <tbody>
                <?php if (!$landing): ?><tr><td colspan="3"><div class="table-empty">No sessions.</div></td></tr><?php endif; ?>
                <?php foreach ($landing as $row): $rate = (int) $row['sessions'] > 0 ? (int) $row['bounces'] / (int) $row['sessions'] * 100 : 0; ?>
                    <tr><td class="path"><?= e($row['path']) ?></td><td class="num strong"><?= format_number((int) $row['sessions']) ?></td><td class="num"><?= number_format($rate, 1) ?>%</td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="panel h-100">
            <div class="panel-head"><h2>Top exit pages</h2></div>
            <div class="table-wrap"><table class="table-modern">
                <thead><tr><th>Page</th><th class="num">Exits</th></tr></thead>
                <tbody>
                <?php if (!$exits): ?><tr><td colspan="2"><div class="table-empty">No sessions.</div></td></tr><?php endif; ?>
                <?php foreach ($exits as $row): ?>
                    <tr><td class="path"><?= e($row['path']) ?></td><td class="num strong"><?= format_number((int) $row['exits']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
    </div>
</div>
