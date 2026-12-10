<?php

declare(strict_types=1);

namespace FMT\Http;

use FMT\Storage\Keyring;

/**
 * Synchronizer tokens derived with HMAC from the session (signed in) or from a random
 * pre-session cookie (sign-in, invite and reset forms). Required on every non-GET request.
 */
final class Csrf
{
    public const PRE_COOKIE = 'fmt_pre';

    public function __construct(private readonly Keyring $keys)
    {
    }

    public function tokenFor(string $binding): string
    {
        return rtrim(strtr(base64_encode($this->keys->hmac('csrf', $binding)), '+/', '-_'), '=');
    }

    public function valid(string $binding, string $submitted): bool
    {
        return $submitted !== '' && hash_equals($this->tokenFor($binding), $submitted);
    }
}
