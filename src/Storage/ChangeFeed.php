<?php

declare(strict_types=1);

namespace FMT\Storage;

use FMT\Support\Clock;
use LogicException;

/**
 * Committed, ordered change feed used for revisions and incremental sync.
 *
 * The sequence row is locked FOR UPDATE and held until the surrounding transaction commits.
 * Two writers therefore commit in sequence order, and a reader that has seen seq N can never
 * later see a newly committed seq < N. That is what makes a pull cursor safe. Family-scale
 * write volume makes the serialization cost negligible (see docs/DECISIONS.md D-008).
 */
final class ChangeFeed
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Records a change and returns its sequence number, which becomes the entity's revision.
     * Must be called inside the same transaction as the business write.
     */
    public function record(string $householdId, string $entityType, string $entityId, string $op, ?string $personId = null): int
    {
        if (!$this->db->pdo()->inTransaction()) {
            throw new LogicException('ChangeFeed::record must run inside a transaction');
        }
        $row = $this->db->one('SELECT next_seq FROM sync_sequence WHERE id = 1 FOR UPDATE');
        $seq = (int) $row['next_seq'];
        $this->db->run('UPDATE sync_sequence SET next_seq = next_seq + 1 WHERE id = 1');
        $this->db->run(
            'INSERT INTO sync_change_feed (seq, household_id, entity_type, entity_id, person_id, op, committed_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$seq, $householdId, $entityType, $entityId, $personId, $op, Clock::sqlNow()],
        );
        return $seq;
    }

    /** Highest committed sequence (stable high-water mark for a pull page). */
    public function highWaterMark(): int
    {
        $row = $this->db->one('SELECT COALESCE(MAX(seq), 0) AS hw FROM sync_change_feed');
        return (int) $row['hw'];
    }
}
