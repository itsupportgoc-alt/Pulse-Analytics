<?php use App\Core\View; ?>
<?php View::partial('filters', ['range' => $range, 'siteId' => $_GET['site'] ?? 'all', 'showRange' => true]); ?>

<div class="panel">
    <div class="panel-head">
        <h2>Audit trail</h2>
        <span class="panel-sub"><?= format_number($total) ?> entries in <?= e($range->label) ?></span>
        <div class="panel-actions">
            <form method="get" action="<?= e(url('audit.php')) ?>" class="d-flex gap-2">
                <input type="hidden" name="range" value="<?= e($range->preset) ?>">
                <?php if ($range->preset === 'custom'): ?>
                    <input type="hidden" name="from" value="<?= e($range->startDate) ?>">
                    <input type="hidden" name="to" value="<?= e($range->endDate) ?>">
                <?php endif; ?>
                <input class="form-control form-control-sm" type="search" name="q" value="<?= e($search) ?>" placeholder="Search action, user, description…" style="min-width:240px">
                <button class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-magnifying-glass"></i></button>
            </form>
        </div>
    </div>
    <div class="table-wrap">
        <table class="table-modern">
            <thead><tr><th>When</th><th>User</th><th>Action</th><th>Entity</th><th>Description</th><th>IP</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="6"><div class="table-empty"><i class="fa-solid fa-shield-halved"></i>No audit entries for these filters.</div></td></tr><?php endif; ?>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="small text-nowrap"><?= e(format_datetime($row['created_at'], 'M j, H:i:s')) ?></td>
                    <td class="small"><?= $row['user_email'] ? e($row['user_name']) . '<div class="tiny text-muted">' . e($row['user_email']) . '</div>' : '<span class="text-muted">system</span>' ?></td>
                    <td><span class="badge <?= str_contains($row['action'], 'failed') ? 'danger' : (str_contains($row['action'], 'deleted') ? 'warning' : 'primary') ?>"><?= e(str_replace('_', ' ', $row['action'])) ?></span></td>
                    <td class="small text-muted"><?= e($row['entity_type'] ?: '—') ?><?= $row['entity_id'] ? ' #' . e($row['entity_id']) : '' ?></td>
                    <td class="small"><?= e($row['description'] ?: '') ?></td>
                    <td class="small text-muted"><?= e($row['ip_address'] ?: '—') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php View::partial('pagination', ['page' => $page, 'pages' => $pages]); ?>
</div>

<div class="panel">
    <div class="panel-head"><h2>Most frequent actions (30 days)</h2></div>
    <div class="panel-body">
        <div class="d-flex flex-wrap gap-2">
            <?php if (!$actions): ?><span class="text-muted small">No activity yet.</span><?php endif; ?>
            <?php foreach ($actions as $action): ?>
                <span class="badge secondary"><?= e(str_replace('_', ' ', $action['action'])) ?> · <?= (int) $action['total'] ?></span>
            <?php endforeach; ?>
        </div>
    </div>
</div>
