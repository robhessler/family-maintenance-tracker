<?php

declare(strict_types=1);

namespace FMT\Auth;

use FMT\Storage\Database;
use FMT\Support\Clock;

/**
 * Central authorization. Every controller and service asks here; nothing is allowed by default.
 *
 * Rules (handover section 5):
 *  - Owner administers the household but gets NO automatic access to anyone's medical content.
 *  - Adult: household-visible non-medical items, their own private items, own/represented
 *    medical profiles, and medical content explicitly granted to them.
 *  - Medical collaborator: only explicitly granted medical content. No household items.
 *  - Child / guest: disabled in the MVP; denied everything.
 *  - Assignee, watcher, relationship and Owner status never confer medical access.
 *
 * $user is the app_user row (or session row joined with it): needs id, household_id, role, status.
 */
final class Policy
{
    public const MEDICAL_SECTIONS = [
        'appointments', 'conditions', 'allergies', 'medications', 'prescriptions', 'tests',
        'referrals', 'observations', 'symptoms', 'vaccinations', 'procedures', 'devices', 'documents', 'summary',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    public function isActive(array $user): bool
    {
        return ($user['status'] ?? $user['user_status'] ?? null) === 'active';
    }

    public function canAdminister(array $user): bool
    {
        return $this->isActive($user) && $user['role'] === 'owner';
    }

    public function canUseHouseholdItems(array $user): bool
    {
        return $this->isActive($user) && in_array($user['role'], ['owner', 'adult'], true);
    }

    /** @param array<string, mixed> $item row with household_id, visibility, owner_user_id */
    public function canViewItem(array $user, array $item): bool
    {
        if (!$this->canUseHouseholdItems($user) || $item['household_id'] !== $user['household_id'] || $item['deleted_at'] !== null) {
            return false;
        }
        return $item['visibility'] === 'household' || $item['owner_user_id'] === $this->userId($user);
    }

    public function canEditItem(array $user, array $item): bool
    {
        return $this->canViewItem($user, $item);
    }

    /** Only the record owner may change who can see a record. */
    public function canChangeVisibility(array $user, array $item): bool
    {
        return $this->canViewItem($user, $item) && $item['owner_user_id'] === $this->userId($user);
    }

    /**
     * Effective medical permissions of $user over a person.
     * @return array{view: bool, edit: bool, download: bool, offline: bool, manage: bool, full: bool, grants: list<array<string, mixed>>}
     */
    public function medicalAccess(array $user, string $personId): array
    {
        $none = ['view' => false, 'edit' => false, 'download' => false, 'offline' => false, 'manage' => false, 'full' => false, 'grants' => []];
        if (!$this->isActive($user) || !in_array($user['role'], ['owner', 'adult', 'medical_collaborator'], true)) {
            return $none;
        }
        $uid = $this->userId($user);
        $person = $this->db->one('SELECT id, household_id, user_id, deleted_at FROM person_profile WHERE id = ?', [$personId]);
        if ($person === null || $person['household_id'] !== $user['household_id'] || $person['deleted_at'] !== null) {
            return $none;
        }
        // The person themselves, or an explicitly recorded representative (never the Owner role).
        if ($user['role'] !== 'medical_collaborator') {
            $isSelf = $person['user_id'] !== null && $person['user_id'] === $uid;
            $isRep = !$isSelf && $person['user_id'] === null && $this->db->one(
                'SELECT 1 FROM person_representative WHERE person_id = ? AND user_id = ? AND revoked_at IS NULL',
                [$personId, $uid],
            ) !== null;
            if ($isSelf || $isRep) {
                return ['view' => true, 'edit' => true, 'download' => true, 'offline' => true, 'manage' => true, 'full' => true, 'grants' => []];
            }
        }
        $grants = $this->activeGrants($personId, $uid);
        if ($grants === []) {
            return $none;
        }
        $access = $none;
        $access['grants'] = $grants;
        foreach ($grants as $g) {
            $access['view'] = $access['view'] || (bool) $g['can_view'];
            $access['edit'] = $access['edit'] || (bool) $g['can_edit'];
            $access['download'] = $access['download'] || (bool) $g['can_download'];
            $access['offline'] = $access['offline'] || (bool) $g['can_offline'];
            $access['full'] = $access['full'] || $g['scope_type'] === 'timeline';
        }
        return $access;
    }

    /**
     * Can $user do $action ('view'|'edit'|'download'|'offline') on the given part of a person's
     * medical record? $section narrows to a section; $recordType/$recordId to one record.
     */
    public function canMedical(array $user, string $personId, string $action, ?string $section = null, ?string $recordType = null, ?string $recordId = null): bool
    {
        $access = $this->medicalAccess($user, $personId);
        if ($access['manage']) {
            return true;
        }
        foreach ($access['grants'] as $g) {
            if (!$g['can_' . $action]) {
                continue;
            }
            if ($g['scope_type'] === 'timeline') {
                return true;
            }
            foreach ($g['scopes'] as $scope) {
                if ($g['scope_type'] === 'sections' && $section !== null && $scope['section'] === $section) {
                    return true;
                }
                if ($g['scope_type'] === 'records' && $recordId !== null && $scope['record_type'] === $recordType && $scope['record_id'] === $recordId) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Only the person or their representative may share; grantees can never re-delegate. */
    public function canManageGrants(array $user, string $personId): bool
    {
        return $this->medicalAccess($user, $personId)['manage'];
    }

    /** @return list<array<string, mixed>> grants with their scope rows */
    private function activeGrants(string $personId, string $granteeId): array
    {
        $grants = $this->db->all(
            'SELECT * FROM medical_access_grant WHERE person_id = ? AND grantee_user_id = ? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > ?)',
            [$personId, $granteeId, Clock::sqlNow()],
        );
        foreach ($grants as &$g) {
            $g['scopes'] = $this->db->all('SELECT section, record_type, record_id FROM medical_access_grant_scope WHERE grant_id = ?', [$g['id']]);
        }
        return $grants;
    }

    private function userId(array $user): string
    {
        return $user['user_id'] ?? $user['id'];
    }
}
