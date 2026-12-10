<?php

declare(strict_types=1);

// Single public entry point. Everything except static assets is routed through here.

require dirname(__DIR__) . '/bin/bootstrap-web.php';

use FMT\Http\SecurityHeaders;

$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['SERVER_PORT'] ?? '') === '443';
SecurityHeaders::send($https);
header('Cache-Control: no-store');

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($path === '/healthz') {
    header('Content-Type: application/json');
    echo '{"status":"ok"}';
    return;
}

if ($path !== '/') {
    http_response_code(404);
}

header('Content-Type: text/html; charset=utf-8');
require dirname(__DIR__) . '/templates/placeholder.php';
