-- Stage 1: identity and privacy.

-- Session state: password accepted (mfa_pending), forced TOTP enrollment (enroll), or full.
ALTER TABLE user_session
    ADD COLUMN state ENUM('mfa_pending','enroll','full') NOT NULL DEFAULT 'mfa_pending' AFTER user_id,
    ADD COLUMN pending_totp_enc VARBINARY(512) NULL AFTER state,
    ADD COLUMN household_id BINARY(16) NULL AFTER user_id;

-- Who may act for an unlinked (dependant) person profile. Created explicitly, never inferred
-- from the Owner role. basis = the documented reason (e.g. "parent of minor").
CREATE TABLE person_representative (
    household_id    BINARY(16)   NOT NULL,
    person_id       BINARY(16)   NOT NULL,
    user_id         BINARY(16)   NOT NULL,
    basis           VARCHAR(160) NOT NULL,
    granted_by      BINARY(16)   NOT NULL,
    created_at      DATETIME(6)  NOT NULL,
    revoked_at      DATETIME(6)  NULL,
    PRIMARY KEY (person_id, user_id),
    CONSTRAINT fk_rep_person FOREIGN KEY (household_id, person_id) REFERENCES person_profile (household_id, id),
    CONSTRAINT fk_rep_user FOREIGN KEY (household_id, user_id) REFERENCES app_user (household_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Account emails are compared case-insensitively; store them lower-cased.
ALTER TABLE app_user ADD COLUMN password_changed_at DATETIME(6) NULL AFTER password_hash;
