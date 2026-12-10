<?php

declare(strict_types=1);

// Usage: php bin/install.php "Household name" "Owner name" owner@example.com
// First-run setup from the command line (proves control of the hosting account).
// Prints the Owner's one-time invite link; open it to set a password and two-step sign-in.

require __DIR__ . '/bootstrap.php';

use FMT\Auth\AccountService;
use FMT\Auth\AuthException;
use FMT\Auth\RateLimiter;
use FMT\Storage\Database;
use FMT\Storage\Keyring;
use FMT\Support\Audit;
use FMT\Support\Config;
use FMT\Support\SinkMailer;

if ($argc !== 4) {
    fwrite(STDERR, "Usage: php bin/install.php \"Household name\" \"Owner name\" owner@example.com\n");
    exit(2);
}
$config = Config::load();
$db = Database::fromConfig($config);
$keys = Keyring::load((string) $config->require('keys.path'));
$base = rtrim((string) $config->require('app.base_url'), '/');
$accounts = new AccountService($db, $keys, new RateLimiter($db, $keys), new Audit($db, $keys), new SinkMailer(null), $base);
try {
    $path = $accounts->install($argv[1], $argv[2], $argv[3]);
} catch (AuthException $e) {
    fwrite(STDERR, "Not installed: {$e->getMessage()}\n");
    exit(1);
}
echo "Installed. Open this link within 72 hours to finish setting up the Owner account:\n{$base}{$path}\n";
