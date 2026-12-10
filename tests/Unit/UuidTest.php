<?php

declare(strict_types=1);

namespace FMT\Tests\Unit;

use FMT\Support\Uuid;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class UuidTest extends TestCase
{
    public function testV7HasVersionVariantAndRoundTrips(): void
    {
        $id = Uuid::v7();
        self::assertTrue(Uuid::isValid($id));
        self::assertSame('7', $id[14]);
        self::assertContains($id[19], ['8', '9', 'a', 'b']);
        self::assertSame($id, Uuid::fromBytes(Uuid::toBytes($id)));
    }

    public function testV7SortsByTime(): void
    {
        $a = Uuid::v7(1_700_000_000_000);
        $b = Uuid::v7(1_700_000_000_001);
        self::assertLessThan(0, strcmp(Uuid::toBytes($a), Uuid::toBytes($b)));
    }

    public function testRejectsMalformedInput(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Uuid::toBytes("1' OR '1'='1");
    }
}
