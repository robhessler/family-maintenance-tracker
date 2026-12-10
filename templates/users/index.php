<?php use FMT\Support\Uuid; ?>
<h1 class="h3 mb-4">People in this household</h1>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= $t($error) ?></div><?php endif; ?>
<p class="text-body-secondary">As Owner you manage accounts. You can't see anyone's medical information, change their password, email or two-step sign-in, or sign in as them.</p>
<div class="table-responsive mb-4">
<table class="table align-middle">
    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
        <tr>
            <td><?= $e($u['display_name']) ?></td>
            <td><?= $e($u['email']) ?></td>
            <td><?= $t('role.' . $u['role']) ?></td>
            <td><?= $e(ucfirst($u['status'])) ?><?= $u['status'] === 'active' && $u['totp_enabled_at'] === null ? ' (setting up)' : '' ?></td>
            <td>
                <?php if ($u['status'] !== 'deactivated' && $u['id'] !== $me['user_id']): ?>
                <form method="post" action="/users/<?= $e(Uuid::fromBytes($u['id'])) ?>/deactivate">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <button class="btn btn-sm btn-outline-danger" type="submit">Deactivate</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<div class="card"><div class="card-body">
    <h2 class="h5">Invite someone</h2>
    <form method="post" action="/users/invite" class="row g-2 align-items-end">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <div class="col-md-4"><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" required maxlength="120"></div>
        <div class="col-md-4"><label class="form-label" for="email">Email</label><input class="form-control" id="email" name="email" type="email" required></div>
        <div class="col-md-2"><label class="form-label" for="role">Role</label>
            <select class="form-select" id="role" name="role">
                <option value="adult"><?= $t('role.adult') ?></option>
                <option value="medical_collaborator"><?= $t('role.medical_collaborator') ?></option>
            </select></div>
        <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Send invite</button></div>
    </form>
    <p class="form-text mb-0 mt-2">A medical collaborator (for example an outside caregiver) sees only the medical information people choose to share with them, and nothing else in the household.</p>
</div></div>
