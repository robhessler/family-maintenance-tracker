<?php use FMT\Support\Uuid; ?>
<h1 class="h3 mb-1">Sharing: <?= $e($person['display_name']) ?></h1>
<p class="text-body-secondary">Only people you list here can see this medical information. Removing access works immediately; anything they already printed or downloaded can't be taken back.</p>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= $t($error) ?></div><?php endif; ?>
<h2 class="h5 mt-4">Who has access</h2>
<?php if ($grants === []): ?><p>Nobody else.</p><?php endif; ?>
<ul class="list-group mb-4">
    <?php foreach ($grants as $g): ?>
        <li class="list-group-item d-flex justify-content-between align-items-start <?= $g['active'] ? '' : 'text-body-secondary' ?>">
            <div>
                <strong><?= $e($g['grantee_name']) ?></strong>:
                <?= $g['can_edit'] ? 'view and edit' : 'view only' ?>,
                <?= $g['scope_type'] === 'timeline' ? 'everything' : $e(implode(', ', array_map(static fn ($s) => FMT\Support\Lang::get('section.' . $s), $g['sections']))) ?>
                <?php if ($g['can_download']): ?>, may download<?php endif; ?>
                <?php if ($g['can_offline']): ?>, may keep offline<?php endif; ?>
                <div class="small">
                    <?php if ($g['revoked_at'] !== null): ?>Removed <?= $e(substr($g['revoked_at'], 0, 10)) ?>
                    <?php elseif ($g['expires_at'] !== null): ?><?= $g['active'] ? 'Until' : 'Expired' ?> <?= $e((new DateTimeImmutable($g['expires_at']))->modify('-1 day')->format('Y-m-d')) ?>
                    <?php else: ?>No end date<?php endif; ?>
                </div>
            </div>
            <?php if ($g['active']): ?>
            <form method="post" action="/medical/<?= $e($uuid) ?>/sharing/<?= $e(Uuid::fromBytes($g['id'])) ?>/revoke">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <button class="btn btn-sm btn-outline-danger" type="submit">Remove access</button>
            </form>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ul>
<?php if ($grantees === []): ?>
    <p class="text-body-secondary">There's nobody else to share with yet. The household Owner can invite people from the People page.</p>
<?php else: ?>
<div class="card"><div class="card-body">
    <h2 class="h5">Share with someone</h2>
    <form method="post" action="/medical/<?= $e($uuid) ?>/sharing">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <div class="mb-3"><label class="form-label" for="grantee">Person</label>
            <select class="form-select" id="grantee" name="grantee" required>
                <?php foreach ($grantees as $u): ?><option value="<?= $e(Uuid::fromBytes($u['id'])) ?>"><?= $e($u['display_name']) ?> (<?= $t('role.' . $u['role']) ?>)</option><?php endforeach; ?>
            </select></div>
        <fieldset class="mb-3">
            <legend class="form-label fs-6">What they can see</legend>
            <div class="form-check"><input class="form-check-input" type="radio" name="scope" id="scope-all" value="timeline"><label class="form-check-label" for="scope-all">Everything</label></div>
            <div class="form-check"><input class="form-check-input" type="radio" name="scope" id="scope-some" value="sections" checked><label class="form-check-label" for="scope-some">Only these sections:</label></div>
            <div class="row ms-3">
                <?php foreach ($sections as $s): ?>
                    <div class="col-sm-6 form-check"><input class="form-check-input" type="checkbox" name="sections[]" value="<?= $e($s) ?>" id="sec-<?= $e($s) ?>"><label class="form-check-label" for="sec-<?= $e($s) ?>"><?= $t('section.' . $s) ?></label></div>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <fieldset class="mb-3">
            <legend class="form-label fs-6">What they can do</legend>
            <div class="form-check"><input class="form-check-input" type="checkbox" checked disabled id="can-view"><label class="form-check-label" for="can-view">View</label></div>
            <div class="form-check"><input class="form-check-input" type="checkbox" name="can_edit" value="1" id="can-edit"><label class="form-check-label" for="can-edit">Edit</label></div>
            <div class="form-check"><input class="form-check-input" type="checkbox" name="can_download" value="1" id="can-dl"><label class="form-check-label" for="can-dl">Download and print documents</label></div>
            <div class="form-check"><input class="form-check-input" type="checkbox" name="can_offline" value="1" id="can-off"><label class="form-check-label" for="can-off">Keep a copy on their phone for offline use</label></div>
        </fieldset>
        <div class="mb-3"><label class="form-label" for="expires">End date (optional)</label><input class="form-control" type="date" id="expires" name="expires_on"></div>
        <button class="btn btn-primary" type="submit">Share</button>
    </form>
</div></div>
<?php endif; ?>
