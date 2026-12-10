<?php

declare(strict_types=1);

namespace FMT\Tests\Integration;

use FMT\Auth\Totp;
use FMT\Support\Clock;

/** AUTH-01, AUTH-02 and session behaviour, end to end. */
final class AuthFlowTest extends HttpTestCase
{
    public function testInstallInviteEnrollAndSignInRequireTotp(): void
    {
        $owner = $this->installOwner();
        self::assertSame(200, $owner->get('/')->status);

        $b = new Browser($this->app);
        $b->get('/login');
        $b->post('/login', ['email' => 'alex@example.invalid', 'password' => self::PASSWORD]);
        self::assertSame('/login/code', $b->location());
        // Password alone does not reach the app.
        $b->get('/');
        self::assertSame('/login/code', $b->location());
        $b->get('/medical');
        self::assertSame('/login/code', $b->location());
    }

    public function testWrongAndReplayedCodesAreRejected(): void
    {
        $this->installOwner();
        $b = new Browser($this->app);
        $b->get('/login');
        $b->post('/login', ['email' => 'alex@example.invalid', 'password' => self::PASSWORD]);
        $b->get('/login/code');
        self::assertSame(422, $b->post('/login/code', ['code' => '000000'])->status);

        $code = $this->code('alex@example.invalid');
        $b->post('/login/code', ['code' => $code]);
        self::assertSame('/', $b->location());

        // Same code again, inside its 30-second window, from a new sign-in: rejected.
        $c = new Browser($this->app);
        $c->get('/login');
        $c->post('/login', ['email' => 'alex@example.invalid', 'password' => self::PASSWORD]);
        $c->get('/login/code');
        self::assertSame(422, $c->post('/login/code', ['code' => $code])->status);
    }

    public function testTooManyWrongCodesAreThrottled(): void
    {
        $this->installOwner();
        $b = new Browser($this->app);
        $b->get('/login');
        $b->post('/login', ['email' => 'alex@example.invalid', 'password' => self::PASSWORD]);
        $b->get('/login/code');
        $statuses = [];
        for ($i = 0; $i < 8; $i++) {
            $statuses[] = $b->post('/login/code', ['code' => '000000'])->status;
        }
        self::assertContains(429, $statuses);
        // Even the right code is refused while blocked.
        self::assertSame(429, $b->post('/login/code', ['code' => $this->code('alex@example.invalid')])->status);
    }

    public function testWrongPasswordsAreThrottledAndDoNotRevealAccounts(): void
    {
        $this->installOwner();
        $b = new Browser($this->app);
        $b->get('/login');
        $known = $b->post('/login', ['email' => 'alex@example.invalid', 'password' => 'wrong password here'])->body;
        $unknown = $b->post('/login', ['email' => 'nobody@example.invalid', 'password' => 'wrong password here'])->body;
        self::assertStringContainsString('did not match an active account', $known);
        self::assertStringContainsString('did not match an active account', $unknown);
        $statuses = [];
        for ($i = 0; $i < 10; $i++) {
            $statuses[] = $b->post('/login', ['email' => 'alex@example.invalid', 'password' => 'wrong password here'])->status;
        }
        self::assertContains(429, $statuses);
    }

    public function testRecoveryCodeWorksOnceAndNotifies(): void
    {
        $this->installOwner();
        $codes = $this->app->accounts->regenerateRecoveryCodes($this->userId('alex@example.invalid'));
        foreach ([true, false] as $expected) {
            $b = new Browser($this->app);
            $b->get('/login');
            $b->post('/login', ['email' => 'alex@example.invalid', 'password' => self::PASSWORD]);
            $b->get('/login/code?recovery=1');
            $b->post('/login/code', ['mode' => 'recovery', 'code' => strtolower($codes[0])]);
            self::assertSame($expected, $b->location() === '/');
        }
        self::assertStringContainsString('recovery code was used', end($this->mail->sent)['subject']);
    }

    public function testPasswordResetDoesNotBypassTotpAndEndsSessions(): void
    {
        $owner = $this->installOwner();
        $anon = new Browser($this->app);
        $anon->get('/forgot');
        $anon->post('/forgot', ['email' => 'alex@example.invalid']);
        preg_match('#(/reset/[A-Za-z0-9_-]+)#', end($this->mail->sent)['body'], $m);
        $anon->get($m[1]);
        $new = 'a completely new passphrase';
        $anon->post($m[1], ['password' => $new, 'password_confirm' => $new]);
        self::assertSame('/login?msg=password.reset_done', $anon->location());

        // The old browser is signed out.
        $owner->get('/');
        self::assertSame('/login', $owner->location());

        // New password still needs the authenticator code.
        $anon->get('/login');
        $anon->post('/login', ['email' => 'alex@example.invalid', 'password' => $new]);
        self::assertSame('/login/code', $anon->location());
        $anon->get('/');
        self::assertSame('/login/code', $anon->location());

        // The link works once.
        self::assertSame(410, $anon->get($m[1])->status);
    }

