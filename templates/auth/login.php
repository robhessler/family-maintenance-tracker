<div class="card shadow-sm"><div class="card-body p-4">
    <h1 class="h4 mb-3"><?= $t('login.title') ?></h1>
    <?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= $t($error) ?></div><?php endif; ?>
    <form method="post" action="/login" novalidate>
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <div class="mb-3">
            <label class="form-label" for="email">Email</label>
            <input class="form-control" id="email" name="email" type="email" autocomplete="username" required value="<?= $e($email ?? '') ?>">
        </div>
        <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <button class="btn btn-primary w-100" type="submit">Continue</button>
    </form>
    <p class="mt-3 mb-0 text-center"><a href="/forgot">Forgot your password?</a></p>
</div></div>
