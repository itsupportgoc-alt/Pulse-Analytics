<?php
use App\Analytics\DateRange;
use App\Core\Csrf;
use App\Core\Filters;
use App\Core\View;

$exportQuery = array_merge($range->queryParams(), $selectedIds === null ? [] : ['sites' => $selectedIds]);
$exportUrl = static fn (string $report, string $format): string => url('export.php') . '?' . http_build_query(array_merge($exportQuery, ['report' => $report, 'format' => $format]));
$comparisonLabels = array_column($comparison, 'name');
$comparisonSessions = array_column($comparison, 'sessions');
?>
<?php View::partial('filters', ['range' => $range, 'siteId' => $_GET['site'] ?? 'all', 'sites' => $sites]); ?>

<div class="row g-3 mb-3">
    <div class="col-xl-8">
        <div class="panel h-100">
            <div class="panel-head">
                <h2>Compare websites</h2>
                <span class="panel-sub">Current range vs previous equal-length range</span>
            </div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>Website</th><th class="num">Sessions</th><th class="num">Visitors</th><th class="num">Page views</th><th class="num">Bounce</th><th class="num">Avg. duration</th><th class="num">Sessions Δ</th></tr></thead>
                    <tbody>
                    <?php if (!$comparison): ?><tr><td colspan="7"><div class="table-empty">No websites selected.</div></td></tr><?php endif; ?>
                    <?php foreach ($comparison as $row): ?>
                        <tr>
                            <td class="strong"><?= e($row['name']) ?></td>
                            <td class="num"><?= format_number((int) $row['sessions']) ?></td>
                            <td class="num"><?= format_number((int) $row['uniques']) ?></td>
                            <td class="num"><?= format_number((int) $row['page_views']) ?></td>
                            <td class="num"><?= number_format((float) $row['bounce_rate'], 1) ?>%</td>
                            <td class="num"><?= e(format_duration((int) $row['avg_duration'])) ?></td>
                            <td class="num"><?= delta_badge($row['change_sessions']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="panel h-100">
            <div class="panel-head"><h2>Export reports</h2></div>
            <div class="panel-body">
                <p class="small text-muted">Reports always contain real aggregated records for <strong><?= e($range->label) ?></strong>.</p>
                <?php foreach ($reportTypes as $key => $label): ?>
                    <div class="d-flex align-items-center justify-content-between gap-2 py-2 border-bottom">
                        <span class="small"><?= e($label) ?></span>
                        <div class="d-flex gap-1">
                            <a class="btn btn-outline-secondary btn-sm" href="<?= e($exportUrl($key, 'csv')) ?>" title="CSV">CSV</a>
                            <a class="btn btn-outline-secondary btn-sm" href="<?= e($exportUrl($key, 'xlsx')) ?>" title="Excel">XLSX</a>
                            <a class="btn btn-outline-secondary btn-sm" href="<?= e($exportUrl($key, 'pdf')) ?>" title="PDF">PDF</a>
                        </div>
                    </div>
                <?php endforeach; ?>
                <p class="tiny text-muted mt-3 mb-0">PDF exports are generated server-side. CSV files include a UTF-8 BOM for Excel compatibility.</p>
            </div>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2>Website selection</h2>
        <span class="panel-sub">Applies to comparison and exports</span>
    </div>
    <div class="panel-body">
        <form method="get" action="<?= e(url('reports.php')) ?>" class="d-flex flex-wrap align-items-end gap-3">
            <input type="hidden" name="range" value="<?= e($range->preset) ?>">
            <input type="hidden" name="from" value="<?= e($range->startDate) ?>">
            <input type="hidden" name="to" value="<?= e($range->endDate) ?>">
            <div>
                <div class="kpi-label mb-2">Websites</div>
                <div class="d-flex flex-wrap gap-3">
                    <?php foreach ($sites as $site): ?>
                        <label class="form-check d-flex align-items-center gap-2 m-0">
                            <input class="form-check-input" type="checkbox" name="sites[]" value="<?= (int) $site['id'] ?>"
                                <?= $selectedIds === null || in_array((int) $site['id'], $selectedIds, true) ? 'checked' : '' ?>>
                            <span class="form-check-label small"><?= e($site['name']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <button class="btn btn-primary btn-sm" type="submit">Apply selection</button>
            <a class="btn btn-outline-secondary btn-sm" href="<?= e(Filters::url('reports.php', ['sites' => null])) ?>">All websites</a>
        </form>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-7">
        <div class="panel h-100">
            <div class="panel-head"><h2>Monthly traffic — <?= (int) $year ?></h2></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>Month</th><th class="num">Sessions</th><th class="num">Visitors</th><th class="num">Page views</th><th class="num">Bounce</th><th class="num">Avg. duration</th></tr></thead>
                    <tbody>
                    <?php foreach ($monthly as $month): ?>
                        <tr>
                            <td><?= e($month['month']) ?></td>
                            <td class="num"><?= format_number((int) $month['sessions']) ?></td>
                            <td class="num"><?= format_number((int) $month['visitors']) ?></td>
                            <td class="num"><?= format_number((int) $month['page_views']) ?></td>
                            <td class="num"><?= number_format((float) $month['bounce_rate'], 1) ?>%</td>
                            <td class="num"><?= e(format_duration((int) $month['avg_duration'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="panel h-100">
            <div class="panel-head"><h2>Yearly traffic</h2></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>Year</th><th class="num">Sessions</th><th class="num">Visitors</th><th class="num">Page views</th></tr></thead>
                    <tbody>
                    <?php if (!$yearly): ?><tr><td colspan="4"><div class="table-empty">No traffic recorded yet.</div></td></tr><?php endif; ?>
                    <?php foreach ($yearly as $row): ?>
                        <tr>
                            <td class="strong"><?= (int) $row['year'] ?></td>
                            <td class="num"><?= format_number((int) $row['sessions']) ?></td>
                            <td class="num"><?= format_number((int) $row['visitors']) ?></td>
                            <td class="num"><?= format_number((int) $row['page_views']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="panel-body border-top">
                <div class="d-flex justify-content-between small py-1"><span class="text-muted">Sessions in range</span><strong><?= format_number($kpis['sessions']) ?></strong></div>
                <div class="d-flex justify-content-between small py-1"><span class="text-muted">Page views in range</span><strong><?= format_number($kpis['page_views']) ?></strong></div>
                <div class="d-flex justify-content-between small py-1"><span class="text-muted">Conversions in range</span><strong><?= format_number($kpis['conversions']) ?></strong></div>
            </div>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h2>Scheduled reports</h2>
        <span class="panel-sub">Generated by cron and emailed to recipients</span>
    </div>
    <div class="table-wrap">
        <table class="table-modern">
            <thead><tr><th>Name</th><th>Frequency</th><th>Report</th><th>Format</th><th>Recipients</th><th>Last run</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (!$schedules): ?><tr><td colspan="8"><div class="table-empty">No scheduled reports yet.</div></td></tr><?php endif; ?>
            <?php foreach ($schedules as $schedule): ?>
                <tr>
                    <td class="strong"><?= e($schedule['name']) ?></td>
                    <td class="text-capitalize"><?= e($schedule['frequency']) ?></td>
                    <td class="small"><?= e($reportTypes[$schedule['report_type']] ?? $schedule['report_type']) ?></td>
                    <td class="text-uppercase small"><?= e($schedule['format']) ?></td>
                    <td class="small text-muted"><?= e(str_limit($schedule['recipients'], 36)) ?></td>
                    <td class="small text-muted"><?= e($schedule['last_run_at'] ? time_ago($schedule['last_run_at']) : 'never') ?></td>
                    <td><span class="badge <?= (int) $schedule['is_active'] ? 'success' : 'secondary' ?>"><?= (int) $schedule['is_active'] ? 'Active' : 'Paused' ?></span></td>
                    <td class="text-end">
                        <div class="d-flex gap-1 justify-content-end">
                            <form method="post" class="m-0">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="toggle_schedule">
                                <input type="hidden" name="id" value="<?= (int) $schedule['id'] ?>">
                                <button class="btn btn-outline-secondary btn-sm btn-icon"><i class="fa-solid fa-power-off"></i></button>
                            </form>
                            <form method="post" class="m-0">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="delete_schedule">
                                <input type="hidden" name="id" value="<?= (int) $schedule['id'] ?>">
                                <button class="btn btn-outline-secondary btn-sm btn-icon text-danger" data-confirm="Delete this scheduled report?"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="panel-body border-top">
        <h3 class="section-title">New schedule</h3>
        <form method="post" action="<?= e(url('reports.php')) ?>" class="row g-3">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="create_schedule">
            <div class="col-md-4">
                <label class="form-label" for="schedule_name">Name</label>
                <input class="form-control" id="schedule_name" name="name" required maxlength="120" placeholder="Weekly summary">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="frequency">Frequency</label>
                <select class="form-select" id="frequency" name="frequency">
                    <option value="daily">Daily</option>
                    <option value="weekly" selected>Weekly</option>
                    <option value="monthly">Monthly</option>
                </select>
            </div>
            <div class="col-md-5">
                <label class="form-label" for="recipients">Recipients</label>
                <input class="form-control" id="recipients" name="recipients" required placeholder="you@example.com, team@example.com">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="report_type">Report</label>
                <select class="form-select" id="report_type" name="report_type">
                    <?php foreach ($reportTypes as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="format">Format</label>
                <select class="form-select" id="format" name="format">
                    <option value="csv">CSV</option>
                    <option value="xlsx">XLSX</option>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Websites</label>
                <div class="d-flex flex-wrap gap-3">
                    <?php foreach ($sites as $site): ?>
                        <label class="form-check d-flex align-items-center gap-2 m-0">
                            <input class="form-check-input" type="checkbox" name="sites[]" value="<?= (int) $site['id'] ?>">
                            <span class="form-check-label small"><?= e($site['name']) ?></span>
                        </label>
                    <?php endforeach; ?>
                    <span class="tiny text-muted d-block">Leave all unchecked to include every website.</span>
                </div>
            </div>
            <div class="col-12">
                <button class="btn btn-primary btn-sm" type="submit"><i class="fa-solid fa-clock"></i> Create schedule</button>
                <span class="small text-muted ms-2">Requires the reports cron: <code>php cron/scheduled_reports.php</code></span>
            </div>
        </form>
    </div>
</div>

