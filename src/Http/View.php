<?php

declare(strict_types=1);

namespace FMT\Http;

use FMT\Support\Lang;
use RuntimeException;

/**
 * Renders PHP templates from templates/. Templates must escape every value with $e().
 * Layout: a template may set $layout = 'app' or 'auth' (default 'auth').
 */
final class View
{
    public function __construct(private readonly string $dir)
    {
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, array $data = []): string
    {
        $content = $this->include($template, $data);
        $layout = $data['layout'] ?? 'auth';
        return $this->include("layouts/{$layout}", $data + ['content' => $content]);
    }

    /** @param array<string, mixed> $data */
    private function include(string $template, array $data): string
    {
        $file = $this->dir . '/' . $template . '.php';
        if (!preg_match('#^[a-z0-9_/]+$#', $template) || !is_file($file)) {
            throw new RuntimeException('Unknown template');
        }
        $e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $t = static fn (string $key, array $vars = []): string => htmlspecialchars(Lang::get($key, $vars), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } finally {
            $out = (string) ob_get_clean();
        }
        return $out;
    }
}
