# Threat model (Stage 0 baseline)

Scope: one household, one install, shared cPanel hosting, phones and laptops as clients. Reviewed again at each stage. Based on handover sections 4.2, 5, 11.2, 12 and 13.

## Assets

1. Medical content (highest): timelines, medications, results, documents.
2. Household records and documents (receipts, insurance cards, VINs, addresses).
3. Credentials: passwords, TOTP seeds, recovery codes, sessions, SMTP password.
4. Keys: field/attachment encryption keys, backup public key (server), restore private key (off-server).
5. Backups and offline device vaults.

## Trust boundaries

| Boundary | Trusted side | Note |
|---|---|---|
| Browser ↔ server | Server | All authorization is server-side; client data (incl. IndexedDB) is re-validated |
| User ↔ user in one household | Nobody by default | Owner gets no medical bypass; private non-medical is owner-only |
| App ↔ hosting provider/OS account | Inside the hosting trust boundary | App permissions are not end-to-end encryption; anyone with server code+keys can read server-readable data |
| Server ↔ backup destination | Encrypted before leaving | Restore private key never on the server |
| Online ↔ offline device | Device holds an encrypted vault | Revocation applies on next contact; copies already downloaded can't be recalled |

## Threats and planned controls

| # | Threat | Control | Stage |
|---|---|---|---|
| T-01 | Household member reads another's medical data by changing ids/URLs/JSON | Central policy layer, deny by default, linked-id checks, composite FKs, negative tests ACL-01..04 | 0 (FKs), 1–2 |
| T-02 | Owner abuses admin powers (reset password, rebind email, "view as") | No impersonation, reset doesn't bypass MFA, profile claim needs the person's verified flow | 1 |
| T-03 | Credential stuffing / brute force on password or TOTP | Argon2id, mandatory TOTP, rate limits, replay guard, bounded lockouts | 1 |
| T-04 | Session theft / CSRF | HttpOnly+Secure+SameSite cookies, regeneration, idle/absolute expiry, CSRF on all state changes incl. sync | 1 |
| T-05 | XSS via notes, filenames or attachments | Context escaping, strict CSP (no inline, Alpine CSP build), downloads not inline previews, no SVG/HTML uploads | 0 (CSP), 1–3 |
| T-06 | Malicious upload / path traversal | Allowlist, signature sniffing, random storage keys outside web root, size/quota limits | 3 |
| T-07 | Leaks through side channels (counts, search, totals, errors, conflicts, email, ICS) | Authorized queries only; generic medical email/ICS text; conflicts show only authorized values | 2–5 |
| T-08 | Stale access after revocation (queued mail, offline writes, cached data) | Recheck at execution time; purge managed caches on reconnect | 2, 5 |
| T-09 | Lost/shared phone exposes offline data | Per-device opt-in, encrypted medical vault, passphrase KDF, inactivity lock, shared-device mode | 2 |
| T-10 | Sync replay/duplication or ordering bugs corrupt data | Operation receipts, base revisions, ordered feed (D-008), transactional side effects | 0 (feed), 2 |
| T-11 | Web host compromise or misconfigured doc root exposes config/keys/uploads | Doc root = `public/` only, data/keys outside it, root `.htaccess` deny safety net, diagnose check | 0 |
| T-12 | Backup theft or restore resurrecting revoked access | Encrypted streaming archives to an off-server public key, sync epoch bump, frozen grants after restore, mail sink in tests | 5 |
| T-13 | Secrets in Git, logs or URLs | `.gitignore` for config, redacted logs, no tokens in URLs, no clinical values in logs | 0+ |
| T-14 | Supply chain (CDN, dependencies, CI actions) | Self-hosted pinned assets with verified integrity, Composer lockfile, actions pinned by SHA, licence inventory | 0 |
| T-15 | Deploy wipes user data | Data outside release path; rsync excludes; never `--delete` into storage | 5 |

## Explicit non-goals

Defending against a fully compromised device or hosting account, against someone holding the restore key, or recalling information already emailed, printed or downloaded.
