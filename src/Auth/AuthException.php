<?php

declare(strict_types=1);

namespace FMT\Auth;

use RuntimeException;

/** A user-facing failure; the message is a language key, safe to show. */
final class AuthException extends RuntimeException
{
}
