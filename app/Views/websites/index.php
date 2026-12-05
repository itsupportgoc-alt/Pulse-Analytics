<?php
use App\Analytics\Geo;
use App\Analytics\Stats;
use App\Core\Csrf;

$statusLabels = ['active' => 'success', 'paused' => 'warning', 'archived' => 'secondary'];
?>
<?php foreach ($errors as $error): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endforeach; ?>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Connected websites</span><span class="kpi-icon"><i class="fa-solid fa-globe"></i></span></div>
        <div class="kpi-value"><?= (int) $totals['all'] ?></div>
        <div class="kpi-foot"><?= (int) $totals['active'] ?> active · <?= (int) $totals['tracking'] ?> tracking enabled</div>
    </div>
    <div class="kpi-card accent">
        <div class="kpi-top"><span class="kpi-label">Online</span><span class="kpi-icon"><i class="fa-solid fa-circle-check"></i></span></div>
        <div class="kpi-value"><?= (int) $online ?></div>
        <div class="kpi-foot">latest uptime check up</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Offline</span><span class="kpi-icon"><i class="fa-solid fa-circle-xmark"></i></span></div>
        <div class="kpi-value"><?= (int) $offline ?></div>
        <div class="kpi-foot"><?= (int) $unknown ?> awaiting first check</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Sessions (<?= e($range->label) ?>)</span><span class="kpi-icon"><i class="fa-solid fa-layer-group"></i></span></div>
        <div class="kpi-value"><?= format_number(array_sum(array_map(static fn ($s) => (int) $s['sessions'], $summaries))) ?></div>
        <div class="kpi-foot">across all monitored properties</div>
    </div>
</div>

