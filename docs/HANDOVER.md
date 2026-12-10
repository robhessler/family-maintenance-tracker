# Family Maintenance Tracker — Initial MVP Development Handover

**Owner:** Rob  
**Prepared:** December 9, 2026 (America/Toronto)  
**Status:** Consolidated development specification; application build has not started  
**Version:** 1.0

## 1. Purpose and decision status

Build a practical, self-hosted household application for maintenance, care history, appointments, renewals, and follow-ups. This document consolidates the original handoff, the approved medical expansion, and the architecture/privacy review. It replaces the earlier handoffs as the working development brief.

The developer should be able to start with this document without access to the preceding conversation. Do not seed the application with personal medical facts from conversations or other sources. Use synthetic data until production privacy and recovery checks pass.

Decision labels used throughout:

- **Confirmed:** explicitly requested or agreed by Rob.
- **Build baseline:** a recommended implementation choice incorporated by this consolidation request. It may be adjusted with a documented technical reason, but must preserve confirmed behaviour and security requirements.
- **Confirm before production:** a preference, credential, hosting capability, or trust decision not yet verified. Use the specified conservative development default where one is given; do not describe the default as a previous user decision.
- **Later:** outside the initial MVP.

Development can proceed using the build baselines. Do not enter real medical data or declare production readiness while the production gates in section 19 remain unresolved.

## 2. Product scope

### 2.1 Confirmed MVP modules

| Module | Initial capability |
|---|---|
| Vehicles | Vehicle profiles, odometer history, maintenance by date/distance, service history, deferred repairs, appointments, documents, costs, reminders |
| Home | Home and equipment/appliance profiles, seasonal and recurring tasks, warranties, service history, appointments, documents, costs, reminders |
| Pets | Pet profiles, vet visits, vaccinations, prevention and grooming reminders, care history, documents, costs |
| Medical | Individual medical timelines, appointment history and upcoming GP/specialist visits/tests, diagnoses and illnesses, separate medication/prescription/event history, all eight approved medical additions, private access and explicit spouse/caregiver grants |
| Shared foundation | Individual accounts, mandatory TOTP, authorization, providers, email/ICS, attachments, offline PWA editing, conflict resolution, audit history, backup/restore, deployment |

All four modules and all eight medical additions are part of the MVP. Build them in small stages; do not silently move approved features to phase 2.

### 2.2 Confirmed deployment and ownership model

- One family first. One installation, one household, one database.
- Other families receive separate installations/domains/databases. No multi-tenant SaaS, billing system, or cross-install data sharing.
- Retain `household_id` as an explicit boundary throughout the data model and authorization layer.
- Every adult uses their own account. Named caregiver access is included in the MVP.
- Defaults: English, kilometres, CAD, household timezone `America/Toronto`.
- Installation must be repeatable without editing application source or copying one family's data/secrets into another installation.

### 2.3 Later / excluded

- Financial module: insurance/subscription renewals, bills, tax deadlines, and related records.
- Budgeting, spending analysis, financial planning, or calculations beyond record costs and totals.
- General child/guest portals, signed public share links, and general sitter/mechanic access.
- Family medical history; this was a separate ninth suggestion, not one of the eight approved additions.
- Automated medical diagnosis, treatment advice, interaction checking, inferred dosage changes, and clinical decision support.
- Dose-taking/adherence logs and time-critical medication-dose alerts. Prescription/refill administration is included.
- Automated VIN recall checks, healthcare/pharmacy integrations, OCR, AI analysis, and other external data integrations.
- Native mobile apps, SMS, push notifications, full calendar synchronization, French UI, and additional currencies/units.

Manual entry of a recall notice, insurance expiry, or medical document is permitted without implementing an integration or the Financial module.

## 3. Technology and deployment constraints

| Area | Confirmed constraint / build baseline |
|---|---|
| Backend | Plain PHP 8.4, no application framework |
| Database | MySQL or MariaDB on the selected host; PDO, InnoDB transactions, foreign keys, `utf8mb4` |
| Front end | Server-rendered PHP plus Alpine.js and a focused plain-JavaScript offline interface |
| Build tooling | No Node, React, or front-end compilation step |
| Alpine | Self-host a pinned CSP-compatible distribution; do not weaken CSP to accommodate the standard build |
| Dependencies | Minimal maintained libraries for TOTP, SMTP, ICS and cryptographic/container tasks where needed. Composer is allowed; lock dependencies and vendor them so hosting does not need Composer |
| Hosting | Web Hosting Canada shared hosting/cPanel is the intended target; exact capabilities are not yet verified |
| Repository | Private GitHub repository |
| Deployment | Checks followed by deploy on push to `main`, over SSH/rsync when supported; documented SFTP or cPanel alternative |
| Background work | Database-backed jobs/outbox and bounded cron runs; no permanent workers or additional queue infrastructure required |
| UI strings | Central translation files from the start; English content only initially |

Verify supported database version/collation, PHP extensions, secure document-root mapping, SMTP access, cron limits, SSH/SFTP, dump tooling, disk/inode quotas, and resource limits during setup. Do not assume SSH or cPanel Git features are available on the plan.

Use a separate hosting account for the application where practical. A separate subdomain and database do not isolate it from another application running as the same hosting OS account. If shared account hosting is retained, document that exposure before medical production use. Do not claim that moving to a VPS automatically solves application security or operational maintenance.

## 4. Application structure and core invariants

### 4.1 Minimal structure

| Location | Purpose |
|---|---|
| `public/` | Only public entry point, static assets, service worker and PWA manifest |
| `src/Http/` | Routing, request parsing, middleware, HTML/JSON controllers |
| `src/Auth/` | Login, TOTP, sessions, recovery and centralized authorization policies |
| `src/Domain/` | Shared business services for tasks, medical entries, appointments, sync and jobs |
| `src/Storage/` | PDO repositories, transactions, file storage and cryptographic adapters |
| `templates/` | Escaped PHP templates and shared components |
| `resources/` | English strings and selectable starter templates |
| `database/` | Numbered migrations, clean-install SQL and synthetic seed data |
| `bin/` | CLI migrations, scheduler, mail worker, backup/restore and diagnostics |
| `tests/` | Business-rule, authorization, integration and browser tests |
| Server-only paths outside web root | Configuration/secrets, uploads, encrypted archives and protected operational logs |

This is a suggested layout, not a framework to build. Prefer straightforward PHP functions/classes and small libraries. Reuse business services between normal forms and JSON sync so online and offline submissions have the same validation and side effects.

### 4.2 Invariants

