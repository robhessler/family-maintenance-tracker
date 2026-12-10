<?php

declare(strict_types=1);

namespace FMT\Auth;

use FMT\Http\HttpError;
use FMT\Storage\Database;
use FMT\Storage\Keyring;
use FMT\Support\Audit;
use FMT\Support\Clock;
use FMT\Support\Mailer;
use FMT\Support\Uuid;

/**
 * Accounts: installation, invitations, sign-in with mandatory TOTP, recovery codes,
 * password reset (never bypasses TOTP), re-authentication and deactivation.
 * There is no impersonation and no administrative path to another person's credentials.
 */
final class AccountService
{
    public const INVITE_HOURS = 72;
    public const RESET_MINUTES = 60;
    public const RECOVERY_CODES = 10;

    public function __construct(
        private readonly Database $db,
        private readonly Keyring $keys,
        private readonly RateLimiter $limiter,
        private readonly Audit $audit,
        private readonly Mailer $mailer,
        private readonly string $baseUrl,
        private readonly string $appName = 'Family Maintenance Tracker',
    ) {
    }

    // ------------------------------------------------------------------ installation & invites

    /** CLI-only first-run setup. Returns the Owner's invite link. */
    public function install(string $householdName, string $ownerName, string $ownerEmail, string $timezone = 'America/Toronto'): string
    {
        return $this->db->transaction(function () use ($householdName, $ownerName, $ownerEmail, $timezone): string {
            if ($this->db->one('SELECT 1 FROM household LIMIT 1') !== null) {
                throw new AuthException('install.already_installed');
            }
            $h = Uuid::toBytes(Uuid::v7());
            $now = Clock::sqlNow();
            $this->db->run('INSERT INTO household (id, name, timezone, install_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)', [$h, $householdName, $timezone, Uuid::toBytes(Uuid::v7()), $now, $now]);
            $owner = $this->createUser($h, $ownerName, $ownerEmail, 'owner');
            $this->audit->log('install', $h, null, 'user', $owner);
            return $this->issueToken($owner, 'invite', self::INVITE_HOURS * 60);
        });
    }

    /** Owner invites an adult or a medical collaborator. Returns the new user id. */
    public function invite(array $actor, string $name, string $email, string $role): string
    {
        if (!in_array($role, ['adult', 'medical_collaborator'], true)) {
            throw new AuthException('users.invalid_role');
        }
        $email = self::normalizeEmail($email);
        if ($email === null || trim($name) === '') {
            throw new AuthException('users.invalid_details');
        }
        return $this->db->transaction(function () use ($actor, $name, $email, $role): string {
            if ($this->db->one('SELECT 1 FROM app_user WHERE email = ?', [$email]) !== null) {
                throw new AuthException('users.email_taken');
            }
            $userId = $this->createUser($actor['household_id'], $name, $email, $role);
            $path = $this->issueToken($userId, 'invite', self::INVITE_HOURS * 60);
            $this->sendOrFail($email, "You're invited to {$this->appName}", "Hello {$name},\n\nYou've been invited to {$this->appName}. Set up your account here (link valid for 72 hours):\n\n{$this->baseUrl}{$path}\n\nIf you weren't expecting this, ignore this email.");
            $this->audit->log('user_invite', $actor['household_id'], $actor['user_id'], 'user', $userId, null, $role);
            return $userId;
        });
    }

    /** Accepting an invite proves the email address and sets the password. Returns the user row. */
    public function acceptInvite(string $token, string $password, string $ip): array
    {
        $this->limiter->check('token', $ip);
        if (($err = PasswordHasher::validate($password)) !== null) {
            throw new AuthException($err);
        }
        return $this->withTokenLimit($ip, fn (): array => $this->db->transaction(function () use ($token, $password, $ip): array {
            $row = $this->consumeToken($token, 'invite', $ip);
            $user = $this->db->one('SELECT * FROM app_user WHERE id = ? FOR UPDATE', [$row['user_id']]);
            if ($user === null || $user['status'] !== 'invited') {
                throw new AuthException('token.invalid');
            }
            $now = Clock::sqlNow();
            $this->db->run(
                "UPDATE app_user SET password_hash = ?, password_changed_at = ?, email_verified_at = ?, status = 'active', updated_at = ? WHERE id = ?",
                [PasswordHasher::hash($password), $now, $now, $now, $user['id']],
            );
            $this->audit->log('invite_accept', $user['household_id'], $user['id'], 'user', $user['id'], $ip);
            return $this->db->one('SELECT * FROM app_user WHERE id = ?', [$user['id']]);
        }));
    }

