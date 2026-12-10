<?php

declare(strict_types=1);

// Usage: php bin/seed-fixtures.php   Loads synthetic data into an EMPTY development database.
// Refuses to run when app.env is production.

require __DIR__ . '/bootstrap.php';
require dirname(__DIR__) . '/database/fixtures/SyntheticFixtures.php';

use FMT\Fixtures\SyntheticFixtures;
use FMT\Storage\Database;
use FMT\Support\Config;

$config = Config::load();
if ($config->get('app.env') === 'production') {
    fwrite(STDERR, "Refusing to load synthetic fixtures in production.\n");
    exit(1);
}
$db = Database::fromConfig($config);
if ((int) $db->one('SELECT COUNT(*) AS n FROM household')['n'] > 0) {
    fwrite(STDERR, "Database already has a household; fixtures need an empty database.\n");
    exit(1);
}
(new SyntheticFixtures($db))->load();
echo "Synthetic fixtures loaded.\n";