1. All access is denied unless explicitly authorized server-side.
2. Every relationship belongs to the correct household and, for medical content, the correct person. Check linked IDs, not just the main submitted record.
3. Patient, record owner, logged-in actor, assignee and watcher are different concepts.
4. UUIDs identify objects; they are not authorization credentials.
5. Retried mutations must not create duplicate business effects.
6. Medical prescription history is retained through explicit dated versions/events, not overwritten.
7. Permission changes are checked at execution time, including queued notifications and offline writes.
8. No medical content goes into generic logs, third-party telemetry, unauthorized aggregate results or shared caches.
9. Restore, deployment and offline schema changes must preserve consistency and pending work.
10. No claim of permanent history overrides the documented deletion/retention policy.

## 5. Accounts, privacy and access grants

### 5.1 Roles and identity

| Role | MVP permissions |
|---|---|
| Owner | Household/account administration, settings, operations and encrypted backup management. No automatic access to another person's private medical content |
| Adult | Household-visible non-medical records, their own private content and explicitly granted medical content |
| Medical collaborator | Named authenticated spouse/caregiver account with only granted medical access; no automatic household-wide or administrative access |
| Child / general guest | Schema may reserve values; disabled in MVP and denied by default |

A spouse who already has an Adult account uses that account for medical grants. An outside caregiver uses a restricted Medical collaborator account within this installation; it must not be treated as a household Adult simply to make login work.

Each adult securely creates/claims their own medical profile through an authenticated, verified flow. An Owner cannot claim an existing person's medical profile, rebind its account, change its verified email, or reset credentials in a way that silently grants medical access. Unlinked/dependent profiles require a documented authorized-representative setup; do not infer authority from the Owner role. Detailed child access remains later scope.

### 5.2 Visibility

- Use **Household** in the UI instead of **Public**. No record is publicly visible on the internet.
- Non-medical entries support Household and Private. Conservative development default: Private content belongs to its designated record owner, independent of assignment; no Owner bypass. Confirm the final non-medical Owner policy before production.
- **Confirmed medical default: Private.** Access belongs to the person and explicitly authorized accounts. The standard medical workflow must not offer a casual household-public switch.
- A household-visible parent can contain a private child entry. A private parent cannot leak through a more permissive child. Effective access must satisfy all applicable restrictions.
- Attachments, derived previews, linked notes and history cannot be less protected than their source. Avoid ambiguous multiple-parent attachment links; use one protected parent plus explicitly checked relationship links.
- Shared provider contact information may be household-visible, but the fact that someone visited that provider, private notes, and medical links follow patient permissions.

### 5.3 Explicit medical grants

**Confirmed:** a person or explicitly authorized representative grants access to a named authenticated spouse/caregiver account. Relationship, assignment, watcher status, editing rights and Owner status do not themselves confer access or onward-sharing rights.

The grant interface must support:

- Scope: whole medical timeline, selected sections, or selected records.
- Actions: view, and separately enabled edit; view-only preselected.
- Explicit download/export and offline permissions as additional build-baseline controls. Caregiver offline access is disabled unless granted; own-device enablement is still required.
- Grantor, grantee, scope, permissions, creation time, optional expiry and revocation time.
- A readable access list: e.g. “Shared with Jane — view only — expires June 30.”
- Immediate server revocation, audit entry and removal from future sync/notification eligibility.

Recheck grants for every route, query, search, cost total, count, timeline, attachment, summary, print/export, audit view, notification, calendar payload and sync operation. Do not leak inaccessible record names, counts, provider associations or old values in errors/conflicts.

Previously emailed, downloaded, printed or exported information cannot reliably be recalled. A disconnected device cannot receive a revocation until it reconnects. At next online contact, block unauthorized reads/writes and remove revoked content from managed local storage. Make these boundaries clear without promising remote wiping of all copies.

### 5.4 Hosting and backup trust

App permissions protect users from unauthorized access through the application. They are not end-to-end encryption from the hosting administrator. Server-readable content and runtime keys remain within the hosting trust boundary.

The Owner may manage/download an **encrypted** whole-install archive without getting an application bypass to browse another person's medical content. Anyone holding the restore private key and runtime decryption keys can potentially recover that content. This separate trust decision must be explicit before production. Do not implement an Owner impersonation or “view as user” shortcut.

## 6. Shared data model

The developer must deliver an ERD, migrations and a short data dictionary. The following are logical entities; sensible table naming and normalized relationship tables are expected.

### 6.1 Common fields and database rules

- Client-generated UUIDs for offline-editable entities; use a consistent indexed representation across clients/database.
- Explicit `household_id`, appropriate person/item owner references, creation actor/time, server revision, update actor/time, and deletion/archive state.
- Use server-issued integer revisions for concurrency. Keep effective dates separate from recorded timestamps.
- Use UTC for instants plus the appointment's IANA timezone. Keep date-only deadlines as `DATE`, not midnight UTC.
- Preserve unknown/approximate historical dates with precision metadata. Do not invent January 1 dates or exact times.
- Costs: nullable `DECIMAL`, explicit currency (CAD initially), and a defined “amount actually paid” convention. Zero differs from unknown. Aggregate only authorized records and never sum unlike currencies.
- Foreign keys and application checks must prevent cross-household and cross-person links. Use normalized typed relations or rigorously checked link tables rather than unchecked polymorphic IDs.
- Stable ordering for timelines/pagination: effective date plus unique ID. Clearly label unknown dates.
- Use JSON for genuinely flexible noncritical metadata, not primary recurrence, permissions, prescriptions or important searchable medical fields.

### 6.2 Shared entities

| Entity | Purpose / important fields |
|---|---|
| Household | Name, timezone, locale, units/currency, installation identifier and sync epoch |
| User | Household, name, verified email, role, password hash, encrypted TOTP seed, status and reminder preferences |
| Auth support | Sessions, hashed recovery codes, invites, verification/reset tokens, rate-limit state and security events |
| Item | Vehicle, home/equipment, pet or person; category/name, owner and visibility |
| Category detail | Vehicle detail, home/equipment detail, pet detail and person profile in side tables; person profile includes display/legal name as needed, optional birth date with precision, care contacts and emergency contact. Do not collect health-card/government identifiers by default |
| Task rule | Item, title, schedule type/interval, time/distance conditions, anchor policy, assignee, visibility, reminder overrides, active/paused/retired status |
| Task occurrence | Specific due date/distance, current status, snooze/defer details and completion link; preserves historical due instances |
| Odometer reading | Vehicle, reading/date, units, source, correction/supersession history |
| Appointment | Item/person, provider, GP/specialist/test/other type, start/end/timezone or all-day date, location, status, preparation/outcome, optional occurrence/referral/follow-up links |
| Record | Completed service/care/event, item, dates, provider, optional occurrence/appointment, cost/currency, odometer and notes |
| Provider | Contact details and type; private relationship notes kept separately |
| Attachment | One protected parent, generated storage key, original display filename, verified MIME/size, checksum, encryption/key version, status and optional derivative links |
| Watcher | Task/appointment recipient relationship; no access grant implied |
| Medical access grant | Person, grantee, permitted scope/actions, grantor, grant/expiry/revocation times |
| Outbox and reminder delivery | Durable queued email, schedule/version/recipient identity, attempts/status and safe delivery diagnostics |
| Change history | Protected old/new field values or versions, actor, effective/recorded times and relevant source revision |
| Security audit | Login/recovery/grant/download/export/administrative events with minimal metadata; no clinical values |
| Sync support | Device records, operation receipts, committed change feed, deletion markers, conflict records and migration/schema versions |
| Operations | Migration history, job locks/status, backup manifests/status and retention settings |

