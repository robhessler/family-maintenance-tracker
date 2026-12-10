<?php

declare(strict_types=1);

namespace FMT\Domain;

use FMT\Auth\AuthException;
use FMT\Auth\Policy;
use FMT\Http\HttpError;
use FMT\Storage\ChangeFeed;
use FMT\Storage\Database;
use FMT\Support\Audit;
use FMT\Support\Clock;
use FMT\Support\Uuid;

/**
 * Explicit medical sharing. Only the person (or their representative) can grant or revoke.
 * Revocation takes effect on the server immediately and is pushed to the sync feed as an
 * access change, so devices purge revoked content when they next connect.
 */
final class GrantService
{
    public function __construct(private readonly Database $db, private readonly Policy $policy, private readonly Audit $audit)
    {
    }

    /**
     * @param list<string> $sections for scope 'sections'
     * @param array{view?: bool, edit?: bool, download?: bool, offline?: bool} $actions
     */
    public function grant(array $session, string $personId, string $granteeId, string $scopeType, array $sections, array $actions, ?string $expiresOn, string $ip): string
    {
        if (!$this->policy->canManageGrants($session, $personId)) {
            throw HttpError::notFound();
        }
        if (!in_array($scopeType, ['timeline', 'sections'], true)) {
            throw new AuthException('grants.invalid_scope');
        }
        $sections = array_values(array_unique(array_intersect($sections, Policy::MEDICAL_SECTIONS)));
        if ($scopeType === 'sections' && $sections === []) {
            throw new AuthException('grants.pick_sections');
        }
        $grantee = $this->db->one(
            "SELECT id, role FROM app_user WHERE id = ? AND household_id = ? AND status = 'active' AND role IN ('owner','adult','medical_collaborator')",
            [$granteeId, $session['household_id']],
        );
        if ($grantee === null || $grantee['id'] === $session['user_id']) {
            throw new AuthException('grants.invalid_grantee');
        }
        $person = $this->db->one('SELECT user_id FROM person_profile WHERE id = ?', [$personId]);
        if ($person['user_id'] === $grantee['id']) {
            throw new AuthException('grants.invalid_grantee');
        }
        $expiresAt = null;
        if ($expiresOn !== null && $expiresOn !== '') {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $expiresOn, new \DateTimeZone('UTC'));
            if ($d === false || $d->format('Y-m-d') !== $expiresOn || $d <= Clock::now()) {
                throw new AuthException('grants.invalid_expiry');
            }
            $expiresAt = $d->modify('+1 day')->format('Y-m-d H:i:s.u'); // valid through the chosen day
        }
        $view = true; // every grant includes viewing; editing is a separate, explicit choice
        $edit = (bool) ($actions['edit'] ?? false);
        return $this->db->transaction(function () use ($session, $personId, $grantee, $scopeType, $sections, $view, $edit, $actions, $expiresAt, $ip): string {
            $id = Uuid::toBytes(Uuid::v7());
            $this->db->run(
                'INSERT INTO medical_access_grant (id, household_id, person_id, grantee_user_id, grantor_user_id, scope_type, can_view, can_edit, can_download, can_offline, expires_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $session['household_id'], $personId, $grantee['id'], $session['user_id'], $scopeType, (int) $view, (int) $edit, (int) ($actions['download'] ?? false), (int) ($actions['offline'] ?? false), $expiresAt, Clock::sqlNow()],
            );
            foreach ($sections as $section) {
                if ($scopeType === 'sections') {
                    $this->db->run('INSERT INTO medical_access_grant_scope (grant_id, household_id, section) VALUES (?, ?, ?)', [$id, $session['household_id'], $section]);
                }
            }
            (new ChangeFeed($this->db))->record($session['household_id'], 'medical_access_grant', $id, 'access_change', $personId);
            $this->audit->log('grant_create', $session['household_id'], $session['user_id'], 'grant', $id, $ip, $scopeType . ($edit ? ' edit' : ' view'));
            return $id;
        });
    }

    public function revoke(array $session, string $grantId, string $ip): void
    {
        $this->db->transaction(function () use ($session, $grantId, $ip): void {
            $grant = $this->db->one('SELECT * FROM medical_access_grant WHERE id = ? AND household_id = ? FOR UPDATE', [$grantId, $session['household_id']]);
            if ($grant === null || !$this->policy->canManageGrants($session, $grant['person_id'])) {
                throw HttpError::notFound();
            }
            if ($grant['revoked_at'] !== null) {
                return;
            }
            $this->db->run('UPDATE medical_access_grant SET revoked_at = ?, revoked_by = ? WHERE id = ?', [Clock::sqlNow(), $session['user_id'], $grantId]);
            (new ChangeFeed($this->db))->record($session['household_id'], 'medical_access_grant', $grantId, 'access_change', $grant['person_id']);
            $this->audit->log('grant_revoke', $session['household_id'], $session['user_id'], 'grant', $grantId, $ip);
        });
    }

    /**
     * Readable access list for the sharing page, e.g. "Jordan Helper: view only, expires 2027-06-30".
     * @return list<array<string, mixed>>
     */
    public function listForPerson(array $session, string $personId): array
    {
        if (!$this->policy->canManageGrants($session, $personId)) {
            throw HttpError::notFound();
        }
        $rows = $this->db->all(
            'SELECT g.*, u.display_name AS grantee_name FROM medical_access_grant g JOIN app_user u ON u.id = g.grantee_user_id
             WHERE g.person_id = ? ORDER BY g.revoked_at IS NULL DESC, g.created_at DESC',
            [$personId],
        );
        foreach ($rows as &$row) {
            $row['sections'] = array_column($this->db->all('SELECT section FROM medical_access_grant_scope WHERE grant_id = ?', [$row['id']]), 'section');
            $row['active'] = $row['revoked_at'] === null && ($row['expires_at'] === null || $row['expires_at'] > Clock::sqlNow());
        }
        return $rows;
    }

    /** People this user may share with. @return list<array<string, mixed>> */
    public function eligibleGrantees(array $session, string $personId): array
    {
        $person = $this->db->one('SELECT user_id FROM person_profile WHERE id = ?', [$personId]);
        return $this->db->all(
            "SELECT id, display_name, role FROM app_user WHERE household_id = ? AND status = 'active' AND role IN ('owner','adult','medical_collaborator') AND id <> ? AND (? IS NULL OR id <> ?) ORDER BY display_name",
            [$session['household_id'], $session['user_id'], $person['user_id'], $person['user_id']],
        );
    }
}
