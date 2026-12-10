<?php

declare(strict_types=1);

namespace FMT\Support;

/** UI strings from resources/lang/<locale>.php. Missing keys show the key, so gaps are visible. */
final class Lang
{
    /** @var array<string, string>|null */
    private static ?array $strings = null;

    /** @param array<string, string|int> $vars */
    public static function get(string $key, array $vars = []): string
    {
        self::$strings ??= require dirname(__DIR__, 2) . '/resources/lang/en.php';
        $text = self::$strings[$key] ?? $key;
        foreach ($vars as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }
        return $text;
    }
}
