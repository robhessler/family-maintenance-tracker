<?php

declare(strict_types=1);

namespace FMT\Support;

use RuntimeException;

/**
 * Loads server-only configuration. The file lives outside the web root and outside Git.
 * Location: FMT_CONFIG environment variable, else <project>/config/config.php.
 */
final class Config
{
    /** @param array<string, mixed> $values */
    private function __construct(private readonly array $values)
    {
    }

    public static function load(?string $path = null): self
    {
        $path ??= getenv('FMT_CONFIG') ?: dirname(__DIR__, 2) . '/config/config.php';
        if (!is_file($path)) {
            throw new RuntimeException('Configuration file not found. Copy config/config.example.php and fill it in.');
        }
        $values = require $path;
        if (!is_array($values)) {
            throw new RuntimeException('Configuration file must return an array.');
        }
        return new self($values);
    }

    /** @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    /** Dotted lookup, e.g. get('db.host'). */
    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->values;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    public function require(string $key): mixed
    {
        $value = $this->get($key);
        if ($value === null || $value === '') {
            throw new RuntimeException("Missing required configuration value: {$key}");
        }
        return $value;
    }
}
