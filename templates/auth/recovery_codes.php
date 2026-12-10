<div class="card shadow-sm mx-auto auth-card"><div class="card-body p-4">
    <h1 class="h4 mb-3">Save your recovery codes</h1>
    <p>If you lose your phone, each of these codes lets you sign in once. <strong>They are shown only now.</strong> Print them or keep them in a password manager.</p>
    <ul class="list-unstyled recovery-codes font-monospace row">
        <?php foreach ($codes as $code): ?><li class="col-6 mb-1"><?= $e($code) ?></li><?php endforeach; ?>
    </ul>
    <a href="/" class="btn btn-primary w-100">I've saved them</a>
</div></div>
