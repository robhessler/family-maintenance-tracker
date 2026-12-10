<div class="card shadow-sm"><div class="card-body p-4">
    <h1 class="h4 mb-3"><?= $t('mfa.enroll_title') ?></h1>
    <p>Every account uses two-step sign-in. You'll need an authenticator app such as Google Authenticator, Microsoft Authenticator, 1Password or Aegis.</p>
    <?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= $t($error) ?></div><?php endif; ?>
    <ol>
        <li class="mb-2">Scan this code with the app:
            <div class="text-center my-2"><img class="qr-code" src="<?= $e($qr) ?>" alt="QR code for your authenticator app"></div>
            Can't scan? Enter this key instead: <code class="secret-text"><?= $e($secret) ?></code>
        </li>
        <li>Type the 6-digit code the app shows:</li>
    </ol>
    <form method="post" action="/setup-2fa">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input class="form-control mb-3" name="code" inputmode="numeric" pattern="[0-9 ]*" autocomplete="one-time-code" required aria-label="6-digit code">
        <button class="btn btn-primary w-100" type="submit">Turn on two-step sign-in</button>
    </form>
</div></div>
