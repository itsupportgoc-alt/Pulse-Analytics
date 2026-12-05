<?php
use App\Analytics\DateRange;
use App\Core\Database;

/** @var DateRange $range */
$range = $range ?? DateRange::fromRequest($_GET);
$siteId = $siteId ?? ($_GET['site'] ?? 'all');
$sites = $sites ?? Database::all('SELECT id, name FROM websites ORDER BY name');
$showRange = $showRange ?? true;
$action = $action ?? current_page();
$hidden = $hidden ?? [];
?>
<form method="get" action="<?= e(url($action)) ?>" class="filter-bar" id="filterForm">
    <?php foreach ($hidden as $key => $value): ?>
        <input type="hidden" name="<?= e((string) $key) ?>" value="<?= e((string) $value) ?>">
    <?php endforeach; ?>
    <div class="filter-group">
        <label for="siteFilter">Website</label>
        <select name="site" id="siteFilter" class="form-select form-select-sm" data-autosubmit>
            <option value="all">All websites</option>
            <?php foreach ($sites as $site): ?>
                <option value="<?= (int) $site['id'] ?>" <?= (string) $siteId === (string) $site['id'] ? 'selected' : '' ?>>
                    <?= e($site['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php if ($showRange): ?>
        <div class="filter-group">
            <label for="rangeFilter">Date range</label>
            <select name="range" id="rangeFilter" class="form-select form-select-sm" data-autosubmit>
                <?php
                $presets = [
                    'today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days',
                    '30d' => 'Last 30 days', '90d' => 'Last 90 days', 'this_month' => 'This month',
                    'last_month' => 'Last month', 'custom' => 'Custom range',
                ];
                foreach ($presets as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $range->preset === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-group filter-custom" data-custom-range <?= $range->preset === 'custom' ? '' : 'hidden' ?>>
            <label for="fromFilter">From</label>
            <input type="date" class="form-control form-control-sm" name="from" id="fromFilter" value="<?= e($range->startDate) ?>" max="<?= e(today()) ?>">
        </div>
        <div class="filter-group filter-custom" data-custom-range <?= $range->preset === 'custom' ? '' : 'hidden' ?>>
            <label for="toFilter">To</label>
            <input type="date" class="form-control form-control-sm" name="to" id="toFilter" value="<?= e($range->endDate) ?>" max="<?= e(today()) ?>">
        </div>
        <button class="btn btn-primary btn-sm filter-apply" type="submit"><i class="fa-solid fa-filter"></i> Apply</button>
    <?php endif; ?>
    <div class="filter-note">
        <i class="fa-regular fa-calendar"></i> <?= e($range->label) ?>
    </div>
</form>
