# Family Maintenance Tracker

Self-hosted household tracker for vehicles, home and equipment, pets, and private medical timelines, with reminders, documents and offline phone use. Plain PHP 8.4, MySQL/MariaDB, Bootstrap + Alpine.js (CSP build), no build step.

**Status:** Stage 1 (accounts, two-step sign-in, medical sharing). Not for real data yet. See `docs/STAGE_1_REPORT.md`.

## Documents

| File | What it is |
|---|---|
| `docs/HANDOVER.md` | The product specification (v1.0) |
| `docs/DECISIONS.md` | Decision register |
| `docs/DATA_MODEL.md` | ERD and data dictionary |
| `docs/THREAT_MODEL.md` | Assets, trust boundaries, threats and controls |
| `docs/HOSTING_CHECKLIST.md` | What to verify on Web Hosting Canada |
| `docs/DEPENDENCIES.md` | Dependency and licence inventory |
| `docs/ACCOUNT_RECOVERY.md` | Lost password, phone or recovery codes |
| `docs/DEPLOY.md` | One-time deploy setup, rollback, manual fallback |

## Layout

```
public/      the only web-reachable folder (index.php, assets)
src/         application code (namespace FMT\)
templates/   escaped PHP templates
resources/   UI strings, starter templates
database/    numbered SQL migrations, synthetic fixtures
bin/         CLI: migrate, diagnose, seed-fixtures
config/      config.example.php (real config lives outside Git and the web root)
tests/       PHPUnit unit and integration tests
```

## Local development

```bash
composer install
cp config/config.example.php config/config.php      # fill in a local database and storage path
php bin/diagnose.php                                # check this machine
php bin/migrate.php                                 # create the schema
php bin/generate-keys.php                           # once: server keys (keep an offline copy)
php bin/install.php "Household" "Your name" you@example.com   # prints your setup link
php -S 127.0.0.1:8090 -t public bin/dev-router.php  # http://127.0.0.1:8090
```

Tests need an empty disposable database whose name contains `test` (default `fmt_test`, override with `FMT_TEST_DB_*`):

```bash
vendor/bin/phpunit
```
