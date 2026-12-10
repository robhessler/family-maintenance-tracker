<?php

declare(strict_types=1);

namespace FMT\Http\Controllers;

use FMT\Auth\AuthException;
use FMT\Http\Context;
use FMT\Http\Response;
use FMT\Http\Router;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QRMarkupSVG;
use FMT\Auth\Totp;

final class AuthController extends Controller
{
    public function routes(Router $r): void
    {
        $r->add('GET', '/', $this->home(...), 'user');
        $r->add('GET', '/login', $this->loginForm(...), 'public');
        $r->add('POST', '/login', $this->login(...), 'public');
        $r->add('GET', '/login/code', $this->codeForm(...), 'mfa');
        $r->add('POST', '/login/code', $this->code(...), 'mfa');
        $r->add('GET', '/setup-2fa', $this->enrollForm(...), 'enroll');
        $r->add('POST', '/setup-2fa', $this->enroll(...), 'enroll');
        $r->add('GET', '/invite/{token}', $this->inviteForm(...), 'public');
        $r->add('POST', '/invite/{token}', $this->invite(...), 'public');
        $r->add('GET', '/forgot', $this->forgotForm(...), 'public');
        $r->add('POST', '/forgot', $this->forgot(...), 'public');
        $r->add('GET', '/reset/{token}', $this->resetForm(...), 'public');
        $r->add('POST', '/reset/{token}', $this->reset(...), 'public');
        $r->add('POST', '/logout', $this->logout(...), 'public');
        $r->add('GET', '/reauth', $this->reauthForm(...), 'user');
        $r->add('POST', '/reauth', $this->reauth(...), 'user');
        $r->add('GET', '/healthz', static fn (): Response => Response::json(['status' => 'ok']), 'public');
    }

    private function home(Context $ctx): Response
    {
        $s = $ctx->session;
        return $this->app->page($ctx, 'home', [
            'layout' => 'app',
            'hasProfile' => $this->app->profiles->ownProfileId($s['user_id']) !== null,
            'canItems' => $this->app->policy->canUseHouseholdItems($s),
            'codesLeft' => $this->app->accounts->remainingRecoveryCodes($s['user_id']),
        ]);
    }

    private function loginForm(Context $ctx): Response
    {
        if (($ctx->session['state'] ?? null) === 'full') {
            return Response::redirect('/');
        }
        return $this->app->page($ctx, 'auth/login');
    }

    private function login(Context $ctx): Response
    {
        $req = $ctx->request;
        try {
            $user = $this->app->accounts->checkPassword($req->input('email'), $req->raw('password'), $req->ip());
        } catch (AuthException $e) {
            return $this->app->page($ctx, 'auth/login', ['error' => $e->getMessage(), 'email' => $req->input('email')], 422);
        }
        if ($ctx->session !== null) {
            $this->app->sessions->revokeHash($ctx->session['id_hash']);
        }
        $state = $user['totp_enabled_at'] !== null ? 'mfa_pending' : 'enroll';
        $token = $this->app->sessions->create($user['id'], $user['household_id'], $state, $req->userAgent());
        return $this->app->withSession(Response::redirect($state === 'enroll' ? '/setup-2fa' : '/login/code'), $req, $token);
    }

    private function codeForm(Context $ctx): Response
    {
        return $this->app->page($ctx, 'auth/code', ['recovery' => ($ctx->request->query['recovery'] ?? '') === '1']);
    }

    private function code(Context $ctx): Response
    {
        $req = $ctx->request;
        $s = $ctx->session;
        $recovery = $req->input('mode') === 'recovery';
        $ok = $recovery
            ? $this->app->accounts->useRecoveryCode($s['user_id'], $req->input('code'), $req->ip())
            : $this->app->accounts->verifyTotp($s['user_id'], $req->input('code'), $req->ip());
        if (!$ok) {
            return $this->app->page($ctx, 'auth/code', ['error' => 'mfa.code_wrong', 'recovery' => $recovery], 422);
        }
        $token = $this->app->sessions->upgrade($s, 'full', $req->userAgent());
        return $this->app->withSession(Response::redirect('/'), $req, $token);
    }

    private function enrollForm(Context $ctx, ?string $error = null, int $status = 200): Response
    {
        $s = $ctx->session;
        $context = 'totp-pending:' . bin2hex($s['id_hash']);
        if ($s['pending_totp_enc'] !== null) {
            $secret = $this->app->keys->decrypt($s['pending_totp_enc'], $context);
        } else {
            $secret = $this->app->accounts->newTotpSecret();
            $this->app->sessions->setPendingTotp($s['id_hash'], $this->app->keys->encrypt($secret, $context));
        }
        $uri = Totp::uri($secret, $s['email'], 'Family Maintenance Tracker');
        $qr = (new QRCode(new QROptions(['outputInterface' => QRMarkupSVG::class, 'outputBase64' => true, 'addQuietzone' => true])))->render($uri);
        return $this->app->page($ctx, 'auth/enroll', ['secret' => trim(chunk_split($secret, 4, ' ')), 'qr' => $qr, 'error' => $error], $status);
    }

