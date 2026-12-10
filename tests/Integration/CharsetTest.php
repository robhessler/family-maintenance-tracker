<?php

declare(strict_types=1);

namespace FMT\Tests\Integration;

/**
 * Hosting databases may default to latin1 (Rob's Web Hosting Canada database does). Every
 * text column must still be utf8mb4, whatever the database default is.
 */
final class CharsetTest extends DatabaseTestCase
{
    /**
     * Reproduces the host: database default latin1, and the migrator unable (or not allowed)
     * to change it. Migration 0002 alone must bring every table to utf8mb4.
     */
    public function testMigrationsFixLatin1DatabaseWithoutAlterDatabase(): void
    {
        $this->wipe();
        $this->db->pdo()->exec('ALTER DATABASE CHARACTER SET latin1 COLLATE latin1_swedish_ci');
        (new \FMT\Storage\Migrator($this->db, dirname(__DIR__, 2) . '/database/migrations', setDatabaseDefault: false))->migrate();
        $this->testEveryTextColumnIsUtf8mb4();
        $this->testEveryTableDefaultsToUtf8mb4();
        $this->testFourByteCharactersRoundTrip();
    }

    public function testEveryTextColumnIsUtf8mb4(): void
    {
        $bad = $this->db->all(
            "SELECT TABLE_NAME, COLUMN_NAME, CHARACTER_SET_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND CHARACTER_SET_NAME IS NOT NULL AND CHARACTER_SET_NAME <> 'utf8mb4'",
        );
        self::assertSame([], $bad, 'Columns not in utf8mb4');
    }

    public function testEveryTableDefaultsToUtf8mb4(): void
    {
        $bad = $this->db->all(
            "SELECT TABLE_NAME, TABLE_COLLATION FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_COLLATION NOT LIKE 'utf8mb4%'",
        );
        self::assertSame([], $bad, 'Tables whose default charset is not utf8mb4');
    }

    public function testFourByteCharactersRoundTrip(): void
    {
        $this->db->run("INSERT INTO setting (name, value, updated_at) VALUES ('t', ?, NOW(6))", ['Café 🚗 Zoë']);
        self::assertSame('Café 🚗 Zoë', $this->db->one("SELECT value FROM setting WHERE name = 't'")['value']);
    }
}