    // ------------------------------------------------------------------ sign-in

    /**
     * Step 1: password. Returns the user row on success. Messages never reveal whether the
     * email exists, and unknown emails cost the same time as known ones.
     */
    public function checkPassword(string $email, string $password, string $ip): array
    {
        $this->limiter->check('login_ip', $ip);
        $norm = self::normalizeEmail($email) ?? mb_strtolower(trim($email));
        $this->limiter->check('login_account', $norm);
        $user = $this->db->one('SELECT * FROM app_user WHERE email = ?', [$norm]);
        if ($user === null || $user['password_hash'] === null) {
            PasswordHasher::burn($password);
            $this->fail('login_fail', $user, $ip, ['login_ip' => $ip, 'login_account' => $norm]);
        }
        if (!PasswordHasher::verify($password, $user['password_hash']) || $user['status'] !== 'active') {
            $this->fail('login_fail', $user, $ip, ['login_ip' => $ip, 'login_account' => $norm]);
        }
        if (PasswordHasher::needsRehash($user['password_hash'])) {
            $this->db->run('UPDATE app_user SET password_hash = ? WHERE id = ?', [PasswordHasher::hash($password), $user['id']]);
        }
        $this->limiter->clear('login_account', $norm);
        $this->audit->log('login_password_ok', $user['household_id'], $user['id'], null, null, $ip);
        return $user;
    }

    /** Step 2: TOTP code. Rejects replayed codes. */
    public function verifyTotp(string $userId, string $code, string $ip): bool
    {
        $this->limiter->check('mfa', $userId);
        return $this->db->transaction(function () use ($userId, $code, $ip): bool {
            $user = $this->db->one('SELECT * FROM app_user WHERE id = ? FOR UPDATE', [$userId]);
            if ($user === null || $user['totp_secret_enc'] === null) {
                return false;
            }
            $secret = $this->keys->decrypt($user['totp_secret_enc'], 'totp:' . $userId);
            $step = Totp::verify($secret, $code, Clock::now()->getTimestamp(), $user['totp_last_step'] !== null ? (int) $user['totp_last_step'] : null);
            if ($step === null) {
                $this->limiter->hit('mfa', $userId);
                $this->audit->log('mfa_fail', $user['household_id'], $userId, null, null, $ip);
                return false;
            }
            $this->db->run('UPDATE app_user SET totp_last_step = ? WHERE id = ?', [$step, $userId]);
            $this->limiter->clear('mfa', $userId);
            return true;
        });
    }

    /** Alternative step 2: a single-use recovery code. */
    public function useRecoveryCode(string $userId, string $code, string $ip): bool
    {
        $this->limiter->check('recovery', $userId);
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
        return $this->db->transaction(function () use ($userId, $code, $ip): bool {
            $rows = $this->db->all('SELECT id, code_hash FROM recovery_code WHERE user_id = ? AND used_at IS NULL FOR UPDATE', [$userId]);
            foreach ($rows as $row) {
                if ($code !== '' && password_verify($code, $row['code_hash'])) {
                    $this->db->run('UPDATE recovery_code SET used_at = ? WHERE id = ?', [Clock::sqlNow(), $row['id']]);
                    $user = $this->db->one('SELECT household_id, email, display_name FROM app_user WHERE id = ?', [$userId]);
                    $left = count($rows) - 1;
                    $this->audit->log('recovery_code_used', $user['household_id'], $userId, null, null, $ip, "{$left} left");
                    $this->notify($user['email'], "A recovery code was used on your {$this->appName} account", "Hello {$user['display_name']},\n\nA recovery code was just used to sign in to your account. You have {$left} codes left.\n\nIf this wasn't you, contact your household's Owner and change your password straight away.");
                    return true;
                }
            }
            $this->limiter->hit('recovery', $userId);
            $u = $this->db->one('SELECT household_id FROM app_user WHERE id = ?', [$userId]);
            $this->audit->log('recovery_code_fail', $u['household_id'] ?? null, $userId, null, null, $ip);
            return false;
        });
    }

    // ------------------------------------------------------------------ TOTP enrollment

