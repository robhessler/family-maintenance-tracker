<?php

declare(strict_types=1);

namespace FMT\Support;

use DateTimeImmutable;
use DateTimeZone;

/** Single source of "now". Instants are UTC; tests can freeze time. */
final class Clock
{
    private static ?DateTimeImmutable $frozen = null;

    public static function now(): DateTimeImmutable
    {
        return self::$frozen ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /** UTC timestamp formatted for DATETIME(6) columns. */
    public static function sqlNow(): string
    {
        return self::now()->format('Y-m-d H:i:s.u');
    }

    public static function freeze(?DateTimeImmutable $at): void
    {
        self::$frozen = $at?->setTimezone(new DateTimeZone('UTC'));
    }
}
