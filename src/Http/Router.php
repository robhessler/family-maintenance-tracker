<?php

declare(strict_types=1);

namespace FMT\Http;

/**
 * Minimal router. Every route declares its access level; there is no default-open route.
 *  - 'public'  : anyone (login, invite, reset pages)
 *  - 'mfa'     : password accepted, second factor pending
 *  - 'enroll'  : signed in but TOTP not yet set up (forced enrollment)
 *  - 'user'    : fully signed in (password + TOTP)
 *  - 'owner'   : fully signed in Owner
 */
final class Router
{
    /** @var list<array{method: string, regex: string, names: list<string>, handler: callable, access: string}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler, string $access): void
    {
        preg_match_all('/\{(\w+)\}/', $pattern, $m);
        $regex = '#^' . preg_replace('/\\\{(\w+)\\\}/', '([0-9a-f-]{36}|[A-Za-z0-9_-]{1,64})', preg_quote($pattern, '#')) . '$#';
        $this->routes[] = ['method' => $method, 'regex' => $regex, 'names' => $m[1], 'handler' => $handler, 'access' => $access];
    }

    /** @return array{handler: callable, access: string, params: array<string, string>}|null */
    public function match(string $method, string $path, bool &$methodMismatch = false): ?array
    {
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $m) !== 1) {
                continue;
            }
            if ($route['method'] !== $method) {
                $methodMismatch = true;
                continue;
            }
            $params = [];
            foreach ($route['names'] as $i => $name) {
                $params[$name] = $m[$i + 1];
            }
            return ['handler' => $route['handler'], 'access' => $route['access'], 'params' => $params];
        }
        return null;
    }
}
