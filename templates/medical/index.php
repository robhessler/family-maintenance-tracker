<?php use FMT\Support\Uuid; ?>
<h1 class="h3 mb-4">Medical</h1>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= $t($error) ?></div><?php endif; ?>
<p class="text-body-secondary">Medical information is private to each person. Others see it only when that person shares it with them.</p>
<?php if ($profiles === []): ?>
    <p>No medical profiles to show yet.</p>
<?php else: ?>
    <div class="list-group mb-4">
        <?php foreach ($profiles as $p): ?>
            <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" href="/medical/<?= $e(Uuid::fromBytes($p['id'])) ?>">
                <?= $e($p['display_name']) ?>
                <span class="badge text-bg-secondary"><?= $e(['self' => 'You', 'representative' => 'You act for them', 'shared' => 'Shared with you'][$p['relation']]) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if ($canCreate): ?>
<div class="row g-4">
    <?php if (!$hasOwn): ?>
    <div class="col-md-6"><div class="card h-100"><div class="card-body">
        <h2 class="h5">Your own profile</h2>
        <p>Create your private medical profile. Only you can see it unless you share it.</p>
        <form method="post" action="/medical/claim">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <button class="btn btn-primary" type="submit">Create my profile</button>
        </form>
    </div></div></div>
    <?php endif; ?>
    <div class="col-md-6"><div class="card h-100"><div class="card-body">
        <h2 class="h5">Someone you look after</h2>
        <p>For a child or a dependant who doesn't have their own account. You'll be recorded as acting for them.</p>
        <form method="post" action="/medical/dependants">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <div class="mb-2"><label class="form-label" for="dname">Their name</label><input class="form-control" id="dname" name="name" required maxlength="120"></div>
            <div class="mb-3"><label class="form-label" for="basis">Why you act for them</label><input class="form-control" id="basis" name="basis" required maxlength="160" placeholder="e.g. parent of a minor"></div>
            <button class="btn btn-outline-primary" type="submit">Add profile</button>
        </form>
    </div></div></div>
</div>
<?php endif; ?>
