<?php

declare(strict_types=1);

namespace FMT\Http;

/**
 * Baseline response headers for every request. The CSP allows only same-origin assets and
 * works with Alpine's CSP build (no 'unsafe-eval', no inline scripts or styles).
 */
final class SecurityHeaders
{
    public const CSP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; worker-src 'self'; manifest-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

    /** @return array<string, string> */
    public static function all(bool $https): array
    {
        $headers = [
            'Content-Security-Policy' => self::CSP,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
            'Permissions-Policy' => 'camera=(self), geolocation=(), microphone=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];
        // HSTS is enabled per deployment once HTTPS is verified (handover 12.2); see config app.hsts.
        return $headers;
    }

    public static function send(bool $https): void
    {
        foreach (self::all($https) as $name => $value) {
            header("{$name}: {$value}");
        }
        header_remove('X-Powered-By');
    }
}
