<?php

declare(strict_types=1);

namespace FMT\Http;

use FMT\Auth\AccountService;
use FMT\Auth\Policy;
use FMT\Auth\RateLimiter;
use FMT\Auth\SessionManager;
use FMT\Domain\GrantService;
use FMT\Domain\ProfileService;
use FMT\Http\Controllers\AccountController;
use FMT\Http\Controllers\AuthController;
use FMT\Http\Controllers\MedicalController;
use FMT\Http\Controllers\UserController;
use FMT\Storage\Database;
use FMT\Storage\Keyring;
use FMT\Support\Audit;
use FMT\Support\Mailer;
use Throwable;

/** HTTP kernel: session, access level, CSRF, routing and error pages. Testable without a server. */
final class App
{
    public readonly SessionManager $sessions;
    public readonly AccountService $accounts;
    public readonly Policy $policy;
    public readonly ProfileService $profiles;
    public readonly GrantService $grants;
    public readonly View $view;
    private readonly Csrf $csrf;
    private readonly Router $router;

    public function __construct(
        public readonly Database $db,
        public readonly Keyring $keys,
        public readonly Mailer $mailer,
        public readonly string $baseUrl,
        string $templateDir,
        private readonly bool $debug = false,
    ) {
        $audit = new Audit($db, $keys);
        $this->sessions = new SessionManager($db);
        $this->accounts = new AccountService($db, $keys, new RateLimiter($db, $keys), $audit, $mailer, rtrim($baseUrl, '/'));
        $this->policy = new Policy($db);
        $this->profiles = new ProfileService($db, $this->policy, $audit);
        $this->grants = new GrantService($db, $this->policy, $audit);
        $this->view = new View($templateDir);
        $this->csrf = new Csrf($keys);
        $this->router = new Router();
        (new AuthController($this))->routes($this->router);
        (new AccountController($this))->routes($this->router);
        (new UserController($this))->routes($this->router);
        (new MedicalController($this))->routes($this->router);
    }

    public function sessionCookieName(Request $request): string
    {
        return $request->isHttps() ? '__Host-fmt' : 'fmt_session';
    }

    public function handle(Request $request): Response
    {
        $setPre = null;
        try {
            $session = $this->sessions->load($request->cookie($this->sessionCookieName($request)));
            if ($session !== null) {
                $binding = 's:' . bin2hex($session['id_hash']);
            } else {
                $pre = $request->cookie(Csrf::PRE_COOKIE);
                if ($pre === null || preg_match('/^[A-Za-z0-9_-]{43}$/', $pre) !== 1) {
                    $pre = $setPre = SessionManager::randomToken();
                }
                $binding = 'p:' . $pre;
            }
            $ctx = new Context($request, $session, $this->csrf->tokenFor($binding));

            $methodMismatch = false;
            $route = $this->router->match($request->method, $request->path, $methodMismatch);
            if ($route === null) {
                throw new HttpError($methodMismatch ? 405 : 404);
            }
            if ($request->method !== 'GET' && !$this->csrf->valid($binding, $request->input('_csrf'))) {
                throw new HttpError(419);
            }
            $redirect = $this->gate($route['access'], $session);
            $response = $redirect ?? ($route['handler'])($ctx, ...array_values($route['params']));
        } catch (HttpError $e) {
            $response = $this->errorPage($e->status, $e->getMessage(), $ctx ?? null);
        } catch (Throwable $e) {
            error_log('[fmt] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            $response = $this->errorPage(500, $this->debug ? $e->getMessage() : 'Something went wrong.', $ctx ?? null);
        }
        if ($setPre !== null) {
            $response->withCookie(Csrf::PRE_COOKIE, $setPre);
        }
        foreach (SecurityHeaders::all($request->isHttps()) as $name => $value) {
            $response->headers[$name] = $value;
        }
        return $response;
    }

    /** Returns a redirect when the session doesn't meet the route's access level. */
    private function gate(string $access, ?array $session): ?Response
    {
        $state = $session['state'] ?? null;
        return match ($access) {
            'public' => null,
            'mfa' => $state === 'mfa_pending' ? null : Response::redirect('/login'),
            'enroll' => $state === 'enroll' ? null : Response::redirect('/login'),
            'user' => match ($state) {
                'full' => null,
                'mfa_pending' => Response::redirect('/login/code'),
                'enroll' => Response::redirect('/setup-2fa'),
                default => Response::redirect('/login'),
            },
            'owner' => $state !== 'full' ? Response::redirect('/login') : ($this->policy->canAdminister($session) ? null : throw new HttpError(404)),
            default => throw new HttpError(500),
        };
    }

    /** Sets the session cookie on a response. */
    public function withSession(Response $response, Request $request, string $token): Response
    {
        return $response->withCookie($this->sessionCookieName($request), $token);
    }

    public function clearSession(Response $response, Request $request): Response
    {
        return $response->withCookie($this->sessionCookieName($request), '', 1);
    }

    /** @param array<string, mixed> $data */
    public function page(Context $ctx, string $template, array $data = [], int $status = 200): Response
    {
        return new Response($this->view->render($template, $ctx->viewData($data)), $status);
    }

    private function errorPage(int $status, string $message, ?Context $ctx): Response
    {
        $data = ['status' => $status, 'message' => $message, 'csrf' => $ctx?->csrfToken ?? '', 'me' => $ctx?->session, 'flash' => null];
        $data['layout'] = ($ctx?->session['state'] ?? null) === 'full' ? 'app' : 'auth';
        return new Response($this->view->render('error', $data), $status);
    }
}
