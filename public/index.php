<?php

declare(strict_types=1);

// Single public entry point. Everything except static assets is routed through here.

require dirname(__DIR__) . '/bin/bootstrap-web.php';

use FMT\Http\App;
use FMT\Http\Request;
use FMT\Http\SecurityHeaders;
use FMT\Storage\Database;
use FMT\Storage\Keyring;
use FMT\Support\Config;
use FMT\Support\SmtpMailer;

$request = Request::fromGlobals();
try {
    $config = Config::load();
    $app = new App(
        Database::fromConfig($config),
        Keyring::load((string) $config->require('keys.path')),
        SmtpMailer::fromConfig($config),
        (string) $config->require('app.base_url'),
        dirname(__DIR__) . '/templates',
        $config->get('app.env') === 'development',
    );
} catch (Throwable $e) {
    error_log('[fmt] bootstrap: ' . $e->getMessage());
    SecurityHeaders::send($request->isHttps());
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'This installation is not configured yet.';
    return;
}
header_remove('X-Powered-By');
$app->handle($request)->send($request->isHttps());
