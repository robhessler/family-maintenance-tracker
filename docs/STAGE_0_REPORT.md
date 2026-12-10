# Stage 0 report: setup and design

**Date:** 2026-12-10 · **Exit evidence required (handover 16):** repeatable local install; baseline schema; security/data boundaries documented.

## Delivered

| Item | Where |
|---|---|
| Repository structure following handover 4.1 | repo root, `README.md` |
| Foundation schema (34 tables) with household-scoped composite foreign keys and CHECK constraints | `database/migrations/0001_foundation.sql` |
| Migration runner with half-applied-migration guard (CLI only) | `src/Storage/Migrator.php`, `bin/migrate.php` |
| Ordered committed change feed for revisions and sync | `src/Storage/ChangeFeed.php` |
| Host capability diagnostics | `src/Support/Diagnostics.php`, `bin/diagnose.php` |
| Synthetic fixtures (invented household, no real data) | `database/fixtures/SyntheticFixtures.php`, `bin/seed-fixtures.php` |
| Public entry point with strict CSP and security headers; placeholder page | `public/index.php`, `src/Http/SecurityHeaders.php` |
| Self-hosted Bootstrap, Bootstrap Icons, Alpine CSP build, integrity-checked | `public/assets/vendor/`, `docs/DEPENDENCIES.md` |
| ERD and data dictionary, incl. planned medical tables | `docs/DATA_MODEL.md` |
| Decision register | `docs/DECISIONS.md` |
| Threat model | `docs/THREAT_MODEL.md` |
| Hosting checklist for WHC | `docs/HOSTING_CHECKLIST.md` |
| CI: PHP 8.4 + MariaDB 10.11, lint and tests, SHA-pinned actions | `.github/workflows/ci.yml` |

## Verification (actual results)

Local environment: PHP 8.3.6 CLI, MariaDB 10.11.14, Ubuntu 24.04 container.

| Check | Result |
|---|---|
| `php bin/migrate.php` on an empty database | Applied `0001_foundation`; second run "Nothing to apply" |
| `php bin/seed-fixtures.php` | Loaded; 5 items, change-feed revisions 1..n |
| `php bin/diagnose.php` | No FAIL. WARN: PHP 8.3 (target 8.4), CLI `upload_max_filesize` 2M, mail transport is sink |
| `vendor/bin/phpunit` | 15 tests, 61 assertions, all passing |
| Database rejects an item in household B owned by a user of household A | Passed (test) |
| Database rejects a record in household B pointing at household A's vehicle | Passed (test) |
| Task rule with both an item and a person rejected; cost without currency rejected; zero cost ≠ unknown | Passed (tests) |
| Change feed strictly increasing; rolled-back change leaves no gap; must run in a transaction | Passed (tests) |
| Web: `/` 200 with CSP, `X-Frame-Options: DENY`, `Cache-Control: no-store`; `/healthz` returns status only; vendored assets served; unknown path 404 | Passed (curl) |
| CI on PHP 8.4 | Runs on this pull request; see the checks tab |

## Not yet verified

- Anything on the real Web Hosting Canada plan (see `docs/HOSTING_CHECKLIST.md`), including `.htaccess` behaviour on LiteSpeed/Apache.
- Concurrency of the change feed under two simultaneous connections (covered by design D-008; a two-connection test comes with sync in Stage 2).

## Next: Stage 1, identity and privacy

Accounts and invites, mandatory TOTP with recovery codes, sessions and re-authentication, person profile claim, medical grants and the central authorization policy, with negative authorization tests and no Owner bypass.