Do not make appointment, occurrence and service record synonyms. A booked visit may be cancelled; a completed visit may produce several records; one service visit may complete several occurrences through explicit links. Count the invoice cost once, with any allocations summing to the recorded total.

## 7. Task scheduling, history and costs

### 7.1 Scheduling model

Support one-off dates, intervals in days/weeks/calendar months/years, fixed annual/seasonal dates, and vehicle distance thresholds. Date and distance conditions are **OR**, whichever becomes due first.

For a vehicle, store both `next_due_date` and `next_due_odometer` where applicable. Check date conditions in the scheduler and distance conditions whenever an odometer reading is recorded. Show the reason: “Due by date,” “Due by distance,” or both. Do not predict a mileage due date unless a separate future estimation feature is specified.

**Build baseline for recurrence:**

- Routine service defaults to next interval from actual completion date/odometer.
- Renewals and seasonal tasks default to their fixed calendar anchor; late completion does not move next year's season or contractual date.
- Store this policy per rule and allow editing. It is not a single global choice.
- Calendar months are not 30-day increments. Specify end-of-month behaviour: clamp to the last valid day while preserving the original day anchor for later occurrences. Define leap-day annual handling explicitly and test it.
- Snooze changes notification timing; deferral records a revised action target/reason and retains the original due history. Neither means completed.
- Completing a task creates the completion record, closes the occurrence, calculates the next occurrence, writes history and queues side effects in one transaction.
- If a historical record is edited/removed, explicitly reconcile any affected schedule; do not silently leave incorrect next-due state or recalculate from the most recently entered rather than effective-date record.
- A rule can be paused/retired without erasing its past occurrences.

Distance corrections must retain provenance. Flag unexpected decreases for confirmation rather than silently replacing the current reading; support legitimate correction/odometer-replacement cases with a documented baseline adjustment.

### 7.2 Module details

**Vehicle:** make/model/year, VIN, plate, distance unit/current derived odometer, provider, records and documents. A finding such as worn rear brakes becomes its own follow-up task with date/reason/status.

**Home:** support a home with linked equipment/appliance items. Associate warranties and service records with the specific appliance, not only a free-text house note. Use install/purchase/expiry dates when known.

**Pet:** species, breed, birth date, microchip, provider, visits/vaccinations and manual prevention/grooming schedules. Schedules come from the vet/product plan, not an inferred medical regimen.

**Costs:** item and period totals, clearly showing excluded unknown costs. Optional provider/invoice grouping must avoid duplicate counting. No budgeting dashboard.

## 8. Medical MVP — full approved scope

### 8.1 Individual timeline and core records

Each person has an individual medical profile, a chronological history and a separate upcoming view. Support filtering by type/date and links between related visits, conditions, prescriptions, tests and referrals. Show the patient name prominently on forms, uploads and printable material.

| Feature | Required behaviour |
|---|---|
| Previous appointments | Historical GP/specialist/other visits, reason, provider, location, outcome, notes, documents and follow-ups |
| Upcoming visits/tests | Actual scheduled GP/specialist/test appointments, facility, start/end/timezone, preparation instructions, reminders and ICS |
| Appointment status | Scheduled/completed/cancelled/missed; preserve rescheduling history. A date in the past does not mean care was completed |
| Diagnoses/conditions | Name, diagnosis/onset date and precision, provider/source, active/resolved status, notes and links. Distinguish clinician-reported diagnosis from unconfirmed user notes |
| Illness episodes | Separate onset/recovery dates, notes/symptoms, provider/visit links and optional relation to a continuing condition |
| Medication list | Current/past entries including non-prescription medication when entered, recorded strength/form/route/directions, reason, dates and last-confirmed-current date |
| Prescription history | Current/past issued prescriptions, prescriber/pharmacy, dates, quantity/refill/expiry information when known, recorded directions and linked medication |
| Prescription events | Dated issue/renewal/change/fill/refill/discontinuation history, effective versus recorded date, source/actor and supporting documents |

### 8.2 Keep medications, prescriptions and events separate

**Confirmed:** these are different entities, not one editable medication row.

- `medication` identifies the person's medication entry and current/past reported use.
- `medication_regimen_version` preserves dated strength, route, frequency/directions and status changes.
- `prescription` represents an issued prescription and links to medication/regimen, prescriber and pharmacy.
- `prescription_event` records subsequent issues, fills, renewals, changes and discontinuations without erasing previous instructions.
- Medication changes must preserve effective history. Editing a mistaken entry is distinguishable from a clinician-directed change.
- Prescription expiry does not automatically stop a medication; a fill does not prove adherence; an ordered test does not prove performance; a result viewed in the app does not prove clinician review.
- Related regimen fields such as strength/dose/frequency form a coherent conflict unit. Do not automatically combine clinically inconsistent fragments from two users' edits.
- Store recorded instructions without calculating dose changes, dispensing advice or treatment recommendations.

### 8.3 All eight additional features — confirmed MVP

| # | Feature | Minimum required functionality |
|---|---|---|
| 1 | Allergies and adverse reactions | Substance/medication, reaction, severity if known, source/date, allergy versus intolerance/side effect, supporting notes. Explicitly distinguish unknown status from no known allergies |
| 2 | Test results and reports | Test/result dates, provider, attachments and follow-up actions. Separate ordered/scheduled/performed/result received/reviewed states; record who reported clinician review |
| 3 | Referrals and follow-ups | Sent/acknowledged/waiting/booked/completed/cancelled states, referring/receiving providers, dates and check-status reminders; link to eventual appointment |
| 4 | Appointment preparation and outcomes | Questions to ask, documents to bring, provider-supplied preparation instructions, visit notes, recommendations and next actions |
| 5 | Printable medical summary | User-selected current medications, allergies, conditions, care contacts and emergency contact; person name, generated date and last-confirmed information; authorization enforced before rendering |
| 6 | Symptoms and measurements | Dated symptom notes and readings such as blood pressure/weight/glucose, units/source and optional related visit/condition; no automatic interpretation |
| 7 | Vaccination and procedure history | Vaccinations, surgeries/procedures/hospital stays, dates/provider/documents and provider-entered follow-up reminders |
| 8 | Medical devices and supplies | Device identity, provider-recorded settings, service history, supplies/replacement events and reminders; CPAP is a relevant example |

