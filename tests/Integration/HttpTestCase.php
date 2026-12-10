<?php

declare(strict_types=1);

namespace FMT\Tests\Integration;

use DateTimeImmutable;
use FMT\Auth\Totp;
use FMT\Http\App;
use FMT\Storage\Keyring;
use FMT\Support\Clock;
use FMT\Support\SinkMailer;

/**
 * End-to-end tests through the real HTTP kernel, database and templates.
 * Builds a household: Owner Alex, Adult Sam, Medical collaborator Jordan, all fully enrolled.
 */
abstract class HttpTestCase extends DatabaseTestCase
{
    protected App $app;
    protected SinkMailer $mail;
    /** @var array<string, string> email => TOTP secret */
    protected array $secrets = [];
    protected const PASSWORD = 'correct horse battery staple';

    protected function setUp(): void
    {
        parent::setUp();
        Clock::freeze(new DateTimeImmutable('2026-12-10 15:00:00'));
        $this->mail = new SinkMailer(null);
        $this->app = new App($this->db, Keyring::ephemeral(), $this->mail, 'https://fmt.example.invalid', dirname(__DIR__, 2) . '/templates', true);
    }

    protected function tearDown(): void
    {
        Clock::freeze(null);
        parent::tearDown();
    }

    /** Runs install and enrolls the Owner. Returns the Owner's signed-in browser. */
    protected function installOwner(): Browser
    {
        $path = $this->app->accounts->install('Test Household', 'Alex Owner', 'alex@example.invalid');
        return $this->acceptAndEnroll($path, 'alex@example.invalid');
    }

    /** Owner invites someone, they accept and enroll. Returns their signed-in browser. */
    protected function inviteAndEnroll(Browser $owner, string $name, string $email, string $role): Browser
    {
        $this->reauth($owner, 'alex@example.invalid');
        $owner->post('/users/invite', ['name' => $name, 'email' => $email, 'role' => $role]);
        self::assertSame('/users?msg=users.invited', $owner->location(), $owner->last->body);
        $mail = end($this->mail->sent);
        preg_match('#https://fmt\.example\.invalid(/invite/[A-Za-z0-9_-]+)#', $mail['body'], $m);
        return $this->acceptAndEnroll($m[1], $email);
    }

    protected function acceptAndEnroll(string $invitePath, string $email): Browser
    {
        $b = new Browser($this->app);
        self::assertSame(200, $b->get($invitePath)->status);
        $b->post($invitePath, ['password' => self::PASSWORD, 'password_confirm' => self::PASSWORD]);
        self::assertSame('/setup-2fa', $b->location());
        $page = $b->get('/setup-2fa');
        self::assertSame(1, preg_match('#<code class="secret-text">([A-Z2-7 ]+)</code>#', $page->body, $m), $page->status . substr(strip_tags($page->body), 0, 600));
        $this->secrets[$email] = str_replace(' ', '', $m[1]);
        $r = $b->post('/setup-2fa', ['code' => $this->code($email)]);
        self::assertSame(200, $r->status);
        self::assertStringContainsString('Save your recovery codes', $r->body);
        $this->advance(31); // the next code must come from a later time step
        return $b;
    }

    protected function login(string $email, ?Browser $b = null): Browser
    {
        $b ??= new Browser($this->app);
        $b->get('/login');
        $b->post('/login', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertSame('/login/code', $b->location(), $b->last->body);
        $b->get('/login/code');
        $b->post('/login/code', ['code' => $this->code($email)]);
        self::assertSame('/', $b->location());
        $this->advance(31);
        return $b;
    }

    protected function reauth(Browser $b, string $email): void
    {
        $b->get('/reauth?next=/');
        $b->post('/reauth', ['password' => self::PASSWORD, 'code' => $this->code($email), 'next' => '/']);
        self::assertSame('/', $b->location(), $b->last->body);
        $this->advance(31);
    }

    protected function code(string $email): string
    {
        return Totp::codeAt($this->secrets[$email], Totp::currentStep(Clock::now()->getTimestamp()));
    }

    protected function advance(int $seconds): void
    {
        Clock::freeze(Clock::now()->modify("+{$seconds} seconds"));
    }

    protected function userId(string $email): string
    {
        return $this->db->one('SELECT id FROM app_user WHERE email = ?', [$email])['id'];
    }
}
