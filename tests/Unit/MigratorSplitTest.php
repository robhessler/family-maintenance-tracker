<?php

declare(strict_types=1);

namespace FMT\Tests\Unit;

use FMT\Storage\Migrator;
use FMT\Support\Diagnostics;
use PHPUnit\Framework\TestCase;

final class MigratorSplitTest extends TestCase
{
    public function testStripsCommentsContainingSemicolons(): void
    {
        $sql = "-- header; with semicolon\nCREATE TABLE a (x INT -- note; here\n);\n\nINSERT INTO a VALUES (1);";
        self::assertSame(["CREATE TABLE a (x INT \n)", 'INSERT INTO a VALUES (1)'], Migrator::splitStatements($sql));
    }

    public function testFoundationMigrationSplitsIntoExpectedStatements(): void
    {
        $statements = Migrator::splitStatements((string) file_get_contents(dirname(__DIR__, 2) . '/database/migrations/0001_foundation.sql'));
        foreach ($statements as $s) {
            self::assertMatchesRegularExpression('/^(SET|CREATE|ALTER|INSERT)\b/', $s);
        }
    }

    public function testIniByteParsing(): void
    {
        self::assertSame(10 * 1024 * 1024, Diagnostics::bytes('10M'));
        self::assertSame(PHP_INT_MAX, Diagnostics::bytes('-1'));
    }
}
