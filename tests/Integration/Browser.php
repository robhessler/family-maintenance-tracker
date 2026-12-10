<?php

declare(strict_types=1);

namespace FMT\Tests\Integration;

use FMT\Http\App;
use FMT\Http\Request;
use FMT\Http\Response;

/** Drives the App in-process like a browser: keeps cookies, finds CSRF tokens, follows nothing. */
final class Browser
{
    /** @var array<string, string> */
    public array $cookies = [];
    public ?Response $last = null;
    private string $csrf = '';

    public function __construct(private readonly App $app, private readonly string $ip = '203.0.113.10')
    {
    }

    public function get(string $uri): Response
    {
        $parts = parse_url($uri);
        parse_str($parts['query'] ?? '', $query);
        return $this->send(new Request('GET', $parts['path'], $query, [], $this->cookies, $this->server()));
    }

    /** @param array<string, mixed> $data */
    public function post(string $path, array $data = [], bool $withCsrf = true): Response
    {
        if ($withCsrf && !isset($data['_csrf'])) {
            $data['_csrf'] = $this->csrf;
        }
        return $this->send(new Request('POST', $path, [], $data, $this->cookies, $this->server()));
    }

    public function location(): ?string
    {
        return $this->last?->headers['Location'] ?? null;
    }

    private function send(Request $request): Response
    {
        $response = $this->app->handle($request);
        foreach ($response->cookies as $c) {
            if ($c['expires'] === 1 || $c['value'] === '') {
                unset($this->cookies[$c['name']]);
            } else {
                $this->cookies[$c['name']] = $c['value'];
            }
        }
        if (preg_match('/name="_csrf" value="([^"]+)"/', $response->body, $m) === 1) {
            $this->csrf = $m[1];
        }
        return $this->last = $response;
    }

    /** @return array<string, string> */
    private function server(): array
    {
        return ['REMOTE_ADDR' => $this->ip, 'HTTP_USER_AGENT' => 'PHPUnit browser'];
    }
}
