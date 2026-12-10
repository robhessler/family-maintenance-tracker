<?php

declare(strict_types=1);

namespace FMT\Fixtures;

use FMT\Storage\ChangeFeed;
use FMT\Storage\Database;
use FMT\Support\Clock;
use FMT\Support\Uuid;

/**
 * Synthetic development data. Every name, date and fact here is invented.
 * Never load real household or medical information into development or test databases.
 */
final class SyntheticFixtures
{
    /** @var array<string, string> name => binary id */
    public array $ids = [];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, string> */
    public function load(): array
    {
        $this->db->transaction(function (Database $db): void {
            $feed = new ChangeFeed($db);
            $now = Clock::sqlNow();
            $h = $this->id('household');
            $db->run('INSERT INTO household (id, name, install_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?)', [$h, 'Example Household', $this->id('install'), $now, $now]);

            $users = [
                'owner' => ['Alex Example', 'alex@example.invalid', 'owner'],
                'adult' => ['Sam Example', 'sam@example.invalid', 'adult'],
                'caregiver' => ['Jordan Helper', 'jordan@example.invalid', 'medical_collaborator'],
            ];
            foreach ($users as $key => [$name, $email, $role]) {
                $db->run('INSERT INTO app_user (id, household_id, display_name, email, role, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$this->id($key), $h, $name, $email, $role, 'invited', $now, $now]);
            }
            $owner = $this->ids['owner'];

            foreach (['alex' => ['Alex Example', 'owner'], 'sam' => ['Sam Example', 'adult']] as $key => [$name, $userKey]) {
                $pid = $this->id("person_{$key}");
                $rev = $feed->record($h, 'person_profile', $pid, 'upsert', $pid);
                $db->run('INSERT INTO person_profile (id, household_id, user_id, display_name, revision, created_by, created_at, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$pid, $h, $this->ids[$userKey], $name, $rev, $owner, $now, $owner, $now]);
            }

            $items = [
                'car' => ['vehicle', null, 'Family hatchback', 'household'],
                'house' => ['home', null, 'House', 'household'],
                'furnace' => ['equipment', 'house', 'Gas furnace', 'household'],
                'dog' => ['pet', null, 'Biscuit (dog)', 'household'],
                'bike' => ['vehicle', null, "Sam's private e-bike", 'private'],
            ];
            foreach ($items as $key => [$category, $parent, $name, $visibility]) {
                $iid = $this->id($key);
                $rev = $feed->record($h, 'item', $iid, 'upsert');
                $itemOwner = $key === 'bike' ? $this->ids['adult'] : $owner;
                $db->run('INSERT INTO item (id, household_id, category, parent_item_id, name, owner_user_id, visibility, revision, created_by, created_at, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$iid, $h, $category, $parent ? $this->ids[$parent] : null, $name, $itemOwner, $visibility, $rev, $itemOwner, $now, $itemOwner, $now]);
            }
            $db->run('INSERT INTO vehicle_detail (item_id, household_id, make, model, model_year, distance_unit) VALUES (?, ?, ?, ?, ?, ?)', [$this->ids['car'], $h, 'Examplemotors', 'Hatch', 2019, 'km']);
            $db->run('INSERT INTO equipment_detail (item_id, household_id, manufacturer, installed_on, warranty_expires_on) VALUES (?, ?, ?, ?, ?)', [$this->ids['furnace'], $h, 'Sample Heating Co', '2018-10-01', '2028-10-01']);
            $db->run('INSERT INTO pet_detail (item_id, household_id, species, breed, birth_date, birth_date_precision) VALUES (?, ?, ?, ?, ?, ?)', [$this->ids['dog'], $h, 'dog', 'Mixed', '2020-05-01', 'month']);

            $odo = $this->id('odo1');
            $db->run('INSERT INTO odometer_reading (id, household_id, item_id, reading, unit, read_on, revision, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$odo, $h, $this->ids['car'], 84250, 'km', '2026-11-15', $feed->record($h, 'odometer_reading', $odo, 'upsert'), $owner, $now]);

            foreach (['garage' => ['Corner Garage', 'mechanic'], 'vet' => ['Maple Street Vet', 'vet']] as $key => [$name, $type]) {
                $pid = $this->id($key);
                $db->run('INSERT INTO provider (id, household_id, name, provider_type, revision, created_by, created_at, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$pid, $h, $name, $type, $feed->record($h, 'provider', $pid, 'upsert'), $owner, $now, $owner, $now]);
            }

            $rule = $this->id('oil_rule');
            $db->run('INSERT INTO task_rule (id, household_id, item_id, title, schedule_type, interval_count, interval_unit, distance_interval, anchor_policy, assignee_user_id, owner_user_id, revision, created_by, created_at, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$rule, $h, $this->ids['car'], 'Oil and filter change', 'interval', 6, 'month', 8000, 'completion', $owner, $owner, $feed->record($h, 'task_rule', $rule, 'upsert'), $owner, $now, $owner, $now]);
            $occ = $this->id('oil_occ');
            $db->run('INSERT INTO task_occurrence (id, household_id, task_rule_id, due_date, due_odometer, revision, created_at, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$occ, $h, $rule, '2027-05-15', 92250, $feed->record($h, 'task_occurrence', $occ, 'upsert'), $now, $owner, $now]);

            $rec = $this->id('oil_record');
            $db->run('INSERT INTO service_record (id, household_id, item_id, performed_on, title, provider_id, cost_amount, cost_currency, odometer, owner_user_id, revision, created_by, created_at, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$rec, $h, $this->ids['car'], '2026-11-15', 'Oil and filter change', $this->ids['garage'], '89.95', 'CAD', 84250, $owner, $feed->record($h, 'service_record', $rec, 'upsert'), $owner, $now, $owner, $now]);

            $filter = $this->id('filter_rule');
            $db->run('INSERT INTO task_rule (id, household_id, item_id, title, schedule_type, interval_count, interval_unit, anchor_policy, assignee_user_id, owner_user_id, revision, created_by, created_at, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$filter, $h, $this->ids['furnace'], 'Replace furnace filter', 'interval', 3, 'month', 'completion', $this->ids['adult'], $owner, $feed->record($h, 'task_rule', $filter, 'upsert'), $owner, $now, $owner, $now]);
        });
        return $this->ids;
    }

    private function id(string $name): string
    {
        return $this->ids[$name] = Uuid::toBytes(Uuid::v7());
    }
}
