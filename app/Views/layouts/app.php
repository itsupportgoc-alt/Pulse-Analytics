<?php
use App\Core\Auth;
use App\Core\View;

security_headers();
$user = Auth::user();
$active = $active ?? '';
$pageTitle = $pageTitle ?? 'Dashboard';
$pageSubtitle = $pageSubtitle ?? '';
$appName = \App\Core\Settings::get('app_name', 'Pulse Analytics');
$nav = [
    ['dashboard', 'index.php', 'Dashboard Overview', 'fa-gauge-high'],
    ['websites', 'websites.php', 'All Websites', 'fa-globe'],
    ['realtime', 'realtime.php', 'Real-Time Visitors', 'fa-signal'],
    ['traffic', 'traffic.php', 'Traffic Analytics', 'fa-arrow-trend-up'],
    ['visitors', 'visitors.php', 'Visitor Analytics', 'fa-users'],
    ['pages', 'pages.php', 'Page Analytics', 'fa-file-lines'],
    ['behavior', 'behavior.php', 'User Behavior', 'fa-route'],
    ['conversions', 'conversions.php', 'Conversions & Goals', 'fa-bullseye'],
    ['monitoring', 'monitoring.php', 'Website Monitoring', 'fa-heart-pulse'],
    ['alerts', 'alerts.php', 'Alerts & Notifications', 'fa-bell'],
    ['reports', 'reports.php', 'Reports', 'fa-file-export'],
    ['install', 'install-tracking.php', 'Tracking Installation', 'fa-code'],
    ['settings', 'settings.php', 'Settings', 'fa-gear'],
    ['audit', 'audit.php', 'Audit Logs', 'fa-shield-halved'],
];
$openAlerts = 0;
try {
    $openAlerts = (int) \App\Core\Database::value('SELECT COUNT(*) FROM website_alerts WHERE is_resolved = 0');
} catch (\Throwable) {
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="<?= e(\App\Core\Csrf::token()) ?>">
    <title><?= e($pageTitle) ?> · <?= e($appName) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('img/app-icon.svg')) ?>">
    <link rel="icon" type="image/x-icon" href="<?= e(url('favicon.ico')) ?>">
    <link rel="apple-touch-icon" href="<?= e(asset('img/app-icon.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/fontawesome/all.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script>
        (function () {
            try {
                var theme = localStorage.getItem('pulse-theme');
                if (theme === 'dark' || (!theme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                    document.documentElement.setAttribute('data-theme', 'dark');
                }
            } catch (e) {}
        })();
    </script>
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <img class="brand-mark" src="<?= e(asset('img/app-icon.svg')) ?>" alt="<?= e($appName) ?>" width="34" height="34">
            <span class="brand-text"><?= e($appName) ?></span>
        </div>
        <nav class="sidebar-nav">
            <div class="nav-section">Analytics</div>
            <?php foreach (array_slice($nav, 0, 10) as $item): ?>
                <a class="nav-link <?= $active === $item[0] ? 'active' : '' ?>" href="<?= e(url($item[1])) ?>">
                    <i class="fa-solid <?= e($item[3]) ?>"></i>
                    <span><?= e($item[2]) ?></span>
                    <?php if ($item[0] === 'alerts' && $openAlerts > 0): ?>
                        <span class="nav-badge"><?= (int) $openAlerts ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
            <div class="nav-section">Manage</div>
            <?php foreach (array_slice($nav, 10) as $item): ?>
                <a class="nav-link <?= $active === $item[0] ? 'active' : '' ?>" href="<?= e(url($item[1])) ?>">
                    <i class="fa-solid <?= e($item[3]) ?>"></i>
                    <span><?= e($item[2]) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-footer">
            <div class="small text-muted">Signed in as</div>
            <div class="sidebar-user"><?= e($user['name'] ?? '') ?></div>
            <div class="tiny text-muted"><?= e($user['email'] ?? '') ?></div>
        </div>
    </aside>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="main">
        <header class="topbar">
            <button class="icon-btn sidebar-toggle" id="sidebarToggle" type="button" aria-label="Toggle navigation">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="page-heading">
                <h1><?= e($pageTitle) ?></h1>
                <?php if ($pageSubtitle !== ''): ?><p><?= e($pageSubtitle) ?></p><?php endif; ?>
            </div>
            <div class="topbar-actions">
                <button class="icon-btn" id="themeToggle" type="button" aria-label="Toggle dark mode" title="Toggle dark mode">
                    <i class="fa-solid fa-moon"></i>
                </button>
                <div class="dropdown">
                    <button class="user-chip" id="userMenuButton" type="button">
                        <span class="avatar"><?= e(mb_strtoupper(mb_substr($user['name'] ?? 'A', 0, 1))) ?></span>
                        <span class="user-chip-name"><?= e($user['name'] ?? '') ?></span>
                        <i class="fa-solid fa-chevron-down tiny"></i>
                    </button>
                    <div class="dropdown-menu align-end" id="userMenu">
                        <div class="dropdown-header">
                            <strong><?= e($user['name'] ?? '') ?></strong>
                            <span class="tiny text-muted"><?= e($user['email'] ?? '') ?> · <?= e(ucfirst($user['role'] ?? 'admin')) ?></span>
                        </div>
                        <a class="dropdown-item" href="<?= e(url('settings.php#account')) ?>"><i class="fa-solid fa-user"></i> My account</a>
                        <form method="post" action="<?= e(url('logout.php')) ?>" class="m-0">
                            <?= \App\Core\Csrf::field() ?>
                            <button class="dropdown-item danger" type="submit"><i class="fa-solid fa-right-from-bracket"></i> Sign out</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="content">
            <?php foreach (flashes() as $flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
                    <?= e($flash['message']) ?>
                    <button type="button" class="btn-close" data-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endforeach; ?>
            <?= $content ?>
        </main>

        <footer class="app-footer">
            <span><?= e($appName) ?> · centralised analytics for <?= (int) (\App\Core\Database::value('SELECT COUNT(*) FROM websites') ?: 0) ?> websites</span>
            <span class="text-muted">All statistics are aggregated from real visitor tracking data.</span>
        </footer>
    </div>
</div>

<script src="<?= e(asset('vendor/chart.umd.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script src="<?= e(asset('js/charts.js')) ?>"></script>
<?php foreach (($pageScripts ?? []) as $script): ?>
    <script src="<?= e(asset('js/' . $script)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
