<?php

declare(strict_types=1);

namespace FMT\Http\Controllers;

use FMT\Http\App;
use FMT\Http\Context;
use FMT\Http\HttpError;
use FMT\Http\Response;
use FMT\Http\Router;
use FMT\Support\Uuid;

abstract class Controller
{
    public function __construct(protected readonly App $app)
    {
    }

    abstract public function routes(Router $r): void;

    /** UUID from a URL segment to bytes; anything malformed is simply "not found". */
    protected function id(string $uuid): string
    {
        if (!Uuid::isValid($uuid)) {
            throw HttpError::notFound();
        }
        return Uuid::toBytes($uuid);
    }

    /** Sensitive pages and actions need a password + code confirmation in the last 10 minutes. */
    protected function needsReauth(Context $ctx, string $returnTo): ?Response
    {
        if ($this->app->sessions->recentlyAuthenticated($ctx->session)) {
            return null;
        }
        return Response::redirect('/reauth?next=' . rawurlencode($returnTo));
    }
}