    private function enroll(Context $ctx): Response
    {
        $s = $ctx->session;
        $req = $ctx->request;
        if ($s['pending_totp_enc'] === null) {
            return Response::redirect('/setup-2fa');
        }
        $secret = $this->app->keys->decrypt($s['pending_totp_enc'], 'totp-pending:' . bin2hex($s['id_hash']));
        try {
            $codes = $this->app->accounts->completeEnrollment($s['user_id'], $secret, $req->input('code'), $req->ip());
        } catch (AuthException $e) {
            return $this->enrollForm($ctx, $e->getMessage(), 422);
        }
        $token = $this->app->sessions->upgrade($s, 'full', $req->userAgent());
        $ctx->session = $this->app->sessions->load($token);
        return $this->app->withSession($this->app->page($ctx, 'auth/recovery_codes', ['codes' => $codes, 'layout' => 'app']), $req, $token);
    }

    private function inviteForm(Context $ctx, string $token): Response
    {
        if (!$this->app->accounts->tokenIsUsable($token, 'invite')) {
            return $this->app->page($ctx, 'auth/token_invalid', [], 410);
        }
        return $this->app->page($ctx, 'auth/invite', ['token' => $token]);
    }

    private function invite(Context $ctx, string $token): Response
    {
        $req = $ctx->request;
        if ($req->raw('password') !== $req->raw('password_confirm')) {
            return $this->app->page($ctx, 'auth/invite', ['token' => $token, 'error' => 'password.mismatch'], 422);
        }
        try {
            $user = $this->app->accounts->acceptInvite($token, $req->raw('password'), $req->ip());
        } catch (AuthException $e) {
            if ($e->getMessage() === 'token.invalid') {
                return $this->app->page($ctx, 'auth/token_invalid', [], 410);
            }
            return $this->app->page($ctx, 'auth/invite', ['token' => $token, 'error' => $e->getMessage()], 422);
        }
        $session = $this->app->sessions->create($user['id'], $user['household_id'], 'enroll', $req->userAgent());
        return $this->app->withSession(Response::redirect('/setup-2fa'), $req, $session);
    }

    private function forgotForm(Context $ctx): Response
    {
        return $this->app->page($ctx, 'auth/forgot');
    }

    private function forgot(Context $ctx): Response
    {
        $this->app->accounts->requestPasswordReset($ctx->request->input('email'), $ctx->request->ip());
        return $this->app->page($ctx, 'auth/forgot', ['sent' => true]);
    }

    private function resetForm(Context $ctx, string $token): Response
    {
        if (!$this->app->accounts->tokenIsUsable($token, 'password_reset')) {
            return $this->app->page($ctx, 'auth/token_invalid', [], 410);
        }
        return $this->app->page($ctx, 'auth/reset', ['token' => $token]);
    }

    private function reset(Context $ctx, string $token): Response
    {
        $req = $ctx->request;
        if ($req->raw('password') !== $req->raw('password_confirm')) {
            return $this->app->page($ctx, 'auth/reset', ['token' => $token, 'error' => 'password.mismatch'], 422);
        }
        try {
            $this->app->accounts->completePasswordReset($token, $req->raw('password'), $req->ip());
        } catch (AuthException $e) {
            if ($e->getMessage() === 'token.invalid') {
                return $this->app->page($ctx, 'auth/token_invalid', [], 410);
            }
            return $this->app->page($ctx, 'auth/reset', ['token' => $token, 'error' => $e->getMessage()], 422);
        }
        return Response::redirect('/login?msg=password.reset_done');
    }

    private function logout(Context $ctx): Response
    {
        if ($ctx->session !== null) {
            $this->app->sessions->revokeHash($ctx->session['id_hash']);
        }
        return $this->app->clearSession(Response::redirect('/login?msg=login.signed_out'), $ctx->request);
    }

    private function reauthForm(Context $ctx): Response
    {
        return $this->app->page($ctx, 'auth/reauth', ['layout' => 'app', 'next' => $this->safeNext($ctx->request->input('next'))]);
    }

    private function reauth(Context $ctx): Response
    {
        $req = $ctx->request;
        $next = $this->safeNext($req->input('next'));
        if (!$this->app->accounts->reauthenticate($ctx->session, $req->raw('password'), $req->input('code'), $req->ip())) {
            return $this->app->page($ctx, 'auth/reauth', ['layout' => 'app', 'next' => $next, 'error' => 'reauth.failed'], 422);
        }
        $this->app->sessions->markReauthenticated($ctx->session['id_hash']);
        return Response::redirect($next);
    }

    private function safeNext(string $next): string
    {
        return preg_match('#^/[A-Za-z0-9/_-]*$#', $next) === 1 ? $next : '/';
    }
}