    public function testResetRequestForUnknownEmailLooksTheSame(): void
    {
        $this->installOwner();
        $b = new Browser($this->app);
        $b->get('/forgot');
        $known = $b->post('/forgot', ['email' => 'alex@example.invalid'])->body;
        $count = count($this->mail->sent);
        $unknown = $b->post('/forgot', ['email' => 'nobody@example.invalid'])->body;
        self::assertSame($known, $unknown);
        self::assertCount($count, $this->mail->sent);
    }

    public function testSessionTokenChangesAfterSecondFactor(): void
    {
        $this->installOwner();
        $b = new Browser($this->app);
        $b->get('/login');
        $b->post('/login', ['email' => 'alex@example.invalid', 'password' => self::PASSWORD]);
        $partial = $b->cookies['fmt_session'];
        $b->get('/login/code');
        $b->post('/login/code', ['code' => $this->code('alex@example.invalid')]);
        self::assertNotSame($partial, $b->cookies['fmt_session']);
        // The partial token is dead.
        $old = new Browser($this->app);
        $old->cookies['fmt_session'] = $partial;
        $old->get('/');
        self::assertSame('/login', $old->location());
    }

    public function testIdleSessionsExpire(): void
    {
        $owner = $this->installOwner();
        $this->advance(31 * 60);
        $owner->get('/');
        self::assertSame('/login', $owner->location());
    }

    public function testFormsWithoutCsrfTokenAreRejected(): void
    {
        $owner = $this->installOwner();
        self::assertSame(419, $owner->post('/account/sessions/end-others', ['_csrf' => 'forged'])->status);
        self::assertSame(419, (new Browser($this->app))->post('/login', ['email' => 'alex@example.invalid', 'password' => self::PASSWORD], false)->status);
    }

    public function testSignOutEverywhereElse(): void
    {
        $a = $this->installOwner();
        $b = $this->login('alex@example.invalid');
        $a->get('/account');
        $a->post('/account/sessions/end-others');
        self::assertSame(200, $a->get('/')->status);
        $b->get('/');
        self::assertSame('/login', $b->location());
    }

    public function testDeactivatedUserIsSignedOutImmediately(): void
    {
        $owner = $this->installOwner();
        $sam = $this->inviteAndEnroll($owner, 'Sam Adult', 'sam@example.invalid', 'adult');
        $this->reauth($owner, 'alex@example.invalid');
        $owner->get('/users');
        $owner->post('/users/' . \FMT\Support\Uuid::fromBytes($this->userId('sam@example.invalid')) . '/deactivate');
        self::assertSame('/users?msg=users.deactivated', $owner->location());
        $sam->get('/');
        self::assertSame('/login', $sam->location());
    }

    public function testOwnerCannotInviteAnotherOwnerOrUseUnknownRoles(): void
    {
        $owner = $this->installOwner();
        $this->reauth($owner, 'alex@example.invalid');
        $owner->get('/users');
        foreach (['owner', 'child', 'guest', 'admin'] as $role) {
            self::assertSame(422, $owner->post('/users/invite', ['name' => 'X', 'email' => "x-{$role}@example.invalid", 'role' => $role])->status);
        }
    }

    public function testSecurityHeadersOnEveryResponse(): void
    {
        $r = (new Browser($this->app))->get('/login');
        self::assertStringContainsString("script-src 'self'", $r->headers['Content-Security-Policy']);
        self::assertSame('DENY', $r->headers['X-Frame-Options']);
        self::assertSame('no-store', $r->headers['Cache-Control']);
    }

    public function testTotpMatchesRfc6238Vectors(): void
    {
        // RFC 6238 appendix B, SHA-1 seed "12345678901234567890", truncated to 6 digits.
        $secret = Totp::base32Encode('12345678901234567890');
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037'] as $time => $code) {
            self::assertSame($code, Totp::codeAt($secret, Totp::currentStep($time)));
        }
        self::assertNotNull(Clock::now());
    }
}
