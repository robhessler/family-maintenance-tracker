<!doctype html>
<html lang="en">
<head>
<?php require __DIR__ . '/head.php'; ?>
<title><?= $t('app.name') ?></title>
</head>
<body class="bg-body-tertiary">
<main class="container py-5">
    <div class="auth-card mx-auto">
        <p class="text-center fs-4 mb-4"><i class="bi bi-tools" aria-hidden="true"></i> <?= $t('app.name') ?></p>
        <?php if (!empty($flash)): ?><div class="alert alert-info" role="status"><?= $t($flash) ?></div><?php endif; ?>
        <?= $content ?>
    </div>
</main>
</body>
</html>