### 8.4 Medical entities and safe history

Use normalized tables for conditions/episodes, allergies and allergy-status metadata, medications/regimen versions, prescriptions/events, tests/results, referrals/status events, observations, vaccinations, procedures, devices and supply/service events. Reuse appointments/providers/attachments/tasks where appropriate. Use many-to-many links when one visit covers several conditions.

For measurements, preserve original value/unit/source. Blood pressure needs separate systolic/diastolic values; do not treat all readings as a single untyped string or silently mix units. The first release may provide simple history tables; advanced charts are unnecessary.

Generate the timeline from dated source records or a rebuildable index. Do not create an independently editable duplicate of each clinical fact. Record corrections/supersessions with provenance. Past prescriptions must remain readable to authorized users under the retention policy.

## 9. Screens and practical usability

| Screen | Minimum behaviour |
|---|---|
| Login/setup/recovery | Individual login, TOTP enrollment, recovery codes, verified account setup and secure recovery |
| Dashboard/action inbox | Authorized due/overdue tasks, upcoming visits, waiting referrals/results and renewals; filter by category/person/assignee |
| Items | Vehicle/home/equipment/pet profiles and maintenance/care history |
| Person medical workspace | Own or granted timeline, upcoming view and access-limited section tabs |
| Quick add | Select person/item and entry type, enter essential date/details, optionally add provider/documents/cost |
| Task completion | Effective completion date/distance, record/documents/cost, next due preview and confirmation |
| Medical entry forms | Structured core fields with optional details; patient identity always visible |
| Providers | Reusable contacts; no unauthorized patient associations or private notes |
| Documents | Authorized upload/download, optional safe preview, clear upload/pending status |
| Access management | Named grantees, scope/actions/expiry and grant/revoke controls |
| Sync/conflicts | Pending count, last successful sync, retry status, unsynced attachments, side-by-side authorized conflicts |
| Settings/operations | Preferences, sessions/security, authorized exports, backup/cron/mail health and storage use |

Usability baseline:

- Mobile-first readable layouts, large touch targets, keyboard access, focus labels, clear validation and no colour-only meaning.
- Short forms first; expand optional detail. Preserve entered values on validation/network failure without exposing them in URLs.
- Separate “Saved on this device,” “Synced,” and “Needs attention.” A locally saved entry is not a server backup.
- Restore last useful filters but do not expose the previous account's private screen after account switching.
- Show provenance and freshness: “Last confirmed current on…” for medication and generated/updated dates on summaries.
- Provide snooze/reschedule/cancel/complete as distinct actions.
- App-wide search is scoped before returning titles, counts or snippets. Search private text server-side only through authorized queries; do not create a public full-text index.
- Allow authorized CSV/JSON export plus associated documents; exclude inaccessible sections, audit secrets and other people's data. Use clear warnings for sensitive downloads without turning routine entry into an approval process.
- No third-party analytics, session replay, advertising scripts, remote fonts or remote medical document viewers in the application baseline.

## 10. Email reminders and calendar files

### 10.1 Reminders and delivery

**Confirmed:** email only, using SMTP from a named address on Rob's domain. Default date reminders: 14 and 2 days before due. Assignee receives them; authorized watchers may also receive them.

Build baseline:

1. Resolve offsets by task override, item override, recipient default, then installation default. Preserve each recipient's applicable preference.
2. Run date scheduling daily using the household local date; queue distance-triggered due reminders when readings cross thresholds.
3. Use a transactional outbox and delivery records with unique occurrence/appointment revision, recipient and reminder-stage keys. Claim jobs under a lock/lease and retry with bounded backoff.
4. Reauthorize recipients immediately before sending. Drop revoked recipients and superseded/cancelled events; do not keep stale sensitive email bodies in queues indefinitely.
5. Catch up after missed cron runs using a durable last-run window. Coalesce missed stages into a useful current reminder rather than sending several stale messages at once.
6. Proposed overdue default: weekly until completed/deferred/paused, with per-rule disable/snooze. This remains a preference to confirm, not a prior confirmed decision.
7. Record SMTP acceptance/status and safe errors. SMTP cannot promise exactly-once inbox delivery; handle ambiguous send outcomes explicitly rather than claiming a log eliminates all duplicates.
8. Keep medical subjects/bodies generic by default: “Upcoming appointment — sign in for details.” Do not expose diagnoses, results, medication names or documents by default. Any extra detail must be an explicit privacy choice.
9. Configure and test the sending domain's SPF/DKIM/DMARC and actual deliverability; credentials stay server-side. Do not fall back silently to unreliable PHP `mail()`.

Daily cron/email is not a reliable time-critical medication-dose alerting system.

### 10.2 Calendar behaviour

- Appointment confirmation email includes an ICS attachment; appointments can also be downloaded as ICS by an authorized user.
- Keep a stable event UID. Track sequence/revision and DTSTAMP; send correct updates/cancellation messages rather than generating unrelated new events.
- Model timezone, daylight-saving changes, all-day dates and end times correctly. Escape/fold ICS content using a maintained implementation.
- Keep medical event summary/description generic by default; no private details or bearer-token download links in calendar files.
- Test initial import, reschedule and cancellation in the actual intended Outlook/Google/Apple clients. Receiving an updated attachment does not guarantee every calendar client updates a previously imported standalone event automatically.
- Full calendar subscription or bidirectional sync is outside MVP.

## 11. Offline PWA, sync and conflicts

### 11.1 Required offline experience

**Confirmed:** create and edit entries offline on a phone, including queued attachments, then synchronize later. Independent field edits merge; conflicting edits to the same field require a user choice. Delete-versus-edit conflicts require explicit resolution.

Server-rendered pages alone are not an offline editing interface. Implement a small JS interface capable of displaying selected IndexedDB data, editing it and maintaining the operation queue. Online forms and sync use the same server business services.

- The service worker caches versioned static assets and a generic offline shell. Do not cache personalized HTML or sensitive API/document responses indiscriminately.
- Use appropriate `Cache-Control: no-store` on sensitive server responses and an explicit service-worker exclusion policy. HTTP headers alone do not define a safe custom service-worker cache strategy.
- Sync on app open, reconnect and user request. Background Sync is an enhancement, not a required dependency or promise.
- Request persistent storage where available, inspect quota, handle denied requests and storage eviction/failure. Installing the PWA does not replace syncing/backups.
- Keep large documents on-demand; allow selection of offline sections/records and surface actual storage usage.

