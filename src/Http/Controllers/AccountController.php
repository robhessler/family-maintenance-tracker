<?php

declare(strict_types=1);

namespace FMT\Http\Controllers;

use FMT\Auth\AuthException;
use FMT\Http\Context;
use FMT\Http\Response;
use FMT\Http\Router;

/** The signed-in user's own security settings. */
final class AccountController extends Controller
{
    public function routes(Router $r): void
    {
        $r->add('GET', '/account', $this->show(...), 'user');
        $r->add('POST', '/account/password', $this->password(...), 'user');
        $r->add('POST', '/account/sessions/end-others', $this->endOthers(...), 'user');
        $r->add('POST', '/account/recovery-codes', $this->newCodes(...), 'user');
    }

    private function show(Context $ctx, ?string $error = null, int $status = 200): Response
    {
        $s = $ctx->session;
        return $this->app->page($ctx, 'account/security', [
            'layout' => 'app',
            'sessions' => $this->app->sessions->listForUser($s['user_id']),
            'currentHash' => $s['id_hash'],
            'codesLeft' => $this->app->accounts->remainingRecoveryCodes($s['user_id']),
            'error' => $error,
        ], $status);
    }

    private function password(Context $ctx): Response
    {
        $req = $ctx->request;
        if ($req->raw('new_password') !== $req->raw('new_password_confirm')) {
            return $this->show($ctx, 'password.mismatch', 422);
        }
        try {
            $this->app->accounts->changePassword($ctx->session, $req->raw('current_password'), $req->raw('new_password'), $req->ip());
        } catch (AuthException $e) {
            return $this->show($ctx, $e->getMessage(), 422);
        }
        return Response::redirect('/account?msg=password.changed');
    }

    private function endOthers(Context $ctx): Response
    {
        $this->app->sessions->revokeAllForUser($ctx->session['user_id'], $ctx->session['id_hash']);
        return Response::redirect('/account?msg=sessions.ended');
    }

    private function newCodes(Context $ctx): Response
    {
        if ($r = $this->needsReauth($ctx, '/account')) {
            return $r;
        }
        $codes = $this->app->accounts->regenerateRecoveryCodes($ctx->session['user_id']);
        return $this->app->page($ctx, 'auth/recovery_codes', ['codes' => $codes, 'layout' => 'app']);
    }
}
