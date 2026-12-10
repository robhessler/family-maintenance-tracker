<h1 class="h3 mb-4">Welcome, <?= $e($me['display_name']) ?></h1>
<?php if ($codesLeft <= 3): ?>
    <div class="alert alert-warning" role="alert">You have <?= $e((string) $codesLeft) ?> recovery codes left. <a href="/account">Make new ones</a>.</div>
<?php endif; ?>
<div class="row g-3">
    <?php if ($canItems): ?>
    <div class="col-md-6"><div class="card h-100"><div class="card-body">
        <h2 class="h5"><i class="bi bi-house-gear" aria-hidden="true"></i> Vehicles, home and pets</h2>
        <p class="text-body-secondary mb-0">Arrives in Stage 3.</p>
    </div></div></div>
    <?php endif; ?>
    <div class="col-md-6"><div class="card h-100"><div class="card-body">
        <h2 class="h5"><i class="bi bi-heart-pulse" aria-hidden="true"></i> Medical</h2>
        <?php if (!$hasProfile && $canItems): ?>
            <p>You haven't set up your own medical profile yet.</p>
        <?php endif; ?>
        <a class="btn btn-outline-primary" href="/medical">Open medical</a>
    </div></div></div>
</div>
