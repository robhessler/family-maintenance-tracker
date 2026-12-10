<?php

declare(strict_types=1);

namespace FMT\Tests\Integration;

use FMT\Auth\AccountService;
use FMT\Auth\AuthException;
use FMT\Auth\RateLimiter;
use FMT\Storage\Keyring;
use FMT\Support\Audit;
use FMT\Support\Mailer;

final class MailFailureTest extends DatabaseTestCase
{
    public function testFailedInviteEmailCancelsTheInvite(): void
    {
        $keys = Keyring::ephemeral();
        $broken = new class implements Mailer {
            public function send(string $to, string $subject, string $textBody): void
            {
                throw new \RuntimeException('SMTP down');
            }
        };
        $accounts = new AccountService($this->db, $keys, new RateLimiter($this->db, $keys), new Audit($this->db, $keys), $broken, 'https://x.invalid');
        $accounts->install('H', 'Owner', 'owner@example.invalid');
        $owner = $this->db->one('SELECT id AS user_id, household_id FROM app_user');
        try {
            $accounts->invite($owner, 'Sam', 'sam@example.invalid', 'adult');
            self::fail('expected mail.send_failed');
        } catch (AuthException $e) {
            self::assertSame('mail.send_failed', $e->getMessage());
        }
        self::assertNull($this->db->one('SELECT 1 FROM app_user WHERE email = ?', ['sam@example.invalid']));
        // A security notice failing does not block the action.
        $this->db->run("UPDATE app_user SET status = 'active'");
        $accounts->requestPasswordReset('owner@example.invalid', '198.51.100.1');
        self::assertNotNull($this->db->one("SELECT 1 FROM auth_token WHERE purpose = 'password_reset'"));
    }
}