### 11.2 Medical offline security

- Medical offline access requires explicit per-device enablement on a trusted device and a server-side permission allowing the selected scope.
- Build an encrypted local vault for medical records, pending medical edits and blobs. Use established authenticated encryption and a reviewed Web Crypto/key-management design; do not invent a cipher or store the plaintext vault key next to the ciphertext.
- An offline unlock secret is separate from online session cookies/TOTP. A passphrase-derived wrapping key can protect a random vault key; choose and document a suitable established KDF and measured parameters. A short UI PIN or non-extractable browser key alone is not a confidentiality guarantee.
- Do not persist session credentials, TOTP secrets or decrypted medical content in IndexedDB/localStorage. Clear decrypted memory on lock and account switch. Provide an inactivity lock and an obvious manual lock.
- Browser-profile/device access and malicious scripts are explicit threats. Encryption does not defeat scripts running inside an unlocked app or a fully compromised device. Strict output handling/CSP remain essential.
- Shared-device mode disables medical offline retention and clears session/private view state on logout.
- Normal logout clears the local vault/queue after handling pending work. If unsynced entries exist, offer sync first, cancel logout, or explicitly discard them; do not silently destroy work. Never upload one user's queue under another user's session.
- Password/offline-passphrase changes, forgotten vault secrets, device removal and key rotation need tested flows. Explain that losing an offline unlock secret can lose unsynced local work; never promise recovery through an unauthenticated backdoor.

### 11.3 Sync protocol

Use a centrally authoritative server with field/group revisions and three-way comparison, not device-clock last-write-wins. Full distributed version vectors are unnecessary for this architecture.

Each operation carries an operation UUID, device ID, entity UUID, operation type, base revision(s), changed fields/groups and dependency references. The server determines the household, actor and permitted scope from authentication; it does not accept client permission fields as authority.

Push behaviour:

1. Authenticate/authorize and validate operation size, allowed fields and relationships.
2. Recheck current grant/revocation state, including offline operations created before a grant expired.
3. Detect a previously committed operation and return its permitted receipt without repeating side effects.
4. Within a transaction, validate base revisions, apply the accepted change, write protected history/feed events and queue side effects. Record the operation receipt atomically.
5. Return per-operation accepted/conflict/rejected results. The client removes only durably acknowledged operations; a lost reply must be safe to retry.
6. Handle parent-before-child dependencies and partial batches; a rejected parent must not create orphan documents or dependent entries.

Pull behaviour:

- Use an opaque cursor over a committed ordered change feed. Do not rely only on `updated_at` or an auto-increment allocation whose transactions can commit out of order.
- For this small deployment, a transactional sequence row/lock held through commit is an acceptable simple way to guarantee feed ordering. Document and test the chosen alternative if different.
- Apply authorization filters, access revocations, deletion markers and newly granted snapshots as well as ordinary field updates. Granting access to old content must work even if its content did not change after the client's cursor.
- Page in bounded batches using a stable high-water mark. Move the client's cursor only after local application succeeds.
- Keep device/schema/sync-epoch identifiers. Define a bounded feed/receipt retention policy and device expiry. An expired device gets a full-resync/rebase path, not silent replay of stale commands after deduplication history has expired.
- Rebase preserves pending work for authorized review; it must not discard it or automatically resurrect deleted data.

### 11.4 Conflict rules

| Situation | Behaviour |
|---|---|
| Different independent fields changed | Merge both if validation and permissions still hold |
| Same field changed to the same value | Treat as converged; avoid an unnecessary prompt |
| Same field/group changed differently | Show authorized base/current/proposed values and ask which to keep |
| Coherent medication regimen fields changed | Resolve the regimen group as a unit; do not combine fragments automatically |
| Edit versus deletion | Prompt an authorized user; no automatic resurrection |
| Ownership, visibility or grant change | Reauthorize and use dedicated permission workflows; never generic automatic merging |
| Permission revoked | Reject the write without revealing inaccessible current/base values; purge managed cached content on reconnect |

Conflict resolution is itself a revision-checked operation. If the record changes again while a choice is displayed, re-evaluate rather than overwriting newer work. Preserve rejected proposals only within an authorized encrypted conflict queue and the retention policy.

### 11.5 Application updates

Version service-worker caches, IndexedDB schemas and sync protocol. Migrate locally in transactions; do not force-reload or purge old caches/queues while pending writes are at risk. Maintain a defined compatibility window or read-only recovery path for older clients. Test app updates with unsynced records and attachment blobs.

## 12. Authentication, security and attachment handling

### 12.1 Account protection

- TOTP required for all active user roles; setup must verify possession before activating the factor. No Owner or caregiver exemption.
- Passwords via PHP `password_hash()`/verification/rehash, Argon2id where available; a vetted fallback must avoid silent password truncation and be documented.
- Encrypt TOTP seeds with an application key outside source/webroot; hash random single-use recovery codes. Never log seeds, QR setup URIs, codes, passwords or tokens.
- Rate-limit passwords, TOTP, recovery, token verification and sensitive operations; use bounded lockouts/backoff rather than easily abused permanent account locks. Prevent accepted TOTP replay within the supported validation window.
- Sessions: Secure/HttpOnly/SameSite cookies, session regeneration on authentication/privilege changes, idle and absolute expiry, and server-side revocation. Do not put session tokens in URLs or browser storage.
- Password/MFA/email changes and access-grant/export/backup operations require appropriate recent reauthentication. Provide a session list and revoke-other-sessions action.
- Use verified, expiring, single-use invite/reset tokens with hashed server storage and generic non-enumerating responses.
- Password reset does not bypass MFA. MFA loss/recovery is a separate documented procedure. No Owner impersonation or silent administrative reset path; unresolved recovery can suspend access rather than expose content.
- Account removal/deactivation revokes sessions/grants. Users cannot self-assign Owner, change patient identity or expand grant scopes through mass assignment.

### 12.2 Request and browser protection

- Central authentication, CSRF and authorization middleware; all state changes use protected non-GET requests. Sync using cookie authentication also requires CSRF protection.
- Prepared statements; allowlist sort columns/identifiers and all writable fields. Validate server-side, including data read back from IndexedDB.
- Escape output by context. Render plain notes as text; no arbitrary HTML/JS from records or attachments.
- Strict CSP compatible with Alpine's CSP build; framing restrictions, `X-Content-Type-Options: nosniff`, suitable Referrer/Permissions policies, and HTTPS-only behaviour. Enable HSTS after validating the deployment; do not casually include unrelated subdomains.
- Self-host pinned assets, remove debug pages/phpinfo/installers from production, disable displayed errors and keep secrets/logs outside public root.
- Same-origin API defaults; no wildcard credentialed CORS. No public registration, anonymous medical links or automatic fetching of user-supplied URLs in MVP.
- Keep sensitive terms out of URLs, HTTP referrers, access logs and analytics. Health checks expose status, not private operational detail, and require authentication where appropriate.

