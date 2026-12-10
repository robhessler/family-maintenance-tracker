# Hosting checklist (Web Hosting Canada)

Run `php bin/diagnose.php` on the host over SSH (or cPanel Terminal) to fill most of this in. Nothing here has been verified on Rob's actual plan yet.

| # | Check | How to verify | Needed for | Status |
|---|---|---|---|---|
| H-01 | PHP 8.4 selectable for the app's domain (CLI and web) | cPanel > Select PHP Version / MultiPHP Manager; `php -v` in SSH | Everything | Not verified |
| H-02 | Extensions: pdo_mysql, sodium, mbstring, fileinfo, json, openssl (required); intl, gd, zip, curl (optional) | `php bin/diagnose.php` | Everything | Not verified |
| H-03 | MariaDB 10.4+ or MySQL 8.0.16+ (CHECK constraints), utf8mb4, InnoDB | diagnose | Schema | Not verified |
| H-04 | Document root can point at `public/` only (subdomain or addon domain with custom root) | cPanel > Domains | Security: config, keys and uploads must never be web-reachable | Not verified |
| H-05 | A folder outside the web root for data (`storage_path`) and keys | SSH `ls ~`; diagnose | Uploads, logs, encrypted backups | Not verified |
| H-06 | Cron jobs: frequency allowed (every 5 min ideal, daily minimum) and CLI PHP version used by cron | cPanel > Cron Jobs | Reminders, outbox, backups | Rob confirmed cron exists |
| H-07 | SMTP from a named address on Rob's domain; SPF/DKIM/DMARC | cPanel > Email Accounts, Email Deliverability | Reminders, ICS | Rob confirmed mail exists |
| H-08 | SSH enabled on the plan (and key-based login) | WHC: "How do I connect to my hosting account with SSH" | Automatic deploy, CLI migrations | Not verified |
| H-09 | `mysqldump`/`mariadb-dump` available to the account, `exec()` not disabled | diagnose | Backups (else PHP dumper) | Not verified |
| H-10 | Upload limits: `upload_max_filesize` >= 10M, `post_max_size` larger | diagnose **from the web**, CLI values differ | Attachments | Not verified |
| H-11 | Disk and inode quota | cPanel stats | Attachments, backups | Not verified |
| H-12 | Is the account shared with other sites? | Rob | Isolation (handover 3: separate account preferred) | Not verified |
| H-13 | Free TLS certificate on the app domain | cPanel > SSL/TLS Status | HTTPS-only, later HSTS | Not verified |

When each item is checked, record the result here (no passwords or keys).
