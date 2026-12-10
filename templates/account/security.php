<h1 class="h3 mb-4">Account and security</h1>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= $t($error) ?></div><?php endif; ?>
<div class="row g-4">
    <div class="col-lg-6">
        <div class="card"><div class="card-body">
            <h2 class="h5">Change password</h2>
            <form method="post" action="/account/password">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <div class="mb-2"><label class="form-label" for="cp">Current password</label>
                    <input class="form-control" id="cp" name="current_password" type="password" autocomplete="current-password" required></div>
                <div class="mb-2"><label class="form-label" for="np">New password</label>
                    <input class="form-control" id="np" name="new_password" type="password" autocomplete="new-password" minlength="12" required></div>
                <div class="mb-3"><label class="form-label" for="np2">Type it again</label>
                    <input class="form-control" id="np2" name="new_password_confirm" type="password" autocomplete="new-password" required></div>
                <button class="btn btn-primary" type="submit">Change password</button>
            </form>
        </div></div>
    </div>
    <div class="col-lg-6">
        <div class="card mb-4"><div class="card-body">
            <h2 class="h5">Recovery codes</h2>
            <p><?= $e((string) $codesLeft) ?> unused codes left. Making new ones cancels the old ones.</p>
            <form method="post" action="/account/recovery-codes">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <button class="btn btn-outline-primary" type="submit">Make new recovery codes</button>
            </form>
        </div></div>
        <div class="card"><div class="card-body">
            <h2 class="h5">Where you're signed in</h2>
            <ul class="list-group list-group-flush mb-3">
                <?php foreach ($sessions as $s): ?>
                    <li class="list-group-item px-0">
                        <?= $e($s['user_agent'] ?: 'Unknown browser') ?>
                        <?php if ($s['id_hash'] === $currentHash): ?><span class="badge text-bg-success">This device</span><?php endif; ?>
                        <div class="small text-body-secondary">Last active <?= $e(substr($s['last_seen_at'], 0, 16)) ?> UTC</div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <form method="post" action="/account/sessions/end-others">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <button class="btn btn-outline-danger" type="submit">Sign out everywhere else</button>
            </form>
        </div></div>
    </div>
</div>