### 12.3 Attachments

- Initial allowlist: necessary JPEG/PNG/WebP images and PDF; confirm mobile HEIC support/conversion separately rather than pretending it works. No executable uploads, HTML/SVG, archives or Office macros in baseline.
- Check extension, detected MIME/signature and parser constraints; the supplied browser Content-Type is untrusted. Randomize storage names and prevent path traversal/symlinks/overwrites.
- Proposed starting limits: 10 MB per file, with explicit file-count, request, decoded-image dimensions and household storage quotas. Confirm actual limits against the plan.
- Store outside the web root, encrypted for medical content. Downloads and derivatives pass current authorization; never expose raw storage paths or permanent public URLs.
- Prefer downloads in the first release. Any inline PDF/image preview must have a deliberately restricted execution context and headers; safe thumbnails inherit protection. Never serve arbitrary uploaded active content under the app origin.
- Sanitize image metadata/strip GPS from derived images; preserve document fidelity. Do not overwrite the only original with a lossy mobile compression step. Document original/derivative retention and access.
- If malware scanning is available, use a private/local service under the data policy. Never send medical uploads to public scanners/OCR/conversion services without a separate explicit decision.
- Stage uploads with expiry and quota accounting; validate checksum and mark ready only after complete upload. Clean abandoned/orphaned uploads safely; retries must not multiply stored copies.

### 12.4 Encryption and audit

Use established authenticated encryption for sensitive medical fields, medical attachments and protected history, with versioned keys, unique nonces and integrity checking. Keep routing/index metadata minimal and authorization-protected. Document any plaintext metadata needed for authorized filters; do not claim every database byte is encrypted.

Runtime keys belong in a restrictive server-only configuration/key path, never Git. Key separation reduces some compromise paths but cannot defeat full application/hosting compromise. Specify generation, rotation, recovery and backup handling before using live medical data.

Separate protected content history from operational/security logs. Log access grants, recovery, important downloads/exports, administrative actions and medical access events with minimal identifiers. Authorized people can review relevant access history. Do not log clinical values, entire requests/responses, session secrets, or document contents. Protect log access and define retention; do not promise that logs on a compromised shared host are tamper-proof.

## 13. Backup, restore and deletion

### 13.1 Backup baseline

- Nightly consistent database backup plus referenced attachment files and a versioned manifest/checksums. Include required schema/app version and recovery instructions.
- Avoid a database/filesystem mismatch: use a database snapshot plus immutable attachment versions and delayed purge or a documented brief backup lock. Check files against the manifest.
- Encrypt data before writing durable backup archives; do not stage plaintext SQL/medical documents in a web-accessible temp directory.
- Use a maintained authenticated streaming/container implementation for archive encryption. A random symmetric archive key may be wrapped to an owner-held public key; store only the corresponding public backup-encryption key on the web host. Do not use a sealed-box primitive as a whole-large-archive streaming format.
- Keep the restore private key off-server. Package runtime content-key recovery material inside the encrypted recovery archive or a separate documented secure recovery package. The full restore key path must be tested.
- Keep an encrypted off-server copy in a destination selected before production. Confirm who can access it, where it is stored and retention; do not choose a cloud account or send data without configuration/authorization.
- Owner downloads return ciphertext only after reauthentication; a backup-download route is not a browse-all-medical route.
- Proposed retention: 14 daily and 8 weekly. Confirm before production and enforce failed-upload/retention errors visibly.
- Track last successful local backup, last successful off-server copy, archive size, failures and last restore test. Never mark an unverified/failed archive as successful.

### 13.2 Restore procedure

Restore into an isolated environment first: obtain archive/key, verify integrity, decrypt securely, restore matching database/files/content keys, verify documents and medical authorization, then reconfigure environment-specific secrets.

After a production restore, invalidate restored sessions/reset tokens, increment the sync epoch and reconcile potentially restored deleted data or access grants before exposing the site. Freeze restored delegated medical grants until reconfirmed/reconciled; do not let an old backup silently restore revoked access or resurrect deleted medical content into synced devices. Use a mail sink in restore testing so old reminders are not emailed.

Required recovery evidence: clean installation, restored database, verified encrypted attachments, working decryption keys, valid user access boundaries and no accidental reminder replay. Document recovery time and actual data-loss window observed; nightly backups do not include unsynced device-only entries.

### 13.3 Corrections, deletion and retention

Distinguish correction, archive, soft delete and permanent purge. Proposed development defaults: 30-day recoverable deletion, 90-day operational/security logs, and sync/conflict retention coordinated with device expiry. These are configurable product defaults to confirm, not legal retention requirements or permission to destroy production data automatically before policy setup.

Clinical history remains while the active record and policy require it. Purging medical content also handles old/new audit values, pending conflicts, derivatives, search material and staged uploads. Retain minimal nonclinical deletion markers long enough to prevent old clients resurrecting entries. Backups age out under their declared retention rather than pretending existing archives can always be selectively edited. Define stale-device rebase behaviour and post-restore reconciliation accordingly.

## 14. Performance, operations and maintainability

- Add measured indexes for household/person/item plus effective/due date/status and for grants, revisions, operation IDs and outbox state. Avoid unbounded timeline or attachment queries and N+1 provider/document lookups.
- Paginate timelines with stable date/ID cursors. Load only authorized summaries initially; lazy-load document previews and large histories.
- Pull incremental sync in bounded batches, with a configurable limit; upload large blobs separately so text changes can complete.
- Use plain SQL transactions and bounded cron jobs with locks/leases and safe retries. No Redis, Elasticsearch, microservices or resident workers are required for this family-scale MVP.
- Profile target queries with realistic synthetic history/documents and the host's actual limits. Proposed target: common warm online views respond from the server within one second for representative seeded data; report hardware, dataset, percentile and network separately rather than claiming an unmeasured SLA.
- Keep optional image processing bounded by pixel/memory limits and outside latency-critical page requests where practical.
- Health view: database/storage, scheduler/outbox age, SMTP errors, disk/quota, backup/off-server/restore status, application/schema version and safe diagnostics.
- Limit error detail in the UI; use correlation IDs and protected redacted logs. Operational alerts carry no medical contents.
- Maintain dependency/license inventory, lockfiles, pinned GitHub Actions references, update procedure and a supported PHP/database compatibility matrix verified on the target host.
- Keep application data/config/uploads/backups outside release replacement/deletion paths. A deploy must never wipe user content via an overly broad rsync delete.

## 15. Starter templates

