<h1 class="h3 mb-1"><?= $e($person['display_name']) ?></h1>
<p class="text-body-secondary">
    <?php if ($access['manage']): ?>You manage this profile.
    <?php elseif ($access['edit']): ?>Shared with you: you can view and edit.
    <?php else: ?>Shared with you: view only.<?php endif; ?>
</p>
<?php if ($access['manage']): ?>
    <a class="btn btn-outline-primary mb-4" href="/medical/<?= $e($uuid) ?>/sharing"><i class="bi bi-people" aria-hidden="true"></i> Sharing</a>
<?php endif; ?>
<div class="card"><div class="card-body">
    <h2 class="h5">Sections you can see</h2>
    <ul class="mb-2">
        <?php foreach ($visibleSections as $section): ?><li><?= $t('section.' . $section) ?></li><?php endforeach; ?>
    </ul>
    <p class="text-body-secondary mb-0">Medical records arrive in Stage 2.</p>
</div></div>