    public function newTotpSecret(): string
    {
        return Totp::generateSecret();
    }

    /** Activates TOTP only after the user proves possession. Returns fresh recovery codes. */
    public function completeEnrollment(string $userId, string $secret, string $code, string $ip): array
    {
        $step = Totp::verify($secret, $code, Clock::now()->getTimestamp(), null);
        if ($step === null) {
            $this->limiter->hit('mfa', $userId);
            throw new AuthException('mfa.code_wrong');
        }
        return $this->db->transaction(function () use ($userId, $secret, $step, $ip): array {
            $user = $this->db->one('SELECT household_id FROM app_user WHERE id = ? FOR UPDATE', [$userId]);
            $now = Clock::sqlNow();
            $this->db->run(
                'UPDATE app_user SET totp_secret_enc = ?, totp_key_version = ?, totp_enabled_at = ?, totp_last_step = ?, updated_at = ? WHERE id = ?',
                [$this->keys->encrypt($secret, 'totp:' . $userId), $this->keys->currentVersion(), $now, $step, $now, $userId],
            );
            $this->audit->log('mfa_enrolled', $user['household_id'], $userId, null, null, $ip);
            return $this->regenerateRecoveryCodes($userId);
        });
    }

    /** @return list<string> plaintext codes, shown once */
    public function regenerateRecoveryCodes(string $userId): array
    {
        return $this->db->transaction(function () use ($userId): array {
            $this->db->run('DELETE FROM recovery_code WHERE user_id = ?', [$userId]);
            $codes = [];
            for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
                $raw = strtoupper(substr(Totp::base32Encode(random_bytes(10)), 0, 10));
                $codes[] = substr($raw, 0, 5) . '-' . substr($raw, 5);
                $this->db->run('INSERT INTO recovery_code (user_id, code_hash, created_at) VALUES (?, ?, ?)', [$userId, password_hash($raw, PASSWORD_DEFAULT), Clock::sqlNow()]);
            }
            return $codes;
        });
    }

    public function remainingRecoveryCodes(string $userId): int
    {
        return (int) $this->db->one('SELECT COUNT(*) AS n FROM recovery_code WHERE user_id = ? AND used_at IS NULL', [$userId])['n'];
    }

    // ------------------------------------------------------------------ password reset & change

    /** Always behaves the same whether or not the email exists. */
    public function requestPasswordReset(string $email, string $ip): void
    {
        $this->limiter->check('reset_request', $ip);
        $this->limiter->hit('reset_request', $ip);
        $norm = self::normalizeEmail($email);
        if ($norm === null) {
            return;
        }
        $user = $this->db->one("SELECT * FROM app_user WHERE email = ? AND status = 'active'", [$norm]);
        if ($user === null) {
            return;
        }
        $path = $this->issueToken($user['id'], 'password_reset', self::RESET_MINUTES);
        $this->notify($norm, "Reset your {$this->appName} password", "Hello {$user['display_name']},\n\nUse this link within 60 minutes to choose a new password:\n\n{$this->baseUrl}{$path}\n\nYou'll still need your authenticator app to sign in. If you didn't ask for this, ignore this email.");
        $this->audit->log('reset_request', $user['household_id'], $user['id'], null, null, $ip);
    }

    /** Sets a new password and signs out everywhere. TOTP is still required at the next sign-in. */
    public function completePasswordReset(string $token, string $password, string $ip): void
    {
        $this->limiter->check('token', $ip);
        if (($err = PasswordHasher::validate($password)) !== null) {
            throw new AuthException($err);
        }
        $this->withTokenLimit($ip, fn () => $this->db->transaction(function () use ($token, $password, $ip): void {
            $row = $this->consumeToken($token, 'password_reset', $ip);
            $user = $this->db->one("SELECT * FROM app_user WHERE id = ? AND status = 'active' FOR UPDATE", [$row['user_id']]);
            if ($user === null) {
                throw new AuthException('token.invalid');
            }
            $this->setPassword($user, $password);
            $this->audit->log('reset_complete', $user['household_id'], $user['id'], null, null, $ip);
        }));
    }

    public function changePassword(array $session, string $current, string $new, string $ip): void
    {
        if (($err = PasswordHasher::validate($new)) !== null) {
            throw new AuthException($err);
        }
        $user = $this->db->one('SELECT * FROM app_user WHERE id = ?', [$session['user_id']]);
        if (!PasswordHasher::verify($current, (string) $user['password_hash'])) {
            $this->limiter->hit('reauth', $user['id']);
            throw new AuthException('password.current_wrong');
        }
        $this->setPassword($user, $new, $session['id_hash']);
        $this->audit->log('password_change', $user['household_id'], $user['id'], null, null, $ip);
    }

    /** Recent re-authentication for sensitive actions: password AND a TOTP code. */
    public function reauthenticate(array $session, string $password, string $code, string $ip): bool
    {
        $this->limiter->check('reauth', $session['user_id']);
        $user = $this->db->one('SELECT * FROM app_user WHERE id = ?', [$session['user_id']]);
        if (!PasswordHasher::verify($password, (string) $user['password_hash']) || !$this->verifyTotp($user['id'], $code, $ip)) {
            $this->limiter->hit('reauth', $user['id']);
            $this->audit->log('reauth_fail', $user['household_id'], $user['id'], null, null, $ip);
            return false;
        }
        $this->audit->log('reauth_ok', $user['household_id'], $user['id'], null, null, $ip);
        return true;
    }

    // ------------------------------------------------------------------ administration

    /** Owner deactivates an account: sessions end and the user's incoming grants are revoked. */
    public function deactivate(array $actor, string $targetId, string $ip): void
    {
        $this->db->transaction(function () use ($actor, $targetId, $ip): void {
            $target = $this->db->one('SELECT * FROM app_user WHERE id = ? AND household_id = ? FOR UPDATE', [$targetId, $actor['household_id']]);
            if ($target === null) {
                throw HttpError::notFound();
            }
            if ($target['id'] === $actor['user_id']) {
                throw new AuthException('users.cannot_deactivate_self');
            }
            $now = Clock::sqlNow();
            $this->db->run("UPDATE app_user SET status = 'deactivated', updated_at = ? WHERE id = ?", [$now, $targetId]);
            $this->db->run('UPDATE user_session SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL', [$now, $targetId]);
            $this->db->run('UPDATE medical_access_grant SET revoked_at = ?, revoked_by = ? WHERE grantee_user_id = ? AND revoked_at IS NULL', [$now, $actor['user_id'], $targetId]);
            $this->audit->log('user_deactivate', $actor['household_id'], $actor['user_id'], 'user', $targetId, $ip);
        });
    }

    /**
     * Server-side MFA reset for a user who lost both their authenticator and recovery codes.
     * Only reachable from the command line (proof of hosting control), audited, the user is
     * emailed, all sessions end and the user must enroll again at next sign-in.
     */
    public function resetMfaFromCli(string $email): void
    {
        $user = $this->db->one('SELECT * FROM app_user WHERE email = ?', [self::normalizeEmail($email) ?? '']);
        if ($user === null) {
            throw new AuthException('users.not_found');
        }
        $this->db->transaction(function () use ($user): void {
            $now = Clock::sqlNow();
            $this->db->run('UPDATE app_user SET totp_secret_enc = NULL, totp_enabled_at = NULL, totp_last_step = NULL, updated_at = ? WHERE id = ?', [$now, $user['id']]);
            $this->db->run('DELETE FROM recovery_code WHERE user_id = ?', [$user['id']]);
            $this->db->run('UPDATE user_session SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL', [$now, $user['id']]);
            $this->audit->log('mfa_reset_cli', $user['household_id'], null, 'user', $user['id']);
        });
        $this->notify($user['email'], "Two-step sign-in was reset on your {$this->appName} account", "Hello {$user['display_name']},\n\nTwo-step sign-in was reset for your account from the server. You'll be asked to set it up again the next time you sign in.\n\nIf you didn't ask for this, contact your household's Owner straight away.");
    }

    // ------------------------------------------------------------------ helpers

    public static function normalizeEmail(string $email): ?string
    {
        $email = mb_strtolower(trim($email));
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false && mb_strlen($email) <= 254 ? $email : null;
    }

    private function createUser(string $householdId, string $name, string $email, string $role): string
    {
        $email = self::normalizeEmail($email) ?? throw new AuthException('users.invalid_details');
        $id = Uuid::toBytes(Uuid::v7());
        $now = Clock::sqlNow();
        $this->db->run(
            "INSERT INTO app_user (id, household_id, display_name, email, role, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'invited', ?, ?)",
            [$id, $householdId, mb_substr(trim($name), 0, 120), $email, $role, $now, $now],
        );
        return $id;
    }

    /** Returns the relative link path containing the raw token. Only the hash is stored. */
    private function issueToken(string $userId, string $purpose, int $minutes): string
    {
        $this->db->run('UPDATE auth_token SET used_at = ? WHERE user_id = ? AND purpose = ? AND used_at IS NULL', [Clock::sqlNow(), $userId, $purpose]);
        $raw = SessionManager::randomToken();
        $this->db->run(
            'INSERT INTO auth_token (token_hash, user_id, purpose, expires_at, created_at) VALUES (?, ?, ?, ?, ?)',
            [hash('sha256', $raw, true), $userId, $purpose, Clock::now()->modify("+{$minutes} minutes")->format('Y-m-d H:i:s.u'), Clock::sqlNow()],
        );
        return ($purpose === 'invite' ? '/invite/' : '/reset/') . $raw;
    }

    /** Invitation emails must arrive; a failure cancels the invitation. */
    private function sendOrFail(string $to, string $subject, string $body): void
    {
        try {
            $this->mailer->send($to, $subject, $body);
        } catch (\RuntimeException) {
            throw new AuthException('mail.send_failed');
        }
    }

    /** Security notices are best effort: a mail outage must not block the action itself. */
    private function notify(string $to, string $subject, string $body): void
    {
        try {
            $this->mailer->send($to, $subject, $body);
        } catch (\RuntimeException $e) {
            error_log('[fmt] notice email failed: ' . $e->getMessage());
        }
    }

    /** Counts invalid-token attempts outside the (rolled back) transaction. */
    private function withTokenLimit(string $ip, callable $work): mixed
    {
        try {
            return $work();
        } catch (AuthException $e) {
            if ($e->getMessage() === 'token.invalid') {
                $this->limiter->hit('token', $ip);
            }
            throw $e;
        }
    }

    /** @return array<string, mixed> */
    private function consumeToken(string $raw, string $purpose, string $ip): array
    {
        $row = strlen($raw) >= 40 && strlen($raw) <= 64
            ? $this->db->one('SELECT * FROM auth_token WHERE token_hash = ? AND purpose = ? FOR UPDATE', [hash('sha256', $raw, true), $purpose])
            : null;
        if ($row === null || $row['used_at'] !== null || $row['expires_at'] <= Clock::sqlNow()) {
            throw new AuthException('token.invalid');
        }
        $this->db->run('UPDATE auth_token SET used_at = ? WHERE token_hash = ?', [Clock::sqlNow(), $row['token_hash']]);
        return $row;
    }

    public function tokenIsUsable(string $raw, string $purpose): bool
    {
        if (strlen($raw) < 40 || strlen($raw) > 64) {
            return false;
        }
        $row = $this->db->one('SELECT used_at, expires_at FROM auth_token WHERE token_hash = ? AND purpose = ?', [hash('sha256', $raw, true), $purpose]);
        return $row !== null && $row['used_at'] === null && $row['expires_at'] > Clock::sqlNow();
    }

    private function setPassword(array $user, string $password, ?string $keepSessionHash = null): void
    {
        $now = Clock::sqlNow();
        $this->db->run('UPDATE app_user SET password_hash = ?, password_changed_at = ?, updated_at = ? WHERE id = ?', [PasswordHasher::hash($password), $now, $now, $user['id']]);
        $sql = 'UPDATE user_session SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL';
        $params = [$now, $user['id']];
        if ($keepSessionHash !== null) {
            $sql .= ' AND id_hash <> ?';
            $params[] = $keepSessionHash;
        }
        $this->db->run($sql, $params);
        $this->notify($user['email'], "Your {$this->appName} password was changed", "Hello {$user['display_name']},\n\nYour password was just changed and other sign-ins were ended. If this wasn't you, contact your household's Owner straight away.");
    }

    /** @param array<string, string> $limits action => subject */
    private function fail(string $event, ?array $user, string $ip, array $limits): never
    {
        foreach ($limits as $action => $subject) {
            $this->limiter->hit($action, $subject);
        }
        $this->audit->log($event, $user['household_id'] ?? null, $user['id'] ?? null, null, null, $ip);
        throw new AuthException('login.failed');
    }
}
