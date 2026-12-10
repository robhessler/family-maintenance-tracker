<?php

declare(strict_types=1);

namespace FMT\Support;

use FMT\Storage\Database;
use FMT\Storage\Keyring;

/** Security audit log: minimal metadata, never passwords, codes, tokens or clinical values. */
final class Audit
{
    public function __construct(private readonly Database $db, private readonly Keyring $keys)
    {
    }

    public function log(string $event, ?string $householdId, ?string $actorId, ?string $subjectType = null, ?string $subjectId = null, ?string $ip = null, ?string $detail = null): void
    {
        $this->db->run(
            'INSERT INTO security_audit (household_id, actor_user_id, event, subject_type, subject_id, ip_hash, detail, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$householdId, $actorId, $event, $subjectType, $subjectId, $ip !== null ? $this->keys->hmac('ip', $ip) : null, $detail !== null ? mb_substr($detail, 0, 255) : null, Clock::sqlNow()],
        );
    }
}
