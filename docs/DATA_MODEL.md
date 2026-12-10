# Data model

Source of truth: `database/migrations/`. This document explains it. Status: **Stage 0 baseline** (foundation tables built and tested); medical clinical tables are designed below and arrive in Stages 2 and 4.

## Conventions

| Rule | How |
|---|---|
| Ids | UUIDv7 as `BINARY(16)`; created by the client for offline entities. Never an access credential. |
| Household boundary | Every owned table has `household_id`; children reference parents by `(household_id, parent_id)` composite foreign keys, so cross-household links fail in the database. |
| Revisions | `revision` = `sync_change_feed.seq` of the last committed change to that row. |
| Time | Instants: UTC `DATETIME(6)`. Appointments also store an IANA `timezone`. Date-only deadlines: `DATE`. Vague history: `DATE` + `*_precision` (`day`/`month`/`year`), never an invented 1 January. |
| Money | `cost_amount DECIMAL(12,2)` + `cost_currency CHAR(3)`; both NULL = unknown; `0.00` = free. A CHECK keeps them together. Totals never mix currencies. |
| Deletion | `deleted_at` soft delete (recoverable window). Permanent purge is a separate job (Stage 5). |
| Visibility | Non-medical: `household` or `private` (record owner only, no Owner bypass). Medical: private to the person plus explicit grants. |
| JSON | Not used for recurrence, permissions, prescriptions or searchable medical fields. |

## Entity relationships (foundation)

```mermaid
erDiagram
    household ||--o{ app_user : has
    household ||--o{ person_profile : has
    household ||--o{ item : owns
    household ||--o{ provider : knows
    app_user |o--o| person_profile : "claims (verified)"
    item ||--o{ item : "contains (home > equipment)"
    item ||--o| vehicle_detail : ""
    item ||--o| equipment_detail : ""
    item ||--o| pet_detail : ""
    item ||--o{ odometer_reading : ""
    item ||--o{ task_rule : ""
    person_profile ||--o{ task_rule : ""
    task_rule ||--o{ task_occurrence : "due instances"
    task_rule ||--o{ watcher : ""
    item ||--o{ appointment : ""
    person_profile ||--o{ appointment : ""
    appointment ||--o{ watcher : ""
    provider ||--o{ appointment : ""
    item ||--o{ service_record : ""
    service_record ||--o{ record_occurrence : "completes"
    task_occurrence ||--o| record_occurrence : ""
    provider ||--o{ provider_note : "private notes"
    person_profile ||--o{ medical_access_grant : ""
    app_user ||--o{ medical_access_grant : "grantee"
    medical_access_grant ||--o{ medical_access_grant_scope : ""
    app_user ||--o{ sync_device : ""
```

## Data dictionary (foundation, migration 0001)

| Table | Purpose | Notes |
|---|---|---|
| `household` | The one household in this install | timezone, units, currency, `install_id`, `sync_epoch` (bumped after a restore) |
| `app_user` | Accounts | roles `owner`, `adult`, `medical_collaborator` (`child`, `guest` reserved, disabled); encrypted TOTP seed; `totp_last_step` stops code replay; per-user reminder offsets |
| `user_session` | Server-side sessions | token stored only as SHA-256; idle, absolute and re-auth times; revocable |
| `recovery_code` | MFA recovery | hashed, single use |
| `auth_token` | Invite, verify, reset, email change | hashed, expiring, single use |
| `rate_limit` | Login/TOTP/recovery throttling | bucket = hash of action + subject |
| `person_profile` | A person who may have a medical timeline | linked to an account only through the verified claim flow; legal name and emergency contact encrypted |
| `item` | Vehicle, home, equipment, pet | `parent_item_id` for equipment in a home; owner + visibility |
| `vehicle_detail` / `equipment_detail` / `pet_detail` | Category fields | side tables, one row per item |
| `odometer_reading` | Distance history | source, supersession and confirmed-decrease flags keep provenance |
| `provider` / `provider_note` | Shared contacts / private notes | visit links follow patient permissions |
| `task_rule` | What should happen and how often | one-off, interval (day/week/month/year) or fixed annual; optional distance OR-condition; anchor policy per rule; assignee; reminder and overdue overrides; template key+version |
| `task_occurrence` | One due instance | due date and/or odometer; snooze (notification only) vs. deferral (revised target + reason); completion link |
| `appointment` | Booked visit or service | type, UTC start/end or all-day date + timezone, status incl. cancelled/missed, follow-up and reschedule links, stable `ics_uid` + `ics_sequence` |
| `service_record` | Completed non-medical work | cost, odometer, provider, appointment |
| `record_occurrence` | One visit completing several occurrences | each occurrence completed at most once |
| `watcher` | Extra reminder recipients | never grants access; reauthorized before each send |
| `attachment` | Files | one protected parent; random storage key; detected MIME; checksum; encryption + key version; staged/ready lifecycle |
| `medical_access_grant` (+ `_scope`) | Explicit medical sharing | timeline / sections / records; view, edit, download, offline flags; expiry and revocation |
| `sync_sequence`, `sync_change_feed` | Ordered committed feed | see D-008 |
| `change_history` | Field/group old→new per revision | encrypted values for medical entities; drives conflict detection and audit |
| `sync_device`, `sync_operation_receipt`, `sync_conflict` | Offline sync | idempotent operation receipts; conflicts stored encrypted |
| `security_audit` | Security events | minimal metadata, never clinical values or secrets |
| `mail_outbox` | Durable email queue | unique dedupe key per subject revision + recipient + stage; leases and bounded retries |
| `job_lock` | Cron job leases and catch-up windows | |
| `backup_manifest` | Backup runs | verified/failed, off-server status |
| `setting` | Installation settings | no secrets |

## Planned medical tables (Stages 2 and 4)

All carry `household_id` + `person_id` with composite keys to `person_profile`, so a record can't be linked to the wrong person. Clinical free text and names are encrypted at the application layer; only the minimum metadata needed for authorized filtering (type, dates, status) is plaintext.

| Table | Covers |
|---|---|
| `medical_visit` | Historical visits and outcomes (reuses `appointment` for scheduling; status distinguishes scheduled/completed/cancelled/missed) |
| `condition`, `illness_episode`, `condition_link` | Diagnoses (clinician-reported vs. user note, active/resolved, date precision) and episodes |
| `allergy`, `allergy_status` | Allergies/intolerances, plus "unknown" vs. "no known allergies" |
| `medication`, `medication_regimen_version` | The medication and its dated regimen versions (regimen fields are one conflict group) |
| `prescription`, `prescription_event` | Issued prescriptions and their issue/fill/refill/renewal/change/discontinue events |
| `test_order`, `test_result` | Ordered / scheduled / performed / result received / reviewed (who reported review) |
| `referral`, `referral_status_event` | Sent → acknowledged → waiting → booked → completed/cancelled |
| `observation` | Typed measurements (BP as systolic + diastolic), original unit and source |
| `symptom_note` | Dated symptom notes |
| `vaccination`, `procedure` | Vaccinations, surgeries, procedures, hospital stays |
| `medical_device`, `device_event` | Devices (e.g. CPAP), recorded settings, supplies and service events |
| `appointment_prep` | Questions, documents to bring, preparation, recommendations, next actions |