<?php if ($showForm): ?>
<div class="panel">
    <div class="panel-head">
        <h2><?= $editing && !empty($editing['id']) ? 'Edit website' : 'Add a website' ?></h2>
        <div class="panel-actions"><a class="btn btn-outline-secondary btn-sm" href="<?= e(url('websites.php')) ?>">Cancel</a></div>
    </div>
    <div class="panel-body">
        <form method="post" action="<?= e(url('websites.php')) ?>" class="row g-3">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="<?= $editing && !empty($editing['id']) ? 'update' : 'create' ?>">
            <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">
            <div class="col-md-4">
                <label class="form-label" for="name">Website name</label>
                <input class="form-control" id="name" name="name" required maxlength="150" value="<?= e($editing['name'] ?? '') ?>" placeholder="My company blog">
            </div>
            <div class="col-md-5">
                <label class="form-label" for="url">Website URL</label>
                <input class="form-control" id="url" name="url" required maxlength="255" value="<?= e($editing['url'] ?? '') ?>" placeholder="https://example.com">
                <div class="form-text">The exact origin used for tracking validation (e.g. https://www.example.com).</div>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status">
                    <?php foreach (['active', 'paused', 'archived'] as $status): ?>
                        <option value="<?= $status ?>" <?= ($editing['status'] ?? 'active') === $status ? 'selected' : '' ?>><?= ucfirst($status) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="alert_email">Alert email (optional)</label>
                <input class="form-control" id="alert_email" name="alert_email" type="email" maxlength="190" value="<?= e($editing['alert_email'] ?? '') ?>" placeholder="ops@example.com">
            </div>
            <div class="col-md-8 d-flex align-items-end gap-4 flex-wrap pb-1">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="tracking_enabled" name="tracking_enabled" <?= (int) ($editing['tracking_enabled'] ?? 1) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="tracking_enabled">Tracking enabled</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="check_uptime" name="check_uptime" <?= (int) ($editing['check_uptime'] ?? 1) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="check_uptime">Include in uptime monitoring</label>
                </div>
                <?php if ($editing && !empty($editing['id'])): ?>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="regenerate_tracking" name="regenerate_tracking" value="1">
                        <label class="form-check-label" for="regenerate_tracking">Regenerate tracking id (breaks the old snippet)</label>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-12">
                <label class="form-label" for="notes">Internal notes</label>
                <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="2000"><?= e($editing['notes'] ?? '') ?></textarea>
            </div>
            <div class="col-12">
                <button class="btn btn-primary" type="submit"><?= $editing && !empty($editing['id']) ? 'Save changes' : 'Add website' ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="panel">
    <div class="panel-head">
        <h2>Websites</h2>
        <span class="panel-sub">Metrics: <?= e($range->label) ?></span>
        <div class="panel-actions">
            <a href="<?= e(url('reports.php')) ?>" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-scale-balanced"></i> Compare</a>
            <a href="<?= e(url('websites.php?new=1')) ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> Add website</a>
        </div>
    </div>
    <div class="table-wrap">
        <table class="table-modern">
            <thead>
                <tr>
                    <th>Website</th>
                    <th>Status</th>
                    <th>Tracking</th>
                    <th class="num">Sessions</th>
                    <th class="num">Visitors</th>
                    <th class="num">Page views</th>
                    <th>Last data</th>
                    <th>Uptime (30d)</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$summaries): ?>
                <tr><td colspan="9"><div class="table-empty"><i class="fa-solid fa-globe"></i>No websites yet. Add your first property to generate a tracking snippet.</div></td></tr>
            <?php endif; ?>
            <?php foreach ($summaries as $site):
                $health = $site['health'];
                $check = $site['latest_check'];
            ?>
                <tr>
                    <td>
                        <div class="site-chip">
                            <span class="site-favicon"><?= e(mb_strtoupper(mb_substr($site['name'], 0, 2))) ?></span>
                            <div>
                                <a href="<?= e(url('website.php?id=' . (int) $site['id'])) ?>"><?= e($site['name']) ?></a>
                                <div class="tiny text-muted"><?= e($site['domain']) ?></div>
                            </div>
                        </div>
                    </td>
                    <td><span class="badge <?= e($health['class']) ?>"><span class="dot"></span><?= e($health['label']) ?></span></td>
                    <td>
                        <?php if ((int) $site['tracking_enabled']): ?>
                            <?php if (!empty($site['tracking_verified_at'])): ?>
                                <span class="badge success"><i class="fa-solid fa-check"></i> Receiving</span>
                            <?php else: ?>
                                <span class="badge warning"><i class="fa-solid fa-clock"></i> Awaiting data</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="badge secondary">Disabled</span>
                        <?php endif; ?>
                    </td>
                    <td class="num strong"><?= format_number((int) $site['sessions']) ?></td>
                    <td class="num"><?= format_number((int) $site['uniques']) ?></td>
                    <td class="num"><?= format_number((int) $site['page_views']) ?></td>
                    <td class="small text-muted"><?= e(time_ago($site['last_event_at'])) ?></td>
                    <td>
                        <?php if ($site['uptime_pct'] !== null): ?>
                            <div class="d-flex align-items-center gap-2">
                                <div class="progress-thin"><span style="width: <?= (float) $site['uptime_pct'] ?>%; background: <?= $site['uptime_pct'] >= 99 ? 'var(--success)' : ($site['uptime_pct'] >= 95 ? 'var(--warning)' : 'var(--danger)') ?>"></span></div>
                                <span class="small"><?= e(number_format((float) $site['uptime_pct'], 1)) ?>%</span>
                            </div>
                        <?php else: ?>
                            <span class="text-muted small">No checks</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="d-flex gap-1 justify-content-end">
                            <a class="btn btn-outline-secondary btn-sm btn-icon" href="<?= e(url('website.php?id=' . (int) $site['id'])) ?>" title="View analytics"><i class="fa-solid fa-chart-line"></i></a>
                            <a class="btn btn-outline-secondary btn-sm btn-icon" href="<?= e(url('websites.php?edit=' . (int) $site['id'])) ?>" title="Edit"><i class="fa-solid fa-pen"></i></a>
                            <form method="post" class="m-0">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="toggle_tracking">
                                <input type="hidden" name="id" value="<?= (int) $site['id'] ?>">
                                <button class="btn btn-outline-secondary btn-sm btn-icon" title="<?= (int) $site['tracking_enabled'] ? 'Disable tracking' : 'Enable tracking' ?>">
                                    <i class="fa-solid <?= (int) $site['tracking_enabled'] ? 'fa-toggle-on' : 'fa-toggle-off' ?>"></i>
                                </button>
                            </form>
                            <?php if (\App\Core\Auth::isAdmin()): ?>
                            <form method="post" class="m-0">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $site['id'] ?>">
                                <button class="btn btn-outline-secondary btn-sm btn-icon text-danger" data-confirm="Delete <?= e($site['name']) ?> and ALL of its analytics data? This cannot be undone." title="Delete">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
