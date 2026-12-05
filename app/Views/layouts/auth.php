<?php
security_headers();
$appName = \App\Core\Settings::get('app_name', 'Pulse Analytics');
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($pageTitle ?? 'Sign in') ?> · <?= e($appName) ?></title>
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
<body class="auth-body">
    <div class="auth-wrap">
        <div class="auth-brand">
            <img class="brand-mark" src="<?= e(asset('img/app-icon.svg')) ?>" alt="<?= e($appName) ?>" width="34" height="34">
            <span><?= e($appName) ?></span>
        </div>
        <?= $content ?>
        <p class="auth-foot">Private analytics workspace · Unauthorised access is prohibited.</p>
    </div>
    <script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
