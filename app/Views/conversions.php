<?php
use App\Analytics\Geo;
use App\Core\Csrf;
use App\Core\View;

$typeLabels = [
    'custom_event' => 'Custom event',
    'pageview' => 'Page view',
    'download' => 'Download',
    'outbound' => 'Outbound click',
    'session_duration' => 'Session duration (seconds)',
    'pages_per_session' => 'Pages per session',
];
?>
<?php View::partial('filters', ['range' => $range, 'siteId' => $_GET['site'] ?? 'all']); ?>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Conversions</span><span class="kpi-icon"><i class="fa-solid fa-bullseye"></i></span></div>
        <div class="kpi-value"><?= format_number($kpis['conversions']) ?></div>
        <div class="kpi-foot"><?= e($range->label) ?></div>
    </div>
    <div class="kpi-card accent">
        <div class="kpi-top"><span class="kpi-label">Conversion rate</span><span class="kpi-icon"><i class="fa-solid fa-percent"></i></span></div>
        <div class="kpi-value"><?= format_percent($kpis['conversion_rate']) ?></div>
        <div class="kpi-foot">of <?= format_number($kpis['sessions']) ?> sessions</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">Active goals</span><span class="kpi-icon"><i class="fa-solid fa-flag-checkered"></i></span></div>
        <div class="kpi-value"><?= count(array_filter($goals, static fn ($g) => (int) $g['conversions'] > 0)) ?> <span class="text-muted" style="font-size:15px">/ <?= count($goals) ?></span></div>
        <div class="kpi-foot">goals with at least one conversion</div>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="panel">
            <div class="panel-head"><h2>Goals</h2><span class="panel-sub">Conversions recorded for the selected range</span></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>Goal</th><th>Type</th><th>Match</th><th class="num">Conversions</th><th class="num">Visitors</th><th class="num">Value</th><th></th></tr></thead>
                    <tbody>
                    <?php if (!$goals): ?>
                        <tr><td colspan="7"><div class="table-empty"><i class="fa-solid fa-bullseye"></i>No goals yet. Create one on the right to start measuring conversions.</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($goals as $goal): ?>
                        <tr>
                            <td class="strong"><?= e($goal['name']) ?></td>
                            <td><span class="badge primary"><?= e($typeLabels[$goal['goal_type']] ?? $goal['goal_type']) ?></span></td>
                            <td class="path small"><?= e($goal['match_value'] ?: '—') ?></td>
                            <td class="num strong"><?= format_number((int) $goal['conversions']) ?></td>
                            <td class="num"><?= format_number((int) $goal['visitors']) ?></td>
                            <td class="num"><?= (float) $goal['total_value'] > 0 ? e(number_format((float) $goal['total_value'], 2)) : '—' ?></td>
                            <td class="text-end">
                                <div class="d-flex gap-1 justify-content-end">
                                    <form method="post" class="m-0">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?= (int) $goal['id'] ?>">
                                        <button class="btn btn-outline-secondary btn-sm btn-icon" title="Toggle"><i class="fa-solid fa-power-off"></i></button>
                                    </form>
                                    <form method="post" class="m-0">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $goal['id'] ?>">
                                        <button class="btn btn-outline-secondary btn-sm btn-icon text-danger" data-confirm="Delete this goal and its conversions?" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h2>Recent conversions</h2></div>
            <div class="table-wrap">
                <table class="table-modern">
                    <thead><tr><th>When</th><th>Website</th><th>Goal</th><th>Session</th><th class="num">Value</th></tr></thead>
                    <tbody>
                    <?php if (!$recent): ?><tr><td colspan="5"><div class="table-empty">No conversions in this range.</div></td></tr><?php endif; ?>
                    <?php foreach ($recent as $conversion): ?>
                        <tr>
                            <td class="small"><?= e(format_datetime($conversion['created_at'], 'M j, H:i')) ?></td>
                            <td class="small"><?= e($conversion['website_name']) ?></td>
                            <td class="small strong"><?= e($conversion['goal_name']) ?></td>
                            <td class="small"><span class="path"><?= e($conversion['entry_path'] ?: '—') ?></span> <?= e(Geo::flag($conversion['country'])) ?></td>
                            <td class="num"><?= $conversion['value'] !== null ? e(number_format((float) $conversion['value'], 2)) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="panel">
            <div class="panel-head"><h2>Create a goal</h2></div>
            <div class="panel-body">
                <form method="post" action="<?= e(url('conversions.php')) ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="create">
                    <div class="mb-3">
                        <label class="form-label" for="website_id">Website</label>
                        <select class="form-select" id="website_id" name="website_id" required>
                            <option value="">Select website…</option>
                            <?php foreach ($sites as $site): ?>
                                <option value="<?= (int) $site['id'] ?>" <?= (string) ($_GET['site'] ?? '') === (string) $site['id'] ? 'selected' : '' ?>><?= e($site['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="name">Goal name</label>
                        <input class="form-control" id="name" name="name" required maxlength="120" placeholder="Newsletter signup">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="goal_type">Goal type</label>
                        <select class="form-select" id="goal_type" name="goal_type" required>
                            <?php foreach ($goalTypes as $type): ?>
                                <option value="<?= e($type) ?>"><?= e($typeLabels[$type]) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="match_value">Match value</label>
                        <input class="form-control" id="match_value" name="match_value" maxlength="190" placeholder="newsletter_signup / /thank-you">
                        <div class="form-text">Event name, path fragment, or a number for duration / page-count goals.</div>
                    </div>
                    <button class="btn btn-primary w-100" type="submit"><i class="fa-solid fa-plus"></i> Create goal</button>
                </form>
            </div>
        </div>
        <div class="panel">
            <div class="panel-head"><h2>How goals match</h2></div>
            <div class="panel-body small text-muted">
                <p><strong>Custom event</strong> — matches <code>window.pulseEvent('name')</code>.</p>
                <p><strong>Page view</strong> — matches a path fragment on any page view.</p>
                <p><strong>Download / outbound</strong> — matches the clicked file or link.</p>
                <p class="mb-0"><strong>Duration / pages</strong> — evaluated when a session ends.</p>
            </div>
        </div>
    </div>
</div>
