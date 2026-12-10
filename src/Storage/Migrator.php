<?php

declare(strict_types=1);

namespace FMT\Storage;

use FMT\Support\Clock;
use RuntimeException;

/**
 * Applies numbered SQL migrations from database/migrations in order. Run from the CLI
 * (bin/migrate.php) as a controlled deployment step, never on ordinary web requests.
 *
 * MySQL DDL commits implicitly, so a failed migration can leave partial changes. The
 * migrator records "started" before and "applied" after each file, and refuses to run
 * while a migration is left in the started state, so a half-applied release can't look healthy.
 */
final class Migrator
{
    public function __construct(private readonly Database $db, private readonly string $dir)
    {
    }

    /** @return list<string> names applied in this run */
    public function migrate(): array
    {
        $this->ensureTable();
        $stuck = $this->db->one("SELECT name FROM schema_migration WHERE status = 'started' LIMIT 1");
        if ($stuck !== null) {
            throw new RuntimeException("Migration {$stuck['name']} did not finish. Restore the pre-upgrade backup or repair it manually, then mark it before retrying.");
        }
        $done = array_column($this->db->all("SELECT name FROM schema_migration WHERE status = 'applied'"), 'name');
        $applied = [];
        foreach ($this->pending($done) as $name => $path) {
            $this->db->run('INSERT INTO schema_migration (name, status, started_at) VALUES (?, ?, ?)', [$name, 'started', Clock::sqlNow()]);
            foreach (self::splitStatements((string) file_get_contents($path)) as $sql) {
                $this->db->pdo()->exec($sql);
            }
            $this->db->run("UPDATE schema_migration SET status = 'applied', finished_at = ? WHERE name = ?", [Clock::sqlNow(), $name]);
            $applied[] = $name;
        }
        return $applied;
    }

    public function currentVersion(): int
    {
        $this->ensureTable();
        $row = $this->db->one("SELECT MAX(name) AS v FROM schema_migration WHERE status = 'applied'");
        return $row && $row['v'] ? (int) substr((string) $row['v'], 0, 4) : 0;
    }

    /** @param list<string> $done @return array<string, string> */
    private function pending(array $done): array
    {
        $files = glob(rtrim($this->dir, '/') . '/[0-9][0-9][0-9][0-9]_*.sql') ?: [];
        sort($files, SORT_STRING);
        $out = [];
        foreach ($files as $file) {
            $name = basename($file, '.sql');
            if (!in_array($name, $done, true)) {
                $out[$name] = $file;
            }
        }
        return $out;
    }

    private function ensureTable(): void
    {
        $this->db->pdo()->exec('CREATE TABLE IF NOT EXISTS schema_migration (
            name VARCHAR(120) NOT NULL PRIMARY KEY,
            status ENUM(\'started\',\'applied\') NOT NULL,
            started_at DATETIME(6) NOT NULL,
            finished_at DATETIME(6) NULL
        ) ENGINE=InnoDB');
    }

    /** @return list<string> */
    public static function splitStatements(string $sql): array
    {
        // Remove "-- comment" text (whole-line and trailing). Migrations must not contain
        // "--" or ";" inside string literals; this keeps the splitter simple and predictable.
        $sql = (string) preg_replace('/(^|\s)--(\s.*)?$/m', '$1', $sql);
        $statements = [];
        foreach (explode(';', $sql) as $part) {
            $part = trim($part);
            if ($part !== '') {
                $statements[] = $part;
            }
        }
        return $statements;
    }
}