Templates are selectable suggestions, never automatically activated medical or mechanical instructions. Users confirm dates/intervals against their manual, manufacturer, vet or care plan. Preserve the template source/version on created tasks while allowing per-item edits. Do not silently change existing schedules after a template update.

| Category | Offered starter tasks | Scheduling basis |
|---|---|---|
| Vehicle | Oil/filter, tire rotation, spring/fall tire swap, brakes, engine/cabin air filters, coolant service, wipers, battery test | Manual/user-entered time/distance; original draft examples such as 8,000 km or 6 months are examples only, not verified recommendations for Rob's vehicles |
| Vehicle administration | Plate validity check, insurance expiry, manually entered recall follow-up | Set jurisdiction/vehicle-specific dates. For eligible Ontario personal vehicles, offer validity check rather than assuming manual annual plate renewal |
| Home | Furnace filter, furnace/heat-pump/AC service, gutter cleaning, dryer vent, water heater, fridge filter, taps winterization, sump pump, extinguisher/roof inspection | Manufacturer/user-selected intervals or fixed seasonal dates; service suitability must be confirmed |
| Home safety/warranty | Smoke/CO alarm testing, battery/replacement dates, appliance warranty expiry | Offer monthly testing reminders, but battery/replacement timing follows the actual device/manufacturer; do not impose a blanket ten-year CO alarm life |
| Pet | Wellness visit, vaccinations, flea/tick/heartworm prevention, dental assessment/care, grooming, nails, licence | Vet/product/user-entered schedules; no universal monthly prevention or annual anesthetic dental-cleaning requirement |
| Medical | GP/specialist visits, tests, referrals/follow-ups, refill/renewal, dental/eye appointments, vaccination follow-ups, device/supply replacement | Actual appointment dates or provider/prescription/user-entered plans; no universal annual GP or treatment interval |

Financial starter schedules are deferred with their module. Existing vehicle/home insurance expiry reminders can remain attached to those items without a migration that loses history later.

## 16. Development stages

| Stage | Work | Exit evidence |
|---|---|---|
| 0. Setup/design | Verify environment, repository structure, ERD, decision register, threat model and synthetic fixtures | Repeatable local install; baseline schema; security/data boundaries documented |
| 1. Identity and privacy | Individual accounts/TOTP/recovery/sessions, own-person profiles, medical grants and policy layer | Negative authorization tests, restricted caregiver login and no Owner bypass |
| 2. Prove difficult workflows | One private medical timeline, one medication/prescription change, one grant/revocation, one offline conflict; one offline vehicle completion with receipt | Retry/idempotency, coherent medical conflicts, offline vault and permission checks demonstrated |
| 3. Shared modules | Full item/provider/task/occurrence/history/appointment/document/cost features across Vehicles/Home/Pets | End-to-end service/care history and correct date/distance scheduling |
| 4. Complete medical | All core medical records and all eight additions, summaries/exports and action inbox | Medical feature checklist and person-scoped access tests pass |
| 5. Delivery and operations | SMTP/ICS, scheduler/outbox, encrypted backup/off-server/restore, deployment/rollback, remaining PWA update paths | Calendar/email tests, clean restore and deployment with pending work tested |
| 6. Family acceptance | Target-phone/browser testing, usability/accessibility, realistic authorized datasets and review of production decisions | Evidence against every release gate; controlled live rollout |

Stages are implementation order, not reductions to final MVP scope. Use a small complete slice to expose architecture problems early. No medical production shortcut while offline/security/recovery features are unfinished.

## 17. Acceptance and regression checks

Meaningful automated tests should cover business rules, authorization, concurrency and recovery-sensitive operations. Use browser/manual checks for usability and platform behaviour. Record actual results; never call this specification itself a passed test report.

| ID | Scenario and expected result |
|---|---|
| AUTH-01 | All active roles require password plus TOTP; invalid/replayed codes and recovery abuse are rate-limited/rejected |
| AUTH-02 | Password reset does not bypass MFA; no Owner impersonation, unauthorized email rebind or patient-profile claim |
| ACL-01 | User A/Owner without grant cannot retrieve User B's medical data by changing URL, UUID, query, JSON, linked IDs or attachment paths |
| ACL-02 | View-only caregiver cannot edit or expand/redelegate access; scope filters names, counts, history, providers, files and summaries |
| ACL-03 | Expired/revoked grants block server reads/writes, queued mail and pending offline mutations; reconnect removes managed revoked caches |
| ACL-04 | No cross-household/person joins or mass-assignment of owner/role/visibility/grant fields; private descendants remain private |
| MED-01 | Historical GP visit and future specialist/test display separately; cancelled/missed visits are not completed care |
| MED-02 | Diagnoses/illness episodes preserve source/status/date precision; unknown allergy status differs from none known |
| MED-03 | Current medication, historical regimens, issued prescriptions and prescription events remain separate and linked after renewal/change/correction |
| MED-04 | All eight medical additions support entry, authorized history, documents/links as applicable and correct permissions |
| MED-05 | Test ordered/performed/result-received/reviewed and referral statuses remain distinct; app viewing does not imply clinician review |
| MED-06 | Printable summary contains only authorized selected records and freshness dates; units are explicit |
| TASK-01 | Date/distance OR triggers correctly; completion/history/next occurrence are atomic and not repeated by retries |
| TASK-02 | Month end, leap year, fixed seasonal dates, late completion, snooze/defer, historical corrections and odometer corrections behave as specified |
| SYNC-01 | Offline create/edit/receipt upload survives reconnect, interrupted replies and retries without duplicate effects or lost queue entries |
| SYNC-02 | Independent fields merge; conflicting values and medication groups prompt; a second concurrent edit rechecks the resolution |
| SYNC-03 | Delete/edit conflicts never resurrect automatically; expired cursor/device rebase preserves authorized pending work |
| SYNC-04 | Committed feed ordering, pagination, newly granted old records, revocations and parent dependencies do not skip/leak changes |
| SYNC-05 | Two account logins on one browser, shared-device logout, vault lock and inactivity do not expose previous-user content |
| SYNC-06 | Service-worker/IndexedDB upgrades preserve unsynced text/blobs; quota/eviction/storage errors are visible and recoverable where possible |
| FILE-01 | Spoofed MIME/extensions, traversal, oversized/partial uploads, unsafe preview content and unauthorized downloads are blocked |
| MAIL-01 | Offsets, per-recipient preferences, missed cron catch-up, retries, rescheduling/cancellation and revocation behave correctly without claiming exactly-once SMTP |
| CAL-01 | ICS UID/sequence/timezone/daylight-saving/all-day handling and update/cancellation tested in selected real clients |
| SEC-01 | CSRF, injection/XSS payloads, CSP, sensitive cache exclusion and log redaction verified; no debug/secrets in release |
| OPS-01 | Encrypted backup/off-server transfer and a clean restore recover documents/keys and preserve privacy; restored grants/tokens/jobs do not replay unsafely |
| OPS-02 | Deployment and rollback preserve data/config/unsynced clients; failed migrations do not leave an apparently healthy partial release |
| UX-01 | Target phone/browser and at least a second-device conflict workflow tested; usable touch/keyboard controls, readable errors and explicit sync status |
| PERF-01 | Representative synthetic data and host measurements demonstrate bounded timeline/sync/job workloads; report actual results and dataset |

