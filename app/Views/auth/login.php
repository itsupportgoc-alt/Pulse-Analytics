<?php use App\Core\Csrf; ?>
<div class="auth-card">
    <h1>Sign in</h1>
    <p class="lead">Access your private multi-website analytics workspace.</p>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if (!empty($notice)): ?>
        <div class="alert alert-success"><?= e($notice) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('login.php')) ?>" autocomplete="on">
        <?= Csrf::field() ?>
        <div class="mb-3">
            <label class="form-label" for="email">Email address</label>
            <input type="email" class="form-control" id="email" name="email" value="<?= old('email') ?>" required autofocus autocomplete="username">
        </div>
        <div class="mb-4">
            <label class="form-label" for="password">Password</label>
            <input type="password" class="form-control" id="password" name="password" required autocomplete="current-password">
        </div>
        <button class="btn btn-primary w-100" type="submit">Sign in</button>
    </form>
</div>
