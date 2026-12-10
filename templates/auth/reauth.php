<div class="card shadow-sm mx-auto auth-card"><div class="card-body p-4">
    <h1 class="h4 mb-3">Confirm it's you</h1>
    <p>This is a sensitive action, so please confirm your password and a code from your authenticator app.</p>
    <?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= $t($error) ?></div><?php endif; ?>
    <form method="post" action="/reauth">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="next" value="<?= $e($next) ?>">
        <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <div class="mb-3">
            <label class="form-label" for="code">6-digit code</label>
            <input class="form-control" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required>
        </div>
        <button class="btn btn-primary w-100" type="submit">Confirm</button>
    </form>
</div></div>
