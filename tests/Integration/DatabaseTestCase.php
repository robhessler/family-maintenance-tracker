<?php

declare(strict_types=1);

namespace FMT\Tests\Integration;

use FMT\Storage\Database;
use FMT\Storage\Migrator;
use FMT\Support\Config;
use PHPUnit\Framework\TestCase;

/**
 * Integration tests run against a disposable database named by FMT_TEST_DB_* environment
 * variables (defaults match the local dev setup). Every test starts from a clean install.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected Database $db;

    protected function setUp(): void
    {
        $name = getenv('FMT_TEST_DB_NAME') ?: 'fmt_test';
        if (!str_contains($name, 'test')) {
            self::fail('Refusing to wipe a database whose name does not contain "test".');
        }
        $config = Config::fromArray(['db' => [
            'host' => getenv('FMT_TEST_DB_HOST') ?: '127.0.0.1',
            'port' => (int) (getenv('FMT_TEST_DB_PORT') ?: 3306),
            'name' => $name,
            'user' => getenv('FMT_TEST_DB_USER') ?: 'fmt',
            'password' => getenv('FMT_TEST_DB_PASSWORD') ?: 'fmt_dev_pw',
        ]]);
        try {
            $this->db = Database::fromConfig($config);
        } catch (\PDOException $e) {
            self::markTestSkipped('Test database unavailable: ' . $e->getMessage());
        }
        $this->wipe();
        (new Migrator($this->db, dirname(__DIR__, 2) . '/database/migrations'))->migrate();
    }

    protected function wipe(): void
    {
        $pdo = $this->db->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $table) {
            $pdo->exec('DROP TABLE `' . str_replace('`', '', (string) $table) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
