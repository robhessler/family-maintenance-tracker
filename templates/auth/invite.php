<div class="card shadow-sm"><div class="card-body p-4">
    <h1 class="h4 mb-3">Create your account</h1>
    <?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= $t($error) ?></div><?php endif; ?>
    <form method="post" action="/invite/<?= $e($token) ?>">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <div class="mb-3">
            <label class="form-label" for="password">Choose a password</label>
            <input class="form-control" id="password" name="password" type="password" autocomplete="new-password" minlength="12" required aria-describedby="pw-help">
            <div id="pw-help" class="form-text">At least 12 characters. A few random words work well.</div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="password_confirm">Type it again</label>
            <input class="form-control" id="password_confirm" name="password_confirm" type="password" autocomplete="new-password" required>
        </div>
        <button class="btn btn-primary w-100" type="submit">Continue to two-step sign-in</button>
    </form>
</div></div>
