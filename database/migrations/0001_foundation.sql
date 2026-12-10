-- Family Maintenance Tracker: foundation schema (Stage 0 baseline)
--
-- Conventions (see docs/DATA_MODEL.md):
--  * Offline-editable entities use client-generated UUIDv7 ids stored as BINARY(16).
--  * Every household-owned table carries household_id. Children reference parents with
--    composite foreign keys (household_id, parent_id) -> parent (household_id, id), so the
--    database itself rejects cross-household links.
--  * revision = sequence number from sync_change_feed of the last committed change.
--  * Instants are UTC DATETIME(6); date-only values are DATE (+ precision where history may be vague).
--  * deleted_at = soft delete (recoverable window); purge is a separate, explicit job.

SET NAMES utf8mb4;

-- ---------------------------------------------------------------- household & identity

CREATE TABLE household (
    id              BINARY(16)   NOT NULL,
    name            VARCHAR(120) NOT NULL,
    timezone        VARCHAR(64)  NOT NULL DEFAULT 'America/Toronto',
    locale          VARCHAR(16)  NOT NULL DEFAULT 'en-CA',
    distance_unit   ENUM('km','mi') NOT NULL DEFAULT 'km',
    currency        CHAR(3)      NOT NULL DEFAULT 'CAD',
    install_id      BINARY(16)   NOT NULL,
    sync_epoch      INT UNSIGNED NOT NULL DEFAULT 1,
    created_at      DATETIME(6)  NOT NULL,
    updated_at      DATETIME(6)  NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE app_user (
    id                  BINARY(16)   NOT NULL,
    household_id        BINARY(16)   NOT NULL,
    display_name        VARCHAR(120) NOT NULL,
    email               VARCHAR(254) NOT NULL,
    email_verified_at   DATETIME(6)  NULL,
    role                ENUM('owner','adult','medical_collaborator','child','guest') NOT NULL,
    status              ENUM('invited','active','suspended','deactivated') NOT NULL DEFAULT 'invited',
    password_hash       VARCHAR(255) NULL,
    totp_secret_enc     VARBINARY(512) NULL,       -- encrypted with app key, see Crypto
    totp_key_version    SMALLINT UNSIGNED NULL,
    totp_enabled_at     DATETIME(6)  NULL,
    totp_last_step      BIGINT UNSIGNED NULL,      -- replay prevention
    reminder_offsets    VARCHAR(64)  NULL,         -- e.g. "14,2" (days); NULL = installation default
    created_at          DATETIME(6)  NOT NULL,
    updated_at          DATETIME(6)  NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_email (email),
    UNIQUE KEY uq_user_household (household_id, id),
    CONSTRAINT fk_user_household FOREIGN KEY (household_id) REFERENCES household (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_session (
    id_hash         BINARY(32)   NOT NULL,          -- SHA-256 of the session token
    user_id         BINARY(16)   NOT NULL,
    created_at      DATETIME(6)  NOT NULL,
    last_seen_at    DATETIME(6)  NOT NULL,
    reauth_at       DATETIME(6)  NULL,              -- last recent re-authentication
    expires_at      DATETIME(6)  NOT NULL,          -- absolute expiry
    revoked_at      DATETIME(6)  NULL,
    user_agent      VARCHAR(255) NULL,
    PRIMARY KEY (id_hash),
    KEY ix_session_user (user_id),
    CONSTRAINT fk_session_user FOREIGN KEY (user_id) REFERENCES app_user (id)
) ENGINE=InnoDB;

CREATE TABLE recovery_code (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BINARY(16)   NOT NULL,
    code_hash   VARCHAR(255) NOT NULL,
    used_at     DATETIME(6)  NULL,
    created_at  DATETIME(6)  NOT NULL,
    PRIMARY KEY (id),
    KEY ix_recovery_user (user_id),
    CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES app_user (id)
) ENGINE=InnoDB;

CREATE TABLE auth_token (
    token_hash  BINARY(32)   NOT NULL,
    user_id     BINARY(16)   NOT NULL,
    purpose     ENUM('invite','email_verify','password_reset','email_change') NOT NULL,
    payload     VARCHAR(254) NULL,                  -- e.g. pending new email
    expires_at  DATETIME(6)  NOT NULL,
    used_at     DATETIME(6)  NULL,
    created_at  DATETIME(6)  NOT NULL,
    PRIMARY KEY (token_hash),
    KEY ix_token_user (user_id, purpose),
    CONSTRAINT fk_token_user FOREIGN KEY (user_id) REFERENCES app_user (id)
) ENGINE=InnoDB;

CREATE TABLE rate_limit (
    bucket          VARBINARY(64) NOT NULL,         -- hash of action + subject (ip/email/user)
    hits            INT UNSIGNED NOT NULL,
    window_start    DATETIME(6)  NOT NULL,
    blocked_until   DATETIME(6)  NULL,
    PRIMARY KEY (bucket)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- people & items

-- A person whose medical timeline may be kept. Linked to an account when the person
-- claims it through the verified flow; dependants stay unlinked (representative setup).
CREATE TABLE person_profile (
    id                  BINARY(16)   NOT NULL,
    household_id        BINARY(16)   NOT NULL,
    user_id             BINARY(16)   NULL,
    display_name        VARCHAR(120) NOT NULL,
    legal_name_enc      VARBINARY(1024) NULL,
    birth_date          DATE         NULL,
    birth_date_precision ENUM('day','month','year') NULL,
    emergency_contact_enc VARBINARY(2048) NULL,
    claimed_at          DATETIME(6)  NULL,
    revision            BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_by          BINARY(16)   NOT NULL,
    created_at          DATETIME(6)  NOT NULL,
    updated_by          BINARY(16)   NOT NULL,
    updated_at          DATETIME(6)  NOT NULL,
    deleted_at          DATETIME(6)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_person_household (household_id, id),
    UNIQUE KEY uq_person_user (user_id),
    CONSTRAINT fk_person_household FOREIGN KEY (household_id) REFERENCES household (id),
    CONSTRAINT fk_person_user FOREIGN KEY (household_id, user_id) REFERENCES app_user (household_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Non-medical things: vehicles, homes, equipment/appliances, pets.
CREATE TABLE item (
    id              BINARY(16)   NOT NULL,
    household_id    BINARY(16)   NOT NULL,
    category        ENUM('vehicle','home','equipment','pet') NOT NULL,
    parent_item_id  BINARY(16)   NULL,               -- equipment inside a home
    name            VARCHAR(160) NOT NULL,
    owner_user_id   BINARY(16)   NOT NULL,           -- record owner (for Private)
    visibility      ENUM('household','private') NOT NULL DEFAULT 'household',
    notes           TEXT         NULL,
    status          ENUM('active','retired') NOT NULL DEFAULT 'active',
    revision        BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_by      BINARY(16)   NOT NULL,
    created_at      DATETIME(6)  NOT NULL,
    updated_by      BINARY(16)   NOT NULL,
    updated_at      DATETIME(6)  NOT NULL,
    deleted_at      DATETIME(6)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_item_household (household_id, id),
    KEY ix_item_list (household_id, category, status),
    CONSTRAINT fk_item_household FOREIGN KEY (household_id) REFERENCES household (id),
    CONSTRAINT fk_item_parent FOREIGN KEY (household_id, parent_item_id) REFERENCES item (household_id, id),
    CONSTRAINT fk_item_owner FOREIGN KEY (household_id, owner_user_id) REFERENCES app_user (household_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vehicle_detail (
    item_id         BINARY(16)   NOT NULL,
    household_id    BINARY(16)   NOT NULL,
    make            VARCHAR(60)  NULL,
    model           VARCHAR(60)  NULL,
    model_year      SMALLINT UNSIGNED NULL,
    vin             VARCHAR(17)  NULL,
    plate           VARCHAR(16)  NULL,
    distance_unit   ENUM('km','mi') NOT NULL DEFAULT 'km',
    PRIMARY KEY (item_id),
    CONSTRAINT fk_vehicle_item FOREIGN KEY (household_id, item_id) REFERENCES item (household_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE equipment_detail (               -- homes and equipment/appliances
    item_id         BINARY(16)   NOT NULL,
    household_id    BINARY(16)   NOT NULL,
    manufacturer    VARCHAR(80)  NULL,
    model           VARCHAR(80)  NULL,
    serial_number   VARCHAR(80)  NULL,
    location        VARCHAR(120) NULL,
    installed_on    DATE         NULL,
    purchased_on    DATE         NULL,
    warranty_expires_on DATE     NULL,
    PRIMARY KEY (item_id),
    CONSTRAINT fk_equipment_item FOREIGN KEY (household_id, item_id) REFERENCES item (household_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pet_detail (
    item_id         BINARY(16)   NOT NULL,
    household_id    BINARY(16)   NOT NULL,
    species         VARCHAR(40)  NULL,
    breed           VARCHAR(80)  NULL,
    birth_date      DATE         NULL,
    birth_date_precision ENUM('day','month','year') NULL,
    microchip       VARCHAR(40)  NULL,
    PRIMARY KEY (item_id),
    CONSTRAINT fk_pet_item FOREIGN KEY (household_id, item_id) REFERENCES item (household_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE odometer_reading (
    id              BINARY(16)   NOT NULL,
    household_id    BINARY(16)   NOT NULL,
    item_id         BINARY(16)   NOT NULL,
    reading         INT UNSIGNED NOT NULL,
    unit            ENUM('km','mi') NOT NULL,
    read_on         DATE         NOT NULL,
    source          ENUM('manual','service_record','correction','replacement_baseline') NOT NULL DEFAULT 'manual',
    supersedes_id   BINARY(16)   NULL,
    confirmed_decrease TINYINT(1) NOT NULL DEFAULT 0,
    revision        BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_by      BINARY(16)   NOT NULL,
    created_at      DATETIME(6)  NOT NULL,
    deleted_at      DATETIME(6)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_odo_household (household_id, id),
    KEY ix_odo_item (household_id, item_id, read_on),
    CONSTRAINT fk_odo_item FOREIGN KEY (household_id, item_id) REFERENCES item (household_id, id),
    CONSTRAINT fk_odo_supersedes FOREIGN KEY (household_id, supersedes_id) REFERENCES odometer_reading (household_id, id)
) ENGINE=InnoDB;

CREATE TABLE provider (
    id              BINARY(16)   NOT NULL,
    household_id    BINARY(16)   NOT NULL,
    name            VARCHAR(160) NOT NULL,
    provider_type   VARCHAR(40)  NOT NULL,           -- mechanic, vet, gp, specialist, pharmacy, ...
    phone           VARCHAR(40)  NULL,
    email           VARCHAR(254) NULL,
    address         VARCHAR(255) NULL,
    website         VARCHAR(255) NULL,
    revision        BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_by      BINARY(16)   NOT NULL,
    created_at      DATETIME(6)  NOT NULL,
    updated_by      BINARY(16)   NOT NULL,
    updated_at      DATETIME(6)  NOT NULL,
    deleted_at      DATETIME(6)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_provider_household (household_id, id),
    CONSTRAINT fk_provider_household FOREIGN KEY (household_id) REFERENCES household (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Private relationship notes are kept apart from shared contact details.
CREATE TABLE provider_note (
    id              BINARY(16)   NOT NULL,
    household_id    BINARY(16)   NOT NULL,
    provider_id     BINARY(16)   NOT NULL,
    owner_user_id   BINARY(16)   NOT NULL,
    note            TEXT         NOT NULL,
    revision        BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at      DATETIME(6)  NOT NULL,
    updated_at      DATETIME(6)  NOT NULL,
    deleted_at      DATETIME(6)  NULL,
    PRIMARY KEY (id),
    CONSTRAINT fk_pnote_provider FOREIGN KEY (household_id, provider_id) REFERENCES provider (household_id, id),
    CONSTRAINT fk_pnote_owner FOREIGN KEY (household_id, owner_user_id) REFERENCES app_user (household_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- scheduling

CREATE TABLE task_rule (
    id                  BINARY(16)   NOT NULL,
    household_id        BINARY(16)   NOT NULL,
    item_id             BINARY(16)   NULL,           -- exactly one of item_id / person_id
    person_id           BINARY(16)   NULL,
    title               VARCHAR(160) NOT NULL,
    schedule_type       ENUM('one_off','interval','fixed_annual') NOT NULL,
    interval_count      SMALLINT UNSIGNED NULL,
    interval_unit       ENUM('day','week','month','year') NULL,
    fixed_month         TINYINT UNSIGNED NULL,       -- fixed_annual anchor
    fixed_day           TINYINT UNSIGNED NULL,
    distance_interval   INT UNSIGNED NULL,           -- vehicles: OR condition
    anchor_policy       ENUM('completion','fixed') NOT NULL DEFAULT 'completion',
    anchor_day          TINYINT UNSIGNED NULL,       -- original day-of-month for clamping
    assignee_user_id    BINARY(16)   NULL,
    owner_user_id       BINARY(16)   NOT NULL,
    visibility          ENUM('household','private') NOT NULL DEFAULT 'household',
    reminder_offsets    VARCHAR(64)  NULL,           -- task override, e.g. "14,2"
    overdue_repeat_days SMALLINT UNSIGNED NULL,      -- NULL = installation default
    status              ENUM('active','paused','retired') NOT NULL DEFAULT 'active',
    template_key        VARCHAR(80)  NULL,
    template_version    SMALLINT UNSIGNED NULL,
    revision            BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_by          BINARY(16)   NOT NULL,
    created_at          DATETIME(6)  NOT NULL,
    updated_by          BINARY(16)   NOT NULL,
    updated_at          DATETIME(6)  NOT NULL,
    deleted_at          DATETIME(6)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rule_household (household_id, id),
    KEY ix_rule_item (household_id, item_id, status),
    KEY ix_rule_person (household_id, person_id, status),
    CONSTRAINT fk_rule_item FOREIGN KEY (household_id, item_id) REFERENCES item (household_id, id),
    CONSTRAINT fk_rule_person FOREIGN KEY (household_id, person_id) REFERENCES person_profile (household_id, id),
    CONSTRAINT fk_rule_assignee FOREIGN KEY (household_id, assignee_user_id) REFERENCES app_user (household_id, id),
    CONSTRAINT fk_rule_owner FOREIGN KEY (household_id, owner_user_id) REFERENCES app_user (household_id, id),
    CONSTRAINT ck_rule_subject CHECK ((item_id IS NULL) <> (person_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE task_occurrence (
    id                  BINARY(16)   NOT NULL,
    household_id        BINARY(16)   NOT NULL,
    task_rule_id        BINARY(16)   NOT NULL,
    due_date            DATE         NULL,
    due_odometer        INT UNSIGNED NULL,
    status              ENUM('open','completed','skipped','cancelled') NOT NULL DEFAULT 'open',
    snoozed_until       DATE         NULL,           -- notification timing only
    deferred_to_date    DATE         NULL,           -- revised action target
    deferred_reason     VARCHAR(255) NULL,
    completed_on        DATE         NULL,
    completed_odometer  INT UNSIGNED NULL,
    completed_record_id BINARY(16)   NULL,
    revision            BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at          DATETIME(6)  NOT NULL,
    updated_by          BINARY(16)   NOT NULL,
    updated_at          DATETIME(6)  NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_occ_household (household_id, id),
    KEY ix_occ_due (household_id, status, due_date),
    KEY ix_occ_rule (household_id, task_rule_id, status),
    CONSTRAINT fk_occ_rule FOREIGN KEY (household_id, task_rule_id) REFERENCES task_rule (household_id, id)
) ENGINE=InnoDB;

CREATE TABLE appointment (
    id                  BINARY(16)   NOT NULL,
    household_id        BINARY(16)   NOT NULL,
    item_id             BINARY(16)   NULL,
    person_id           BINARY(16)   NULL,
    provider_id         BINARY(16)   NULL,
    appointment_type    ENUM('service','gp','specialist','test','vet','dental','eye','other') NOT NULL,
    title               VARCHAR(160) NOT NULL,
    starts_at_utc       DATETIME(6)  NULL,
    ends_at_utc         DATETIME(6)  NULL,
    all_day_date        DATE         NULL,
    timezone            VARCHAR(64)  NOT NULL,
    location            VARCHAR(255) NULL,
    status              ENUM('scheduled','completed','cancelled','missed') NOT NULL DEFAULT 'scheduled',
    preparation         TEXT         NULL,
    outcome             TEXT         NULL,
    occurrence_id       BINARY(16)   NULL,
    follow_up_of_id     BINARY(16)   NULL,
    rescheduled_from_id BINARY(16)   NULL,
    assignee_user_id    BINARY(16)   NULL,
    owner_user_id       BINARY(16)   NOT NULL,
    visibility          ENUM('household','private') NOT NULL DEFAULT 'household',
    ics_uid             VARCHAR(120) NOT NULL,
    ics_sequence        INT UNSIGNED NOT NULL DEFAULT 0,
    revision            BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_by          BINARY(16)   NOT NULL,
    created_at          DATETIME(6)  NOT NULL,
    updated_by          BINARY(16)   NOT NULL,
    updated_at          DATETIME(6)  NOT NULL,
    deleted_at          DATETIME(6)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_appt_household (household_id, id),
    UNIQUE KEY uq_appt_ics (ics_uid),
    KEY ix_appt_upcoming (household_id, status, starts_at_utc),
    CONSTRAINT fk_appt_item FOREIGN KEY (household_id, item_id) REFERENCES item (household_id, id),
    CONSTRAINT fk_appt_person FOREIGN KEY (household_id, person_id) REFERENCES person_profile (household_id, id),
    CONSTRAINT fk_appt_provider FOREIGN KEY (household_id, provider_id) REFERENCES provider (household_id, id),
    CONSTRAINT fk_appt_occ FOREIGN KEY (household_id, occurrence_id) REFERENCES task_occurrence (household_id, id),
    CONSTRAINT fk_appt_followup FOREIGN KEY (household_id, follow_up_of_id) REFERENCES appointment (household_id, id),
    CONSTRAINT fk_appt_resched FOREIGN KEY (household_id, rescheduled_from_id) REFERENCES appointment (household_id, id),
    CONSTRAINT fk_appt_assignee FOREIGN KEY (household_id, assignee_user_id) REFERENCES app_user (household_id, id),
    CONSTRAINT fk_appt_owner FOREIGN KEY (household_id, owner_user_id) REFERENCES app_user (household_id, id),
    CONSTRAINT ck_appt_subject CHECK ((item_id IS NULL) <> (person_id IS NULL)),
    CONSTRAINT ck_appt_time CHECK ((starts_at_utc IS NULL) <> (all_day_date IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Completed service/care event (non-medical). Medical clinical facts live in medical tables.
CREATE TABLE service_record (
    id                  BINARY(16)   NOT NULL,
    household_id        BINARY(16)   NOT NULL,
    item_id             BINARY(16)   NOT NULL,
    performed_on        DATE         NOT NULL,
    performed_on_precision ENUM('day','month','year') NOT NULL DEFAULT 'day',
    title               VARCHAR(160) NOT NULL,
    provider_id         BINARY(16)   NULL,
    appointment_id      BINARY(16)   NULL,
    cost_amount         DECIMAL(12,2) NULL,          -- amount actually paid; NULL = unknown, 0 = free
    cost_currency       CHAR(3)      NULL,
    odometer            INT UNSIGNED NULL,
    notes               TEXT         NULL,
    owner_user_id       BINARY(16)   NOT NULL,
    visibility          ENUM('household','private') NOT NULL DEFAULT 'household',
    revision            BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_by          BINARY(16)   NOT NULL,
    created_at          DATETIME(6)  NOT NULL,
    updated_by          BINARY(16)   NOT NULL,
    updated_at          DATETIME(6)  NOT NULL,
    deleted_at          DATETIME(6)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rec_household (household_id, id),
    KEY ix_rec_item (household_id, item_id, performed_on, id),
    CONSTRAINT fk_rec_item FOREIGN KEY (household_id, item_id) REFERENCES item (household_id, id),
    CONSTRAINT fk_rec_provider FOREIGN KEY (household_id, provider_id) REFERENCES provider (household_id, id),
    CONSTRAINT fk_rec_appt FOREIGN KEY (household_id, appointment_id) REFERENCES appointment (household_id, id),
    CONSTRAINT fk_rec_owner FOREIGN KEY (household_id, owner_user_id) REFERENCES app_user (household_id, id),
    CONSTRAINT ck_rec_cost CHECK ((cost_amount IS NULL) = (cost_currency IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One service visit may complete several occurrences.
CREATE TABLE record_occurrence (
    household_id    BINARY(16)   NOT NULL,
    record_id       BINARY(16)   NOT NULL,
    occurrence_id   BINARY(16)   NOT NULL,
    PRIMARY KEY (record_id, occurrence_id),
    UNIQUE KEY uq_recocc_occ (occurrence_id),
    CONSTRAINT fk_recocc_rec FOREIGN KEY (household_id, record_id) REFERENCES service_record (household_id, id),
    CONSTRAINT fk_recocc_occ FOREIGN KEY (household_id, occurrence_id) REFERENCES task_occurrence (household_id, id)
) ENGINE=InnoDB;

ALTER TABLE task_occurrence
    ADD CONSTRAINT fk_occ_record FOREIGN KEY (household_id, completed_record_id) REFERENCES service_record (household_id, id);

CREATE TABLE watcher (
    household_id    BINARY(16)   NOT NULL,
    subject_type    ENUM('task_rule','appointment') NOT NULL,
    subject_id      BINARY(16)   NOT NULL,
    user_id         BINARY(16)   NOT NULL,
    added_by        BINARY(16)   NOT NULL,
    created_at      DATETIME(6)  NOT NULL,
    PRIMARY KEY (subject_type, subject_id, user_id),
    CONSTRAINT fk_watcher_user FOREIGN KEY (household_id, user_id) REFERENCES app_user (household_id, id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- attachments

CREATE TABLE attachment (
    id                  BINARY(16)   NOT NULL,
    household_id        BINARY(16)   NOT NULL,
    parent_type         VARCHAR(40)  NOT NULL,      -- one protected parent; allowlisted in code
    parent_id           BINARY(16)   NOT NULL,
    person_id           BINARY(16)   NULL,          -- set for medical content (authorization + encryption)
    storage_key         CHAR(43)     NOT NULL,      -- random, base64url; never a user path
    display_name        VARCHAR(255) NOT NULL,
    mime_type           VARCHAR(100) NOT NULL,      -- detected, not client-supplied
    size_bytes          BIGINT UNSIGNED NOT NULL,
    sha256              BINARY(32)   NOT NULL,
    encrypted           TINYINT(1)   NOT NULL DEFAULT 0,
    key_version         SMALLINT UNSIGNED NULL,
    status              ENUM('staged','ready','quarantined','deleted') NOT NULL DEFAULT 'staged',
    staged_expires_at   DATETIME(6)  NULL,
    derived_from_id     BINARY(16)   NULL,
    revision            BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_by          BINARY(16)   NOT NULL,
    created_at          DATETIME(6)  NOT NULL,
    deleted_at          DATETIME(6)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_att_household (household_id, id),
    UNIQUE KEY uq_att_storage (storage_key),
    KEY ix_att_parent (household_id, parent_type, parent_id),
    CONSTRAINT fk_att_person FOREIGN KEY (household_id, person_id) REFERENCES person_profile (household_id, id),
    CONSTRAINT fk_att_derived FOREIGN KEY (household_id, derived_from_id) REFERENCES attachment (household_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- medical access

CREATE TABLE medical_access_grant (
    id              BINARY(16)   NOT NULL,
    household_id    BINARY(16)   NOT NULL,
    person_id       BINARY(16)   NOT NULL,
    grantee_user_id BINARY(16)   NOT NULL,
    grantor_user_id BINARY(16)   NOT NULL,
    scope_type      ENUM('timeline','sections','records') NOT NULL,
    can_view        TINYINT(1)   NOT NULL DEFAULT 1,
    can_edit        TINYINT(1)   NOT NULL DEFAULT 0,
    can_download    TINYINT(1)   NOT NULL DEFAULT 0,
    can_offline     TINYINT(1)   NOT NULL DEFAULT 0,
    expires_at      DATETIME(6)  NULL,
    revoked_at      DATETIME(6)  NULL,
    revoked_by      BINARY(16)   NULL,
    created_at      DATETIME(6)  NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_grant_household (household_id, id),
    KEY ix_grant_grantee (household_id, grantee_user_id, revoked_at),
    CONSTRAINT fk_grant_person FOREIGN KEY (household_id, person_id) REFERENCES person_profile (household_id, id),
    CONSTRAINT fk_grant_grantee FOREIGN KEY (household_id, grantee_user_id) REFERENCES app_user (household_id, id),
    CONSTRAINT fk_grant_grantor FOREIGN KEY (household_id, grantor_user_id) REFERENCES app_user (household_id, id)
) ENGINE=InnoDB;

CREATE TABLE medical_access_grant_scope (
    grant_id        BINARY(16)   NOT NULL,
    household_id    BINARY(16)   NOT NULL,
    section         VARCHAR(40)  NULL,              -- for scope_type = sections
    record_type     VARCHAR(40)  NULL,              -- for scope_type = records
    record_id       BINARY(16)   NULL,
    KEY ix_scope_grant (grant_id),
    CONSTRAINT fk_scope_grant FOREIGN KEY (household_id, grant_id) REFERENCES medical_access_grant (household_id, id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- history, audit, sync

-- Ordered committed change feed. seq is allocated from sync_sequence under a row lock
-- held until commit, so readers never see a gap that later fills in.
CREATE TABLE sync_sequence (
    id      TINYINT UNSIGNED NOT NULL,
    next_seq BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB;
INSERT INTO sync_sequence (id, next_seq) VALUES (1, 1);

CREATE TABLE sync_change_feed (
    seq             BIGINT UNSIGNED NOT NULL,
    household_id    BINARY(16)   NOT NULL,
    entity_type     VARCHAR(40)  NOT NULL,
    entity_id       BINARY(16)   NOT NULL,
    person_id       BINARY(16)   NULL,              -- for medical authorization filtering
    op              ENUM('upsert','delete','access_change') NOT NULL,
    committed_at    DATETIME(6)  NOT NULL,
    PRIMARY KEY (seq),
    KEY ix_feed_entity (entity_type, entity_id)
) ENGINE=InnoDB;

-- Field-level history: old/new values for audit and three-way conflict detection.
CREATE TABLE change_history (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    household_id    BINARY(16)   NOT NULL,
    entity_type     VARCHAR(40)  NOT NULL,
    entity_id       BINARY(16)   NOT NULL,
    field_group     VARCHAR(60)  NOT NULL,          -- field name or coherent group (e.g. regimen)
    revision        BIGINT UNSIGNED NOT NULL,
    old_value_enc   MEDIUMBLOB   NULL,              -- encrypted for medical entities
    new_value_enc   MEDIUMBLOB   NULL,
    encrypted       TINYINT(1)   NOT NULL DEFAULT 0,
    actor_user_id   BINARY(16)   NOT NULL,
    device_id       BINARY(16)   NULL,
    operation_id    BINARY(16)   NULL,
    recorded_at     DATETIME(6)  NOT NULL,
    PRIMARY KEY (id),
    KEY ix_hist_entity (entity_type, entity_id, field_group, revision)
) ENGINE=InnoDB;

CREATE TABLE sync_device (
    id              BINARY(16)   NOT NULL,
    household_id    BINARY(16)   NOT NULL,
    user_id         BINARY(16)   NOT NULL,
    label           VARCHAR(120) NULL,
    shared_device   TINYINT(1)   NOT NULL DEFAULT 0,
    medical_offline TINYINT(1)   NOT NULL DEFAULT 0,
    client_schema   SMALLINT UNSIGNED NOT NULL,
    sync_epoch      INT UNSIGNED NOT NULL,
    cursor_seq      BIGINT UNSIGNED NOT NULL DEFAULT 0,
    last_seen_at    DATETIME(6)  NOT NULL,
    revoked_at      DATETIME(6)  NULL,
    created_at      DATETIME(6)  NOT NULL,
    PRIMARY KEY (id),
    KEY ix_device_user (user_id),
    CONSTRAINT fk_device_user FOREIGN KEY (household_id, user_id) REFERENCES app_user (household_id, id)
) ENGINE=InnoDB;

CREATE TABLE sync_operation_receipt (
    operation_id    BINARY(16)   NOT NULL,
    device_id       BINARY(16)   NOT NULL,
    user_id         BINARY(16)   NOT NULL,
    result          ENUM('accepted','conflict','rejected') NOT NULL,
    result_revision BIGINT UNSIGNED NULL,
    created_at      DATETIME(6)  NOT NULL,
    PRIMARY KEY (operation_id),
    KEY ix_receipt_device (device_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE sync_conflict (
    id              BINARY(16)   NOT NULL,
    household_id    BINARY(16)   NOT NULL,
    user_id         BINARY(16)   NOT NULL,
    operation_id    BINARY(16)   NOT NULL,
    entity_type     VARCHAR(40)  NOT NULL,
    entity_id       BINARY(16)   NOT NULL,
    field_group     VARCHAR(60)  NOT NULL,
    base_revision   BIGINT UNSIGNED NOT NULL,
    current_revision BIGINT UNSIGNED NOT NULL,
    proposed_enc    MEDIUMBLOB   NOT NULL,
    status          ENUM('open','resolved','discarded','expired') NOT NULL DEFAULT 'open',
    created_at      DATETIME(6)  NOT NULL,
    resolved_at     DATETIME(6)  NULL,
    PRIMARY KEY (id),
    KEY ix_conflict_user (user_id, status)
) ENGINE=InnoDB;

CREATE TABLE security_audit (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    household_id    BINARY(16)   NULL,
    actor_user_id   BINARY(16)   NULL,
    event           VARCHAR(60)  NOT NULL,           -- login_ok, login_fail, grant_create, export, ...
    subject_type    VARCHAR(40)  NULL,
    subject_id      BINARY(16)   NULL,
    ip_hash         BINARY(32)   NULL,
    detail          VARCHAR(255) NULL,               -- never clinical values or secrets
    created_at      DATETIME(6)  NOT NULL,
    PRIMARY KEY (id),
    KEY ix_audit_time (created_at),
    KEY ix_audit_subject (subject_type, subject_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- jobs, mail, operations

CREATE TABLE mail_outbox (
    id              BINARY(16)   NOT NULL,
    household_id    BINARY(16)   NOT NULL,
    dedupe_key      VARCHAR(190) NOT NULL,           -- subject+revision+recipient+stage
    recipient_user_id BINARY(16) NOT NULL,
    kind            VARCHAR(40)  NOT NULL,
    subject_type    VARCHAR(40)  NULL,
    subject_id      BINARY(16)   NULL,
    payload_enc     MEDIUMBLOB   NULL,               -- rendered at send time where possible
    status          ENUM('queued','claimed','sent','failed','dropped','ambiguous') NOT NULL DEFAULT 'queued',
    attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at DATETIME(6)  NOT NULL,
    lease_until     DATETIME(6)  NULL,
    last_error      VARCHAR(255) NULL,
    sent_at         DATETIME(6)  NULL,
    created_at      DATETIME(6)  NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_outbox_dedupe (dedupe_key),
    KEY ix_outbox_due (status, next_attempt_at)
) ENGINE=InnoDB;

CREATE TABLE job_lock (
    name            VARCHAR(60)  NOT NULL,
    holder          VARCHAR(64)  NULL,
    lease_until     DATETIME(6)  NULL,
    last_success_at DATETIME(6)  NULL,
    last_window_end DATETIME(6)  NULL,               -- catch-up after missed cron runs
    last_error      VARCHAR(255) NULL,
    PRIMARY KEY (name)
) ENGINE=InnoDB;

CREATE TABLE backup_manifest (
    id              BINARY(16)   NOT NULL,
    kind            ENUM('daily','weekly','manual') NOT NULL,
    file_name       VARCHAR(160) NOT NULL,
    size_bytes      BIGINT UNSIGNED NULL,
    sha256          BINARY(32)   NULL,
    schema_version  INT UNSIGNED NOT NULL,
    app_version     VARCHAR(20)  NOT NULL,
    status          ENUM('running','verified','failed') NOT NULL,
    offsite_status  ENUM('pending','copied','failed','not_configured') NOT NULL DEFAULT 'not_configured',
    started_at      DATETIME(6)  NOT NULL,
    finished_at     DATETIME(6)  NULL,
    error           VARCHAR(255) NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB;

CREATE TABLE setting (
    name            VARCHAR(80)  NOT NULL,
    value           VARCHAR(1000) NOT NULL,
    updated_at      DATETIME(6)  NOT NULL,
    PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
