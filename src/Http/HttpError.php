<?php

declare(strict_types=1);

namespace FMT\Http;

use RuntimeException;

/** Thrown to stop a request with a status code and a generic, non-revealing message. */
final class HttpError extends RuntimeException
{
    public function __construct(public readonly int $status, string $message = '')
    {
        parent::__construct($message !== '' ? $message : match ($status) {
            403 => 'You do not have access to this page.',
            404 => 'Page not found.',
            419 => 'Your form expired. Please try again.',
            429 => 'Too many attempts. Please wait and try again.',
            default => 'Something went wrong.',
        });
    }

    /** Not-found is used instead of forbidden wherever existence itself is private. */
    public static function notFound(): self
    {
        return new self(404);
    }
}
