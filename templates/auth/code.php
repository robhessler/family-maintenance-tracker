<div class="card shadow-sm"><div class="card-body p-4">
    <h1 class="h4 mb-3"><?= $t('mfa.title') ?></h1>
    <?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= $t($error) ?></div><?php endif; ?>
    <form method="post" action="/login/code">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <?php if (!empty($recovery)): ?>
            <input type="hidden" name="mode" value="recovery">
            <label class="form-label" for="code">Recovery code</label>
            <input class="form-control mb-3" id="code" name="code" autocomplete="off" required placeholder="XXXXX-XXXXX">
        <?php else: ?>
            <label class="form-label" for="code">6-digit code from your authenticator app</label>
            <input class="form-control mb-3" id="code" name="code" inputmode="numeric" pattern="[0-9 ]*" autocomplete="one-time-code" required autofocus>
        <?php endif; ?>
        <button class="btn btn-primary w-100" type="submit">Sign in</button>
    </form>
    <p class="mt-3 mb-0 text-center">
        <?php if (!empty($recovery)): ?><a href="/login/code">Use my authenticator app instead</a>
        <?php else: ?><a href="/login/code?recovery=1">Lost your phone? Use a recovery code</a><?php endif; ?>
    </p>
</div></div>
