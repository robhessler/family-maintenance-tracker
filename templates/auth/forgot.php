<div class="card shadow-sm"><div class="card-body p-4">
    <h1 class="h4 mb-3">Reset your password</h1>
    <?php if (!empty($sent)): ?>
        <div class="alert alert-info" role="status">If that address has an account, a reset link is on its way. It works for 60 minutes. You'll still need your authenticator app to sign in.</div>
    <?php else: ?>
        <form method="post" action="/forgot">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <label class="form-label" for="email">Email</label>
            <input class="form-control mb-3" id="email" name="email" type="email" autocomplete="username" required>
            <button class="btn btn-primary w-100" type="submit">Send reset link</button>
        </form>
    <?php endif; ?>
    <p class="mt-3 mb-0 text-center"><a href="/login">Back to sign in</a></p>
</div></div>
