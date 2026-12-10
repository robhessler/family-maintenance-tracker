<?php

declare(strict_types=1);

namespace FMT\Auth;

use FMT\Storage\Database;
use FMT\Support\Clock;

/**
 * Server-side sessions. The browser holds only a random token (HttpOnly cookie); the database
 * holds its SHA-256. Nothing session-related goes into URLs or browser storage.
 */
final class SessionManager
{
    public const IDLE_SECONDS = 1800;        // 30 minutes
    public const ABSOLUTE_SECONDS = 43200;   // 12 hours
    public const PARTIAL_SECONDS = 600;      // password accepted, second factor pending
    public const REAUTH_SECONDS = 600;       // "recent re-authentication" window

    public function __construct(private readonly Database $db)
    {
    }

    /** Creates a session and returns the raw token for the cookie. */
    public function create(string $userId, string $householdId, string $state, string $userAgent): string
    {
        $token = self::randomToken();
        $now = Clock::now();
        $life = $state === 'full' ? self::ABSOLUTE_SECONDS : self::PARTIAL_SECONDS;
        $this->db->run(
            'INSERT INTO user_session (id_hash, user_id, household_id, state, created_at, last_seen_at, reauth_at, expires_at, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [self::hash($token), $userId, $householdId, $state, Clock::sqlNow(), Clock::sqlNow(), Clock::sqlNow(), $now->modify("+{$life} seconds")->format('Y-m-d H:i:s.u'), $userAgent],
        );
        return $token;
    }

    /**
     * Returns the live session row (joined with its user) or null. Expired, revoked, idle and
     * deactivated-user sessions are rejected here, on every request.
     * @return array<string, mixed>|null
     */
    public function load(?string $token): ?array
    {
        if ($token === null || strlen($token) < 40 || strlen($token) > 64) {
            return null;
        }
        $row = $this->db->one(
            'SELECT s.*, u.role, u.status AS user_status, u.display_name, u.email, u.totp_enabled_at
             FROM user_session s JOIN app_user u ON u.id = s.user_id WHERE s.id_hash = ?',
            [self::hash($token)],
        );
        if ($row === null || $row['revoked_at'] !== null || $row['user_status'] !== 'active') {
            return null;
        }
        $now = Clock::now();
        if ($row['expires_at'] <= Clock::sqlNow()) {
            return null;
        }
        $idleLimit = $now->modify('-' . self::IDLE_SECONDS . ' seconds')->format('Y-m-d H:i:s.u');
        if ($row['last_seen_at'] < $idleLimit) {
            $this->revokeHash($row['id_hash']);
            return null;
        }
        $this->db->run('UPDATE user_session SET last_seen_at = ? WHERE id_hash = ?', [Clock::sqlNow(), $row['id_hash']]);
        return $row;
    }

    /**
     * Moves a session to a new state under a NEW token (session fixation defence): the old row
     * is revoked and a fresh one created. Returns the new raw token.
     */
    public function upgrade(array $session, string $newState, string $userAgent): string
    {
        $this->revokeHash($session['id_hash']);
        return $this->create($session['user_id'], $session['household_id'], $newState, $userAgent);
    }

    public function markReauthenticated(string $idHash): void
    {
        $this->db->run('UPDATE user_session SET reauth_at = ? WHERE id_hash = ?', [Clock::sqlNow(), $idHash]);
    }

    public function recentlyAuthenticated(array $session): bool
    {
        $limit = Clock::now()->modify('-' . self::REAUTH_SECONDS . ' seconds')->format('Y-m-d H:i:s.u');
        return $session['reauth_at'] !== null && $session['reauth_at'] >= $limit;
    }

    public function setPendingTotp(string $idHash, ?string $encrypted): void
    {
        $this->db->run('UPDATE user_session SET pending_totp_enc = ? WHERE id_hash = ?', [$encrypted, $idHash]);
    }

    public function revokeHash(string $idHash): void
    {
        $this->db->run('UPDATE user_session SET revoked_at = ? WHERE id_hash = ? AND revoked_at IS NULL', [Clock::sqlNow(), $idHash]);
    }

    /** Revokes every session of a user, optionally keeping one. */
    public function revokeAllForUser(string $userId, ?string $exceptHash = null): int
    {
        $sql = 'UPDATE user_session SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL';
        $params = [Clock::sqlNow(), $userId];
        if ($exceptHash !== null) {
            $sql .= ' AND id_hash <> ?';
            $params[] = $exceptHash;
        }
        return $this->db->run($sql, $params)->rowCount();
    }

    /** @return list<array<string, mixed>> */
    public function listForUser(string $userId): array
    {
        return $this->db->all(
            "SELECT id_hash, created_at, last_seen_at, user_agent FROM user_session
             WHERE user_id = ? AND revoked_at IS NULL AND state = 'full' AND expires_at > ? ORDER BY last_seen_at DESC",
            [$userId, Clock::sqlNow()],
        );
    }

    public static function randomToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token, true);
    }
}
