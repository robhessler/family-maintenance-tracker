<?php

declare(strict_types=1);

namespace FMT\Http\Controllers;

use FMT\Auth\AuthException;
use FMT\Auth\Policy;
use FMT\Http\Context;
use FMT\Http\HttpError;
use FMT\Http\Response;
use FMT\Http\Router;
use FMT\Support\Uuid;

/** Medical profiles and sharing. Clinical records arrive in Stage 2. */
final class MedicalController extends Controller
{
    public function routes(Router $r): void
    {
        $r->add('GET', '/medical', $this->index(...), 'user');
        $r->add('POST', '/medical/claim', $this->claim(...), 'user');
        $r->add('POST', '/medical/dependants', $this->dependant(...), 'user');
        $r->add('GET', '/medical/{id}', $this->show(...), 'user');
        $r->add('GET', '/medical/{id}/sharing', $this->sharing(...), 'user');
        $r->add('POST', '/medical/{id}/sharing', $this->grant(...), 'user');
        $r->add('POST', '/medical/{id}/sharing/{grant}/revoke', $this->revoke(...), 'user');
    }

    private function index(Context $ctx, ?string $error = null, int $status = 200): Response
    {
        $s = $ctx->session;
        return $this->app->page($ctx, 'medical/index', [
            'layout' => 'app',
            'profiles' => $this->app->profiles->accessible($s),
            'hasOwn' => $this->app->profiles->ownProfileId($s['user_id']) !== null,
            'canCreate' => in_array($s['role'], ['owner', 'adult'], true),
            'error' => $error,
        ], $status);
    }

    private function claim(Context $ctx): Response
    {
        if ($r = $this->needsReauth($ctx, '/medical')) {
            return $r;
        }
        $id = $this->app->profiles->claimOwn($ctx->session, $ctx->request->ip());
        return Response::redirect('/medical/' . Uuid::fromBytes($id));
    }

    private function dependant(Context $ctx): Response
    {
        if ($r = $this->needsReauth($ctx, '/medical')) {
            return $r;
        }
        try {
            $id = $this->app->profiles->createDependant($ctx->session, $ctx->request->input('name'), $ctx->request->input('basis'), $ctx->request->ip());
        } catch (AuthException $e) {
            return $this->index($ctx, $e->getMessage(), 422);
        }
        return Response::redirect('/medical/' . Uuid::fromBytes($id));
    }

    private function show(Context $ctx, string $id): Response
    {
        $personId = $this->id($id);
        $access = $this->app->policy->medicalAccess($ctx->session, $personId);
        if (!$access['view']) {
            throw HttpError::notFound();
        }
        $person = $this->app->profiles->getForView($ctx->session, $personId);
        $sections = [];
        foreach ($access['grants'] as $g) {
            foreach ($g['scopes'] as $scope) {
                if ($scope['section'] !== null) {
                    $sections[] = $scope['section'];
                }
            }
        }
        return $this->app->page($ctx, 'medical/show', [
            'layout' => 'app',
            'person' => $person,
            'uuid' => $id,
            'access' => $access,
            'visibleSections' => $access['full'] || $access['manage'] ? Policy::MEDICAL_SECTIONS : array_values(array_unique($sections)),
        ]);
    }

    private function sharing(Context $ctx, string $id, ?string $error = null, int $status = 200): Response
    {
        $personId = $this->id($id);
        if (!$this->app->policy->canManageGrants($ctx->session, $personId)) {
            throw HttpError::notFound();
        }
        if ($r = $this->needsReauth($ctx, "/medical/{$id}/sharing")) {
            return $r;
        }
        return $this->app->page($ctx, 'medical/sharing', [
            'layout' => 'app',
            'person' => $this->app->profiles->getForView($ctx->session, $personId),
            'uuid' => $id,
            'grants' => $this->app->grants->listForPerson($ctx->session, $personId),
            'grantees' => $this->app->grants->eligibleGrantees($ctx->session, $personId),
            'sections' => Policy::MEDICAL_SECTIONS,
            'error' => $error,
        ], $status);
    }

    private function grant(Context $ctx, string $id): Response
    {
        $personId = $this->id($id);
        if (!$this->app->policy->canManageGrants($ctx->session, $personId)) {
            throw HttpError::notFound();
        }
        if ($r = $this->needsReauth($ctx, "/medical/{$id}/sharing")) {
            return $r;
        }
        $req = $ctx->request;
        $grantee = $req->input('grantee');
        try {
            $this->app->grants->grant(
                $ctx->session,
                $personId,
                Uuid::isValid($grantee) ? Uuid::toBytes($grantee) : '',
                $req->input('scope'),
                $req->inputList('sections'),
                ['edit' => $req->input('can_edit') === '1', 'download' => $req->input('can_download') === '1', 'offline' => $req->input('can_offline') === '1'],
                $req->input('expires_on'),
                $req->ip(),
            );
        } catch (AuthException $e) {
            return $this->sharing($ctx, $id, $e->getMessage(), 422);
        }
        return Response::redirect("/medical/{$id}/sharing?msg=grants.created");
    }

    private function revoke(Context $ctx, string $id, string $grant): Response
    {
        $this->id($id);
        $this->app->grants->revoke($ctx->session, $this->id($grant), $ctx->request->ip());
        return Response::redirect("/medical/{$id}/sharing?msg=grants.revoked");
    }
}
