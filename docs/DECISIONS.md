# Decision register

Labels follow the handover (docs/HANDOVER.md section 1): **Confirmed** (Rob decided), **Baseline** (implementation choice, changeable with a documented reason), **Pending** (confirm before production), **Deviation** (differs from the handover, with reason).

| ID | Date | Label | Decision | Reason / source |
|---|---|---|---|---|
| D-001 | 2026-12-10 | Confirmed | Build fresh from the handover. The earlier PersonalMaintenanceLedger v0.1.2 code is not reused. | Rob, 2026-12-10 |
| D-002 | 2026-12-10 | Confirmed | Full Medical module is in the MVP, built in the handover's stage order. Financial is later. | Rob accepted the handover scope |
| D-003 | 2026-12-10 | Confirmed | Product name "Family Maintenance Tracker"; private GitHub repo; each stage delivered as a pull request. | Rob |
| D-004 | 2026-12-10 | Confirmed | Self-hosted Bootstrap 5.3.9 + Bootstrap Icons 1.13.2 for layout, Alpine.js 3.17.6 **CSP build** for interactivity. No external fonts, CDNs or scripts. | Rob accepted recommendation; handover section 3 |
| D-005 | 2026-12-10 | Confirmed | Plain PHP (no framework), MySQL/MariaDB, no Node/build step. | Handover section 3 |
| D-006 | 2026-12-10 | Baseline | Handover wins where Rob's SADMCG v1.0.0 standard might differ; SADMCG not yet shared. | Rob accepted recommendation |
| D-007 | 2026-12-10 | Baseline | Ids are UUIDv7 stored as `BINARY(16)`. v7 is time-ordered, so inserts stay index-friendly while clients can still create ids offline. | Handover 6.1 |
| D-008 | 2026-12-10 | Baseline | Change feed ordering uses a single `sync_sequence` row locked `FOR UPDATE` until commit. Writes serialize, which is negligible at family scale, and readers can never see a lower sequence commit after a higher one. | Handover 11.3 explicitly allows this |
| D-009 | 2026-12-10 | Baseline | Cross-household integrity is enforced by the database: every child row references its parent by composite key `(household_id, id)`. Application checks still run as well. | Handover 4.2 / 6.1 |
| D-010 | 2026-12-10 | Baseline | Per-field three-way conflict detection uses `change_history` (field group + revision) instead of storing a revision per column. The entity's `revision` is the latest change-feed sequence. | Keeps entity tables simple; history is needed anyway for audit |
| D-011 | 2026-12-10 | Baseline | Non-medical maintenance history uses `service_record`; clinical facts get their own normalized medical tables (Stage 2/4) rather than a generic record row. | Handover 8.4 |
| D-012 | 2026-12-10 | Baseline | Attachments have one protected parent (`parent_type` allowlisted in code + `parent_id`), with `person_id` set for medical content so authorization and encryption can't be skipped. | Handover 5.2, 12.3 |
| D-013 | 2026-12-10 | Baseline | Migrations are plain numbered `.sql` files run by `bin/migrate.php` (CLI only). The migrator marks a file `started` before and `applied` after, and refuses to continue past a half-applied file, because MySQL DDL auto-commits. | Handover 18.8, OPS-02 |
| D-014 | 2026-12-10 | Baseline | PHPUnit 12 for tests. CI runs PHP 8.4 + MariaDB 10.11 on GitHub Actions with actions pinned by commit SHA. | Handover 14, 17 |
| D-015 | 2026-12-10 | Deviation | Local development container runs PHP 8.3.6 (8.4 packages unavailable there). Code avoids 8.4-only syntax; CI is the 8.4 check. | Build environment limit |
| D-016 | 2026-12-10 | Confirmed | Automatic deploy from GitHub over SSH/rsync, if Rob's Web Hosting Canada plan has SSH enabled. Host check on 2026-12-10: PHP 8.4.28, MariaDB 10.11.20, all extensions present; SSH key setup in docs/DEPLOY.md. | Rob, 2026-12-09; handover 3 |
| D-018 | 2026-12-10 | Baseline | Every table is utf8mb4 regardless of the database default (migration 0002, migrator sets the default when allowed, CI runs against a latin1 database). | Rob's WHC database defaults to latin1 |
| D-019 | 2026-12-10 | Baseline | Deploy job in GitHub Actions: rsync over SSH to the app folder, then `bin/migrate.php`. Off until `DEPLOY_ENABLED=true`; secrets live in a `production` environment; host key pinned via `DEPLOY_KNOWN_HOSTS`; refuses to run unless the target folder holds `.fmt-deploy-target`; never touches `config/config.php` or anything outside the app folder. | Rob chose GitHub auto-deploy; handover 3, 14, 18.8 |
| D-017 | 2026-12-10 | Baseline | Development mail transport is a **sink** (writes messages to storage) so no real email can leave a dev or restore-test install. | Handover 13.2, 19 |
| D-020 | 2026-12-10 | Deviation | TOTP is implemented in-house (`src/Auth/Totp.php`, RFC 6238 SHA-1/6 digits/30 s, ±1 step, replay guard) instead of a library. It is ~100 lines and verified against the RFC 6238 test vectors. | Handover 3 asks for a maintained TOTP library; the algorithm is small and fully specified, and this avoids three extra transitive packages |
| D-021 | 2026-12-10 | Baseline | QR codes for TOTP setup are rendered locally as SVG data URIs by `chillerlan/php-qrcode` (MIT). The secret never leaves the server. | Handover 12.2: no remote services |
| D-022 | 2026-12-10 | Baseline | Passwords: minimum 12 characters, maximum 1024, Argon2id. If Argon2id is ever unavailable, bcrypt over a SHA-384 pre-hash avoids silent 72-byte truncation. Rehash on login. | Handover 12.1 |
| D-023 | 2026-12-10 | Baseline | Sessions: random token in an HttpOnly cookie (`__Host-fmt` over HTTPS), SHA-256 stored server-side; 30 min idle, 12 h absolute; 10 min for half-signed-in states; new token after each sign-in step. Sensitive actions need password + TOTP within the last 10 minutes. | Handover 12.1 |
| D-024 | 2026-12-10 | Baseline | Sign-in is password, then TOTP (or a single-use recovery code). New accounts are forced through TOTP setup before anything else. Lost-everything recovery is a CLI-only, audited reset (`bin/reset-mfa.php`); there is no Owner reset in the web app. | Handover 12.1, AUTH-02 |
| D-025 | 2026-12-10 | Baseline | Medical access = self, a recorded representative (dependants), or an explicit grant. Every grant includes view; edit, download and offline are separate. Scopes: whole timeline or chosen sections (record-level scope is in the schema, UI later). Grantees can't re-share. | Handover 5.3 |
| D-026 | 2026-12-10 | Baseline | SMTP sending (PHPMailer, authenticated, TLS-verified, no `mail()` fallback) is brought forward from Stage 5 because invitations need real email. Invitations fail and roll back if the email can't be sent; security notices are best effort. Reminders still wait for the Stage 5 outbox. | Rob's host has SMTP; handover 10.1 item 9 |
| D-027 | 2026-12-10 | Baseline | Errors and denied medical pages return the same 404 as a missing page, so existence of a private record isn't revealed. | Handover 5.3 |
| D-028 | 2026-12-10 | Baseline | Releases are built in CI with runtime dependencies (`vendor/`) and published as a ZIP artifact; the plain GitHub source ZIP is no longer installable on its own. | Two runtime libraries since Stage 1 |

## Open production decisions (handover section 19)
Tracked in docs/PRODUCTION_READINESS.md once Stage 5 starts. None are blockers for building.
