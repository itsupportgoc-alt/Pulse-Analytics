<?php use App\Core\Csrf; ?>
<div class="auth-card">
    <h1>Create administrator</h1>
    <p class="lead">First-run setup. This page locks itself once an account exists.</p>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('setup.php')) ?>">
        <?= Csrf::field() ?>
        <div class="mb-3">
            <label class="form-label" for="name">Full name</label>
            <input type="text" class="form-control" id="name" name="name" value="<?= old('name') ?>" required maxlength="100">
        </div>
        <div class="mb-3">
            <label class="form-label" for="email">Email address</label>
            <input type="email" class="form-control" id="email" name="email" value="<?= old('email') ?>" required maxlength="190">
        </div>
        <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <input type="password" class="form-control" id="password" name="password" required minlength="10" autocomplete="new-password">
            <div class="form-text">At least 10 characters.</div>
        </div>
        <div class="mb-4">
            <label class="form-label" for="password_confirm">Confirm password</label>
            <input type="password" class="form-control" id="password_confirm" name="password_confirm" required minlength="10" autocomplete="new-password">
        </div>
        <button class="btn btn-primary w-100" type="submit">Create account</button>
    </form>
</div>
