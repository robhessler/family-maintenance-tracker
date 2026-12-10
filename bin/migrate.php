<?php

declare(strict_types=1);

// Usage: php bin/migrate.php        Apply pending migrations (take a backup first in production).
//        php bin/migrate.php status Show the current schema version.

require __DIR__ . '/bootstrap.php';

use FMT\Storage\Database;
use FMT\Storage\Migrator;
use FMT\Support\Config;

$db = Database::fromConfig(Config::load());
$migrator = new Migrator($db, dirname(__DIR__) . '/database/migrations');

if (($argv[1] ?? '') === 'status') {
    echo 'Schema version: ' . $migrator->currentVersion() . PHP_EOL;
    exit(0);
}

$applied = $migrator->migrate();
echo $applied === [] ? "Nothing to apply.\n" : 'Applied: ' . implode(', ', $applied) . PHP_EOL;
