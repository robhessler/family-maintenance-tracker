<?php

declare(strict_types=1);

// Usage: php bin/diagnose.php   Checks this host against the requirements. Exit code 1 on any FAIL.

require __DIR__ . '/bootstrap.php';

use FMT\Support\Config;
use FMT\Support\Diagnostics;

try {
    $config = Config::load();
} catch (Throwable) {
    $config = null;
}

$diag = new Diagnostics($config);
foreach ($diag->run() as [$status, $check, $detail]) {
    printf("%-5s %-42s %s\n", $status, $check, $detail);
}
exit($diag->hasFailures() ? 1 : 0);
