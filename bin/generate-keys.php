<?php

declare(strict_types=1);

// Usage: php bin/generate-keys.php   Creates keys.json in the configured keys.path (once).
// Keep a secure offline copy: without it, encrypted data cannot be recovered from backups.

require __DIR__ . '/bootstrap.php';

use FMT\Storage\Keyring;
use FMT\Support\Config;

$dir = (string) Config::load()->require('keys.path');
Keyring::generate($dir);
echo "Keys written to {$dir}/keys.json (mode 0600). Store an offline copy somewhere safe.\n";
