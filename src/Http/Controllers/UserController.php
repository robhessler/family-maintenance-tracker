<?php

declare(strict_types=1);

namespace FMT\Http\Controllers;

use FMT\Auth\AuthException;
use FMT\Http\Context;
use FMT\Http\Response;
use FMT\Http\Router;

/**
 * Owner-only household administration. Deliberately absent: editing another person's email,
 * password, two-step sign-in or medical profile, and any "view as" feature.
 */
final class UserController extends Controller
{
    public function routes(Router $r): void
    {
        $r->add('GET', '/users', $this->index(...), 'owner');
        $r->add('POST', '/users/invite', $this->invite(...), 'owner');
        $r->add('POST', '/users/{id}/deactivate', $this->deactivate(...), 'owner');
    }

    private function index(Context $ctx, ?string $error = null, int $status = 200): Response
    {
        if ($r = $this->needsReauth($ctx, '/users')) {
            return $r;
        }
        $users = $this->app->db->all(
            'SELECT id, display_name, email, role, status, totp_enabled_at, created_at FROM app_user WHERE household_id = ? ORDER BY status, display_name',
            [$ctx->session['household_id']],
        );
        return $this->app->page($ctx, 'users/index', ['layout' => 'app', 'users' => $users, 'error' => $error], $status);
    }

    private function invite(Context $ctx): Response
    {
        if ($r = $this->needsReauth($ctx, '/users')) {
            return $r;
        }
        $req = $ctx->request;
        try {
            $this->app->accounts->invite($ctx->session, $req->input('name'), $req->input('email'), $req->input('role'));
        } catch (AuthException $e) {
            return $this->index($ctx, $e->getMessage(), 422);
        }
        return Response::redirect('/users?msg=users.invited');
    }

    private function deactivate(Context $ctx, string $id): Response
    {
        if ($r = $this->needsReauth($ctx, '/users')) {
            return $r;
        }
        try {
            $this->app->accounts->deactivate($ctx->session, $this->id($id), $ctx->request->ip());
        } catch (AuthException $e) {
            return $this->index($ctx, $e->getMessage(), 422);
        }
        return Response::redirect('/users?msg=users.deactivated');
    }
}
