<?php

declare(strict_types=1);

namespace FMT\Auth;

use FMT\Http\HttpError;
use FMT\Storage\Database;
use FMT\Storage\Keyring;
use FMT\Support\Clock;

/**
 * Fixed-window counters with a temporary block (bounded backoff, never a permanent lock).
 * Subjects (IP, email, user id) are stored only as keyed hashes.
 */
final class RateLimiter
{
    /** action => [max hits per window, window seconds, block seconds] */
    private const RULES = [
        'login_ip' => [20, 900, 900],
        'login_account' => [8, 900, 900],
        'mfa' => [6, 300, 600],
        'recovery' => [5, 900, 1800],
        'token' => [20, 900, 900],
        'reset_request' => [5, 3600, 3600],
        'reauth' => [6, 300, 600],
    ];

    public function __construct(private readonly Database $db, private readonly Keyring $keys)
    {
    }

    /** Throws 429 if the subject is currently blocked. */
    public function check(string $action, string $subject): void
    {
        $row = $this->db->one('SELECT blocked_until FROM rate_limit WHERE bucket = ?', [$this->bucket($action, $subject)]);
        if ($row && $row['blocked_until'] !== null && $row['blocked_until'] > Clock::sqlNow()) {
            throw new HttpError(429);
        }
    }

    /** Records a failed attempt; blocks the subject when the limit is reached. */
    public function hit(string $action, string $subject): void
    {
        [$max, $window, $block] = self::RULES[$action];
        $bucket = $this->bucket($action, $subject);
        $now = Clock::now();
        $row = $this->db->one('SELECT hits, window_start FROM rate_limit WHERE bucket = ? FOR UPDATE', [$bucket]);
        $windowStart = $now->modify("-{$window} seconds")->format('Y-m-d H:i:s.u');
        if ($row === null || $row['window_start'] < $windowStart) {
            $this->db->run(
                'REPLACE INTO rate_limit (bucket, hits, window_start, blocked_until) VALUES (?, 1, ?, NULL)',
                [$bucket, Clock::sqlNow()],
            );
            return;
        }
        $hits = (int) $row['hits'] + 1;
        $blockedUntil = $hits >= $max ? $now->modify("+{$block} seconds")->format('Y-m-d H:i:s.u') : null;
        $this->db->run('UPDATE rate_limit SET hits = ?, blocked_until = ? WHERE bucket = ?', [$hits, $blockedUntil, $bucket]);
    }

    public function clear(string $action, string $subject): void
    {
        $this->db->run('DELETE FROM rate_limit WHERE bucket = ?', [$this->bucket($action, $subject)]);
    }

    private function bucket(string $action, string $subject): string
    {
        return $this->keys->hmac('ratelimit', $action . ':' . mb_strtolower($subject));
    }
}
