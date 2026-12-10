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
 * Person profiles for medical timelines.
 *  - Each adult creates their OWN profile; there is no way to create a profile linked to
 *    someone else's account (so an Owner can't claim or bind another person's profile).
 *  - A dependant (unlinked) profile records who represents it and why; the Owner role
 *    confers nothing.
 */
final class ProfileService
{
    public function __construct(private readonly Database $db, private readonly Policy $policy, private readonly Audit $audit)
    {
    }

    /** Creates the signed-in user's own profile (once). Returns its id. */
    public function claimOwn(array $session, string $ip): string
    {
        if (!in_array($session['role'], ['owner', 'adult'], true)) {
            throw new HttpError(403);
        }
        return $this->db->transaction(function () use ($session, $ip): string {
            $existing = $this->db->one('SELECT id FROM person_profile WHERE user_id = ? FOR UPDATE', [$session['user_id']]);
            if ($existing !== null) {
                return $existing['id'];
            }
            $id = Uuid::toBytes(Uuid::v7());
            $now = Clock::sqlNow();
            $rev = (new ChangeFeed($this->db))->record($session['household_id'], 'person_profile', $id, 'upsert', $id);
            $this->db->run(
                'INSERT INTO person_profile (id, household_id, user_id, display_name, claimed_at, revision, created_by, created_at, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $session['household_id'], $session['user_id'], $session['display_name'], $now, $rev, $session['user_id'], $now, $session['user_id'], $now],
            );
            $this->audit->log('profile_claim', $session['household_id'], $session['user_id'], 'person', $id, $ip);
            return $id;
        });
    }

    /** Creates an unlinked dependant profile; the creator becomes its documented representative. */
    public function createDependant(array $session, string $name, string $basis, string $ip): string
    {
        if (!in_array($session['role'], ['owner', 'adult'], true)) {
            throw new HttpError(403);
        }
        $name = trim($name);
        $basis = trim($basis);
        if ($name === '' || mb_strlen($name) > 120 || $basis === '' || mb_strlen($basis) > 160) {
            throw new AuthException('profile.invalid_dependant');
        }
        return $this->db->transaction(function () use ($session, $name, $basis, $ip): string {
            $id = Uuid::toBytes(Uuid::v7());
            $now = Clock::sqlNow();
            $rev = (new ChangeFeed($this->db))->record($session['household_id'], 'person_profile', $id, 'upsert', $id);
            $this->db->run(
                'INSERT INTO person_profile (id, household_id, display_name, revision, created_by, created_at, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $session['household_id'], $name, $rev, $session['user_id'], $now, $session['user_id'], $now],
            );
            $this->db->run(
                'INSERT INTO person_representative (household_id, person_id, user_id, basis, granted_by, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$session['household_id'], $id, $session['user_id'], $basis, $session['user_id'], $now],
            );
            $this->audit->log('dependant_create', $session['household_id'], $session['user_id'], 'person', $id, $ip);
            return $id;
        });
    }

    /**
     * Profiles the user can see at all, with their relationship. Profiles they can't access
     * are not listed or counted.
     * @return list<array<string, mixed>>
     */
    public function accessible(array $session): array
    {
        $rows = $this->db->all('SELECT id, user_id, display_name FROM person_profile WHERE household_id = ? AND deleted_at IS NULL ORDER BY display_name, id', [$session['household_id']]);
        $out = [];
        foreach ($rows as $row) {
            $access = $this->policy->medicalAccess($session, $row['id']);
            if (!$access['view']) {
                continue;
            }
            $row['relation'] = $row['user_id'] === $session['user_id'] ? 'self' : ($access['manage'] ? 'representative' : 'shared');
            $row['access'] = $access;
            $out[] = $row;
        }
        return $out;
    }

    public function ownProfileId(string $userId): ?string
    {
        return $this->db->one('SELECT id FROM person_profile WHERE user_id = ?', [$userId])['id'] ?? null;
    }

    /** @return array<string, mixed> */
    public function getForView(array $session, string $personId): array
    {
        if (!$this->policy->canMedical($session, $personId, 'view') && !$this->policy->medicalAccess($session, $personId)['view']) {
            throw HttpError::notFound();
        }
        return $this->db->one('SELECT id, user_id, display_name, birth_date, birth_date_precision FROM person_profile WHERE id = ?', [$personId]);
    }
}
