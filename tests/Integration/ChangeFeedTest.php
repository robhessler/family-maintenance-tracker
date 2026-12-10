<?php

declare(strict_types=1);

namespace FMT\Tests\Integration;

use FMT\Storage\ChangeFeed;
use FMT\Storage\Database;
use FMT\Support\Uuid;
use LogicException;

final class ChangeFeedTest extends DatabaseTestCase
{
    public function testSequenceIsStrictlyIncreasing(): void
    {
        $feed = new ChangeFeed($this->db);
        $h = Uuid::toBytes(Uuid::v7());
        $seqs = $this->db->transaction(fn (Database $db) => [
            $feed->record($h, 'item', Uuid::toBytes(Uuid::v7()), 'upsert'),
            $feed->record($h, 'item', Uuid::toBytes(Uuid::v7()), 'upsert'),
        ]);
        $third = $this->db->transaction(fn (Database $db) => $feed->record($h, 'item', Uuid::toBytes(Uuid::v7()), 'delete'));
        self::assertSame([1, 2], $seqs);
        self::assertSame(3, $third);
        self::assertSame(3, $feed->highWaterMark());
    }

    public function testRolledBackChangeDoesNotAppearAndSequenceStaysGapFree(): void
    {
        $feed = new ChangeFeed($this->db);
        $h = Uuid::toBytes(Uuid::v7());
        try {
            $this->db->transaction(function () use ($feed, $h): void {
                $feed->record($h, 'item', Uuid::toBytes(Uuid::v7()), 'upsert');
                throw new \RuntimeException('business rule failed');
            });
        } catch (\RuntimeException) {
        }
        self::assertSame(0, $feed->highWaterMark());
        $next = $this->db->transaction(fn () => $feed->record($h, 'item', Uuid::toBytes(Uuid::v7()), 'upsert'));
        self::assertSame(1, $next, 'the sequence row update rolled back with the change');
    }

    public function testMustRunInsideTransaction(): void
    {
        $this->expectException(LogicException::class);
        (new ChangeFeed($this->db))->record(Uuid::toBytes(Uuid::v7()), 'item', Uuid::toBytes(Uuid::v7()), 'upsert');
    }
}
