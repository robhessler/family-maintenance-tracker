<?php

declare(strict_types=1);

// Usage: php bin/reset-mfa.php person@example.com
// For someone who lost BOTH their authenticator app and recovery codes. Command line only,
// so it needs control of the hosting account. Audited; the person is emailed; all their
// sign-ins end; they set up two-step sign-in again at next sign-in. It does not change their
// password or grant anyone access to their data. See docs/ACCOUNT_RECOVERY.md.

require __DIR__ . '/bootstrap.php';

use FMT\Auth\AccountService;
use FMT\Auth\RateLimiter;
use FMT\Storage\Database;
use FMT\Storage\Keyring;
use FMT\Support\Audit;
use FMT\Support\Config;
use FMT\Support\SmtpMailer;

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php bin/reset-mfa.php person@example.com\n");
    exit(2);
}
$config = Config::load();
$db = Database::fromConfig($config);
$keys = Keyring::load((string) $config->require('keys.path'));
$mailer = SmtpMailer::fromConfig($config);
(new AccountService($db, $keys, new RateLimiter($db, $keys), new Audit($db, $keys), $mailer, (string) $config->require('app.base_url')))->resetMfaFromCli($argv[1]);
echo "Two-step sign-in reset. The person has been notified and must set it up again at next sign-in.\n";
