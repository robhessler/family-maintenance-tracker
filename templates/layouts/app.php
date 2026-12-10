<!doctype html>
<html lang="en">
<head>
<?php require __DIR__ . '/head.php'; ?>
<title><?= $t('app.name') ?></title>
</head>
<body>
<nav class="navbar navbar-expand-md bg-body-tertiary border-bottom mb-4">
    <div class="container">
        <a class="navbar-brand" href="/"><i class="bi bi-tools" aria-hidden="true"></i> <?= $t('app.name') ?></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav" aria-controls="nav" aria-expanded="false" aria-label="Menu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="nav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link" href="/">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="/medical">Medical</a></li>
                <?php if (($me['role'] ?? '') === 'owner'): ?>
                    <li class="nav-item"><a class="nav-link" href="/users">People</a></li>
                <?php endif; ?>
                <li class="nav-item"><a class="nav-link" href="/account">Account</a></li>
            </ul>
            <span class="navbar-text me-3"><?= $e($me['display_name'] ?? '') ?></span>
            <form method="post" action="/logout" class="d-flex">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <button class="btn btn-outline-secondary btn-sm" type="submit">Sign out</button>
            </form>
        </div>
    </div>
</nav>
<main class="container pb-5">
    <?php if (!empty($flash)): ?><div class="alert alert-success" role="status"><?= $t($flash) ?></div><?php endif; ?>
    <?= $content ?>
</main>
</body>
</html>
