<?php

declare(strict_types=1);

namespace FMT\Auth;

/**
 * Argon2id via password_hash(). Bcrypt would silently truncate at 72 bytes, so the fallback
 * pre-hashes with SHA-384 (base64) when Argon2id is unavailable, documented in D-022.
 */
final class PasswordHasher
{
    public const MIN_LENGTH = 12;
    public const MAX_LENGTH = 1024;

    public static function validate(string $password): ?string
    {
        $len = mb_strlen($password);
        if ($len < self::MIN_LENGTH) {
            return 'password.too_short';
        }
        if ($len > self::MAX_LENGTH) {
            return 'password.too_long';
        }
        return null;
    }

    public static function hash(string $password): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($password, PASSWORD_ARGON2ID);
        }
        return password_hash(self::prehash($password), PASSWORD_BCRYPT);
    }

    public static function verify(string $password, string $hash): bool
    {
        if (str_starts_with($hash, '$argon2id$')) {
            return password_verify($password, $hash);
        }
        return password_verify(self::prehash($password), $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        return defined('PASSWORD_ARGON2ID') && password_needs_rehash($hash, PASSWORD_ARGON2ID);
    }

    /** A dummy verification so unknown accounts take as long as known ones. */
    public static function burn(string $password): void
    {
        static $dummy = null;
        $dummy ??= self::hash('timing-equaliser-not-a-real-password');
        self::verify($password, $dummy);
    }

    private static function prehash(string $password): string
    {
        return base64_encode(hash('sha384', $password, true));
    }
}
