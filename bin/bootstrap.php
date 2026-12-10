<?php

declare(strict_types=1);

// Shared CLI bootstrap. Refuses to run under a web server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($autoload)) {
    require $autoload;
} else {
    spl_autoload_register(static function (string $class): void {
        if (str_starts_with($class, 'FMT\\')) {
            $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
            if (is_file($file)) {
                require $file;
            }
        }
    });
}
