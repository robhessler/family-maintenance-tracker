<?php

declare(strict_types=1);

namespace FMT\Tests\Integration;

use FMT\Fixtures\SyntheticFixtures;
use FMT\Storage\Migrator;
use FMT\Support\Clock;
use FMT\Support\Uuid;
use PDOException;

final class SchemaTest extends DatabaseTestCase
{
    public function testCleanInstallAppliesAllMigrationsAndIsIdempotent(): void
    {
        $migrator = new Migrator($this->db, dirname(__DIR__, 2) . '/database/migrations');
        self::assertSame([], $migrator->migrate(), 'second run applies nothing');
        self::assertSame(count(glob(dirname(__DIR__, 2) . '/database/migrations/*.sql')), $migrator->currentVersion());
    }

    public function testSyntheticFixturesLoad(): void
    {
        $ids = (new SyntheticFixtures($this->db))->load();
        self::assertSame(5, (int) $this->db->one('SELECT COUNT(*) AS n FROM item')['n']);
        self::assertArrayHasKey('car', $ids);
    }

    public function testDatabaseRejectsCrossHouseholdLinks(): void
    {
        $ids = (new SyntheticFixtures($this->db))->load();
        $other = $this->newHousehold();
        $now = Clock::sqlNow();

        // An item in another household may not name a user from the first household as owner.
        $this->expectException(PDOException::class);
        $this->db->run(
            'INSERT INTO item (id, household_id, category, name, owner_user_id, created_by, created_at, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [Uuid::toBytes(Uuid::v7()), $other, 'vehicle', 'Intruder', $ids['owner'], $ids['owner'], $now, $ids['owner'], $now],
        );
    }

    public function testRecordCannotPointAtAnotherHouseholdsItem(): void
    {
        $ids = (new SyntheticFixtures($this->db))->load();
        $other = $this->newHousehold();
        $now = Clock::sqlNow();

        $this->expectException(PDOException::class);
        $this->db->run(
            'INSERT INTO service_record (id, household_id, item_id, performed_on, title, owner_user_id, created_by, created_at, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [Uuid::toBytes(Uuid::v7()), $other, $ids['car'], '2026-01-01', 'x', $ids['owner'], $ids['owner'], $now, $ids['owner'], $now],
        );
    }

    public function testTaskRuleNeedsExactlyOneSubject(): void
    {
        $ids = (new SyntheticFixtures($this->db))->load();
        $h = $this->householdOf($ids['owner']);
        $now = Clock::sqlNow();

        $this->expectException(PDOException::class);
        $this->db->run(
            'INSERT INTO task_rule (id, household_id, item_id, person_id, title, schedule_type, owner_user_id, created_by, created_at, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [Uuid::toBytes(Uuid::v7()), $h, $ids['car'], $ids['person_alex'], 'Both subjects', 'one_off', $ids['owner'], $ids['owner'], $now, $ids['owner'], $now],
        );
    }

    public function testCostNeedsCurrencyAndZeroDiffersFromUnknown(): void
    {
        $ids = (new SyntheticFixtures($this->db))->load();
        $h = $this->householdOf($ids['owner']);
        $now = Clock::sqlNow();
        $insert = fn (?string $amount, ?string $currency) => $this->db->run(
            'INSERT INTO service_record (id, household_id, item_id, performed_on, title, cost_amount, cost_currency, owner_user_id, created_by, created_at, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [Uuid::toBytes(Uuid::v7()), $h, $ids['car'], '2026-01-01', 'x', $amount, $currency, $ids['owner'], $ids['owner'], $now, $ids['owner'], $now],
        );
        $insert('0.00', 'CAD');
        $insert(null, null);
        self::assertSame(1, (int) $this->db->one('SELECT COUNT(*) AS n FROM service_record WHERE cost_amount = 0')['n']);

        $this->expectException(PDOException::class);
        $insert('10.00', null);
    }

    private function newHousehold(): string
    {
        $id = Uuid::toBytes(Uuid::v7());
        $now = Clock::sqlNow();
        $this->db->run('INSERT INTO household (id, name, install_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?)', [$id, 'Other', Uuid::toBytes(Uuid::v7()), $now, $now]);
        return $id;
    }

    private function householdOf(string $userId): string
    {
        return (string) $this->db->one('SELECT household_id FROM app_user WHERE id = ?', [$userId])['household_id'];
    }
}
