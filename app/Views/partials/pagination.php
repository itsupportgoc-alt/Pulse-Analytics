<?php
/** @var int $page @var int $pages */
$page = $page ?? 1;
$pages = $pages ?? 1;
if ($pages <= 1) {
    return;
}
$build = static function (int $p): string {
    $query = $_GET;
    $query['page'] = $p;
    return url(current_page()) . '?' . http_build_query($query);
};
$start = max(1, $page - 2);
$end = min($pages, $page + 2);
?>
<nav class="pagination-wrap" aria-label="Pagination">
    <span class="text-muted small">Page <?= (int) $page ?> of <?= (int) $pages ?></span>
    <div class="pagination">
        <a class="page-btn <?= $page <= 1 ? 'disabled' : '' ?>" href="<?= e($build(max(1, $page - 1))) ?>"><i class="fa-solid fa-chevron-left"></i></a>
        <?php for ($p = $start; $p <= $end; $p++): ?>
            <a class="page-btn <?= $p === $page ? 'active' : '' ?>" href="<?= e($build($p)) ?>"><?= $p ?></a>
        <?php endfor; ?>
        <a class="page-btn <?= $page >= $pages ? 'disabled' : '' ?>" href="<?= e($build(min($pages, $page + 1))) ?>"><i class="fa-solid fa-chevron-right"></i></a>
    </div>
</nav>