## 18. Developer deliverables

1. Private repository with runnable PHP source, pinned vendored dependencies, license inventory and no credentials/personal data.
2. Clean-install SQL, numbered migrations, ERD/data dictionary and synthetic fixtures.
3. Config example with placeholders and server-only key/storage paths; diagnostics for missing host capabilities.
4. All four MVP modules and the complete medical/access feature set, not placeholder screens counted as complete.
5. PWA/offline vault, transactional sync/idempotency/conflict handling and safe application-update behaviour.
6. SMTP/ICS and cron scripts with exact example commands adjusted to the verified account paths, plus configuration documentation.
7. Encrypted backup/off-server workflow, recovery key instructions and tested restore procedure.
8. Deploy workflow and manual fallback, release/rollback runbook, migration policy and secret setup instructions. Migrations run as controlled deployment steps, not automatically on ordinary web requests. Prefer CLI; if unavailable, document a tightly protected, reauthenticated maintenance mechanism.
9. Automated tests and a concise evidence report showing what passed, failed, was manual or remains untested, including target platform limitations.
10. User guidance for enrollment/recovery, privacy grants, offline limitations, exports, scheduling, data corrections and deletion.
11. An installation ZIP with one top-level project folder, SQL and README, excluding live config, keys, accounts, uploads and backups. Hosting maps the domain to its `public/` directory; never solve cPanel setup by exposing the entire project root.
12. Updated decision register and an honest production-readiness checklist; no invented deployment URLs, credentials or completed tests.

## 19. Remaining decisions and production gates

These are not reasons to stop building the isolated prototype. They must be resolved before dependent live configuration or real-data rollout.

| Topic | Development baseline | Required confirmation / gate |
|---|---|---|
| Host capabilities/isolation | PHP 8.4 + PDO/crypto/image support; separate account preferred | Actual WHC plan, document root, DB/version/extensions, cron/SSH/dump/SMTP support and account isolation |
| Non-medical private access | Record owner only; no Owner bypass | Confirm household preference without weakening confirmed medical rules |
| Medical administrative trust | No app bypass; restore-key holder is trusted with recoverable archive | Confirm who holds runtime/recovery keys and acknowledges the hosting/backup trust boundary |
| Caregiver/representative setup | Verified named users and explicit scope/actions | Document authorized profile claim and representative authority; no inferred Owner authority |
| Offline medical protection | Per-device opt-in, encrypted vault and shared-device restrictions | Reviewed key lifecycle/unlock/recovery design plus tested target-browser behaviour |
| Notification/calendar detail | Generic medical text; extra detail off | Exact optional disclosure controls and selected calendar-client behaviour |
| Overdue reminders | Proposed weekly, snoozable/optional | Confirm preferred frequency |
| Scheduling basis | Completion-based service; fixed-date renewal/seasonal | Confirm UI defaults; per-rule override always available |
| Storage/upload limits | Proposed 10 MB/file; bounded processing/quotas | Actual disk/inode limits, household quota, HEIC decision and expected document volume |
| Backup retention/off-server | Proposed 14 daily + 8 weekly; encrypted off-server copy | Destination/account/region, keys, access, retention and successful restore evidence |
| Deletion/log/sync retention | Proposed recoverable deletion/log windows; bounded devices with rebase | Confirm policy before automatic production purge; document backup expiry and restore reconciliation |
| Accounts/domain/repository | Placeholders only | Deployment domain, private GitHub repository, verified SMTP identity, credentials configured securely |

Release gates:

- All confirmed functionality implemented and meaningful acceptance checks passed or an explicitly accepted limitation recorded; no hidden omission of medical scope.
- Authorization, account recovery, offline vault, upload/download and notification boundaries demonstrated with negative tests.
- No unauthorized data available through account switching, Owner administration, search/aggregates, conflicts, exports or sync.
- Encryption keys and backup/restore trust documented, encrypted off-server copy configured, and clean restore demonstrated.
- Production secrets, secure paths, dependency checks, safe deployment/rollback and operational alerts configured.
- Live medical data starts only after those gates; until then use synthetic fixtures and a mail sink.

## 20. Developer start instruction

> Build the Family Maintenance Tracker initial MVP from this specification. Preserve the confirmed PHP/MySQL/no-build-step constraints and all four modules, including the complete medical expansion. Start with setup, identity/authorization, and the two proof workflows in stage 2. Share a runnable increment and actual verification evidence at each stage. Use the documented conservative development defaults, record deviations, and do not invent hosting capabilities, clinical schedules, credentials, completed tests or production readiness. Do not remove approved scope to make the first increment appear complete.

## 21. Reference material

These primary references informed the preceding review. They support implementation guidance; they are not evidence that this application has been built, audited, deployed, or meets a legal/compliance certification. Review applicable current documentation when selecting actual library/host versions.

- [OWASP Authorization Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html)
- [OWASP HTML5 Security — browser storage](https://cheatsheetseries.owasp.org/cheatsheets/HTML5_Security_Cheat_Sheet.html)
- [OWASP File Upload Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html)
- [OWASP Multifactor Authentication Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multifactor_Authentication_Cheat_Sheet.html)
- [OWASP Cryptographic Storage Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Cryptographic_Storage_Cheat_Sheet.html)
- [OWASP Logging Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html)
- [Alpine CSP-compatible build](https://alpinejs.dev/advanced/csp)
- [WebKit storage policy and persistence](https://webkit.org/blog/14403/updates-to-storage-policy/)
- [RFC 5545 — iCalendar](https://www.rfc-editor.org/rfc/rfc5545.html)
- [RFC 5546 — scheduling updates and cancellations](https://www.rfc-editor.org/rfc/rfc5546.html)
- [PHP sodium sealed-box primitive](https://www.php.net/manual/en/function.sodium-crypto-box-seal.php)
- [Ontario licence plate renewal information](https://www.ontario.ca/page/licence-plate-renewals)
- [Ontario carbon monoxide safety guidance](https://www.ontario.ca/page/carbon-monoxide-safety)
- [AAHA canine vaccination guidance](https://www.aaha.org/resources/2022-aaha-canine-vaccination%20guidelines/)
