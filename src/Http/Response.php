<?php

declare(strict_types=1);

namespace FMT\Http;

final class Response
{
    /** @var array<string, string> */
    public array $headers = [];

    /** @var list<array{name: string, value: string, expires: int, httpOnly: bool}> */
    public array $cookies = [];

    public function __construct(public string $body = '', public int $status = 200)
    {
        $this->headers['Content-Type'] = 'text/html; charset=utf-8';
        $this->headers['Cache-Control'] = 'no-store';
    }

    public static function redirect(string $to, int $status = 303): self
    {
        // Only same-site relative redirects: never an open redirect.
        if (!str_starts_with($to, '/') || str_starts_with($to, '//')) {
            $to = '/';
        }
        $r = new self('', $status);
        $r->headers['Location'] = $to;
        return $r;
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $r = new self((string) json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $status);
        $r->headers['Content-Type'] = 'application/json';
        return $r;
    }

    public function withCookie(string $name, string $value, int $expires = 0, bool $httpOnly = true): self
    {
        $this->cookies[] = ['name' => $name, 'value' => $value, 'expires' => $expires, 'httpOnly' => $httpOnly];
        return $this;
    }

    public function send(bool $https): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }
        foreach ($this->cookies as $c) {
            setcookie($c['name'], $c['value'], [
                'expires' => $c['expires'],
                'path' => '/',
                'secure' => $https,
                'httponly' => $c['httpOnly'],
                'samesite' => 'Lax',
            ]);
        }
        echo $this->body;
    }
}
