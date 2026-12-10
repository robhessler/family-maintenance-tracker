# Stage 1 report: identity and privacy

**Date:** 2026-12-10 · **Exit evidence required (handover 16):** negative authorization tests, restricted caregiver login and no Owner bypass.

## Delivered

| Area | What works |
|---|---|
| Installation | `bin/generate-keys.php` creates server keys; `bin/install.php` (CLI only) creates the household and prints the Owner's one-time invite link |
| Invitations | Owner invites an Adult or a Medical collaborator by email (72 h, single use, hashed token). Owner or other roles can't be invited. A failed email cancels the invite |
| Passwords | Argon2id, 12+ characters, rehash on login, generic errors, timing-equalised for unknown emails |
| Two-step sign-in | Mandatory for every role. QR setup rendered locally; activated only after a correct code; replay rejected; 10 single-use recovery codes (hashed), with an email when one is used |
| Sessions | Server-side, HttpOnly cookie, new token after each sign-in step, 30 min idle, 12 h absolute, "sign out everywhere else", session list |
| Re-authentication | Password + code within 10 minutes for People, sharing, profile creation and new recovery codes |
| Password reset | Emailed single-use link (60 min); never bypasses TOTP; ends all sessions; same response for unknown emails |
| Rate limiting | Password per IP and per account, TOTP, recovery codes, tokens, reset requests, re-auth: temporary blocks, never permanent locks |
| Roles | Owner, Adult, Medical collaborator; Child and Guest reserved and denied |
| Medical profiles | Each adult creates their own (the endpoint can't target anyone else). Dependants record who acts for them and why |
| Sharing | The person or their representative grants view (always), edit, download, offline; whole timeline or chosen sections; optional end date; readable access list; immediate revocation, written to the sync feed and audit log |
| Owner limits | No medical bypass, no impersonation, no editing others' email/password/TOTP. Deactivation ends sessions and revokes the person's incoming grants |
| Email | SMTP (PHPMailer) or a sink for development; brought forward from Stage 5 for invites (D-026) |
| CI | Also builds an installable release ZIP with dependencies on every merge to `main` |

## Verification (actual results)

Local: PHP 8.3.6, MariaDB 10.11.14 with a **latin1** default database (like the host).

`vendor/bin/phpunit`: **48 tests, 502 assertions, all passing.** End-to-end tests drive the real HTTP kernel, database and templates.

| Handover check | Covered by |
|---|---|
| AUTH-01 TOTP required for all roles; invalid/replayed codes rejected; rate limited | `AuthFlowTest`: password alone can't reach any page; wrong code 422; same code reused within its window rejected; 429 after repeated wrong codes and passwords; RFC 6238 vectors |
| AUTH-02 reset doesn't bypass MFA; no impersonation, email rebind or profile claim | `AuthFlowTest::testPasswordResetDoesNotBypassTotpAndEndsSessions`; `MedicalAccessTest::testProfileClaimOnlyEverLinksTheSignedInUser`; no such routes exist |
| ACL-01 Owner without grant can't get another person's medical data by URL/UUID | `MedicalAccessTest::testOwnerHasNoMedicalBypass`, `testMalformedAndUnknownIdsAreNotFound` (identical 404 for private and missing) |
| ACL-02 view-only caregiver can't edit or re-delegate; section scope filters | `testViewOnlySectionGrant`, `testGranteeCannotReshareOrManage` |
| ACL-03 expired/revoked grants block access | `testRevocationIsImmediateAndRecorded`, `testExpiredGrantStopsWorking`, `testDeactivatingGranteeRevokesTheirGrants` |
| ACL-04 no cross-household links or role mass-assignment | Stage 0 schema tests; `testOwnerCannotInviteAnotherOwnerOrUseUnknownRoles`; `testCannotGrantToSelfOrOutsideHousehold`; collaborator gets 404 on People and 403 on profile creation |
| SEC-01 (part) CSRF, security headers | `testFormsWithoutCsrfTokenAreRejected`, `testSecurityHeadersOnEveryResponse` |

**Browser check:** in Chrome (headless, 420 px wide) I went through invite → password → TOTP setup (QR shown) → recovery codes → home → create profile → sharing → People → account, and opened the mobile menu. There were no CSP or script errors. A missing favicon was the only 404, and it is fixed.

## Not yet verified
- Real SMTP delivery from Rob's domain (needs his mailbox settings in `config.php`).
- On the host itself: the `__Host-` cookie over HTTPS, and LiteSpeed `.htaccess` behaviour.
- Screen-reader pass (forms have labels and roles; not tested with a reader yet).

## Next: Stage 2, prove the difficult workflows
One private medical timeline with a medication/prescription change, one grant/revocation through sync, one offline conflict, and one offline vehicle task completion with a receipt.
