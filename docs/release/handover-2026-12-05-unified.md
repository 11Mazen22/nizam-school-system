# Consolidated handover — unified offline platform (2026-12-05)

**Classification: B.** The software is complete and verified on staging; it is
not on production, so "production-deployed" is claimed only for the earlier
2026-12-04 releases. The external gates (written cutover authorization, the
production backup token, Play credentials, Firebase, SMTP, school DNS) are
institutional and none closed in this pass.

This document answers the master mandate's 25 mandatory deliverables in order.
Every row states where its evidence was produced. Status words are the
mandate's own: *implemented, tested, browser-verified, device-verified,
offline-verified, production-deployed, ready for Play submission, submitted to
Play, published on Play, awaiting institutional approval*.

Release record for this cut: `docs/release/release-2026-12-05-unified.md`.
Production history: `docs/release/release-2026-12-04-recovery.md` and
`docs/release/identity-recovery-2026-12-04.md`.

---

## 1. Complete platform architecture

**Status: implemented, tested, staging-deployed.** One PHP application
(controllers → services → repositories), one PostgreSQL schema with
row-level security, an installable PWA with IndexedDB local data, a native
Flutter app, and a school-local gateway that runs the same code against a
local database and relays through the cloud API.

- Architecture and measured inventory: `docs/developer_guide.md` (regenerated
  by `tests/docs-consistency.php`).
- Gateway design and DNS: `docs/gateway-architecture.md`.
- Enforced structure: `tests/architecture-contract.php` (no request access in
  views/services, prepared statements everywhere, route integrity).

## 2. Current Railway deployment and source commit

| Environment | Deployment | Commit | Status |
|---|---|---|---|
| Staging | **`6eb366ae-f06f-450f-9350-6d46f4536d83`** | `b66b39b` (branch `nizam/unified-platform-20261205`) | SUCCESS 2026-12-05 09:36 |
| Production | **`e7465283-4116-4cec-8498-27651d1953a6`** | merge `acac807` (master) | unchanged |

Staging URL `https://nizam-staging-staging.up.railway.app`; production
`https://nizam-school-system-production-ce930327.up.railway.app`.

The unified branch is **local only**: not pushed, no PR, no CI run for it.
This is deliberate — pushing and deploying are shared-state actions that need
the same authorization the cutover package describes. A failed earlier staging
attempt (`205f0ec2`, schema gate refused unlisted migrations 121/122) is
recorded, not hidden.

## 3. Database and migration report

| Item | Value |
|---|---|
| PostgreSQL migrations on disk | 125 |
| Applied on staging | 125 (124 already + `123_sync_gateway_state_rls.sql` applied once) |
| Schema contract | **125 migrations, 71 required tables, 8 seeds**, grading bands present |
| MySQL twin inventory | 117 files; 121/122 have twins, 123 is PostgreSQL-only (RLS has no MySQL equivalent, documented in `tests/schema-parity.php`) |
| New tables | `sync_devices`, `sync_changes`, `sync_operations` (121), `sync_gateway_state` (122), all with RLS + `nizam_app` grants |
| Data safety | additive only; no historical migration re-run or reordered |

Evidence: startup log of `6eb366ae`; `tests/schema-gate.php` **11/11**;
`tests/schema-parity.php` **36/36**.

## 4. Authentication acceptance report

**Status: tested, browser-verified, staging-verified.** Sign-in, activation,
recovery codes, TOTP, session epochs, device tokens and logout were exercised
in this tree:

- `tests/http/run.php` **2243/2243** — session regeneration, CSRF rejection,
  permission denial, module gate, logout.
- `mobile/test/integration_server_test.dart` **2/2** live — login → me →
  workspace → notifications → security → devices → sync → logout, and the
  revoked token returns 401.
- Staging anonymous probes: `/api/v1/auth/login` `{}` → 401 generic,
  `/api/v1/me`, `/api/v1/sync/pull`, `/api/v1/sync/push` → 401.
- Wrong credentials produce the generic `invalid` answer, never a disclosure.

## 5. Account coverage and onboarding report

**Status: implemented; awaiting institutional approval to execute.**
Authoritative records: 1318 learners, 37 teachers, **0 guardian records**; 16
learners have no school-confirmed placement and stay visibly unassigned
(C12 retired). Administrators provision in batches of ≤100 with one single-use
activation code per person (`tests/bulk-provisioning.php` 25/25); no password
is ever set by an administrator. Mass provisioning has **not** been run on
production in this pass — it needs the school's identifier policy and a
code hand-over channel.

## 6. Permission matrix

**Status: implemented, tested, production-deployed (prior releases).**
20 roles / 137 permissions / 41 permission modules; every route passes the
middleware chain and module gate. Sync and mobile leases carry a snapshot of
roles/permissions/operations, and a stale or expired lease refuses privileged
offline work (`not_permitted`, `lease_expired` — proved in
`tests/sync-client-check.js` checks 21–22). Client-side permissions are never
trusted: every pushed operation is re-validated against the live account.
Matrices: `docs/access-matrix.md`, `docs/product/role-permission-matrix.md`.

## 7. Complete recovery report

**Status: implemented, tested, production-deployed (prior releases).**
Four paths, none dependent on SMTP: single-use activation/recovery codes
(`/activate`), printed Recovery Cards (`/recover`), a one-time administrator
token (`bin/recover-admin.php` → `/setup/recover-admin`), and TOTP plus eight
member-held recovery codes (`/security`, `/login/mfa`) after migration 120.
All secrets are stored as SHA-256 digests; redemption raises `session_epoch`.
Evidence: `tests/http/run.php`, `tests/recovery-center.php`,
`docs/release/identity-recovery-2026-12-04.md`.

## 8. Portal-by-portal functional report

**Status: implemented, tested, production-deployed (prior releases).**
Administrator, teacher, learner, guardian, staff, executive and finance
portals are covered by the HTTP suite's route and denial assertions and by the
generated role guides (`docs/role-guides.md`, checked for drift by CI). The
mobile app adds role-resolved workspaces (student/teacher/guardian/staff) on
top of the same server judgments. Guardian portal is live but has **no
guardian identity records** to display, which is a data gap, not a software
gap.

## 9. Website browser acceptance screenshots

**Status: browser-verified for the 2026-12-04 releases; not re-captured for
this cut.** 42 screenshots at 1440/1024/390 px in Arabic RTL and English LTR
are in `screenshots/final-2026-12-04/`; identity journeys in
`screenshots/identity-2026-12-04/`. This cut's browser evidence is the
automated PWA/offline/sync harnesses (items 10–13); no new visual set was
captured because no visual surface changed in this cut.

## 10. PWA installation and offline report

**Status: implemented, tested, browser-verified, offline-verified,
staging-deployed.**

- Manifest, icons, `sw.js` and `offline.html` return 200 on staging.
- `tests/pwa-check.js` **23/23**: installability, queued form submissions,
  background sync drained with all authenticated tabs closed (CDP
  `dispatchSyncEvent` on an inert probe page), honest "saved locally" copy.
- `tests/offline-check.js` **5/5**: app shell from cache, visited page
  readable offline, uncached page falls back to the offline document,
  sign-out purges the previous user's dynamic cache (6 private pages → 0).
- The three honest offline levels (read cache; queued writes pending server
  acceptance; full LAN gateway) are labelled as such in the UI.

## 11. Offline synchronization architecture

**Status: implemented, tested, staging-deployed.** Server: migration 121 adds
a capture trigger on thirteen tables, a minimized payload (roster fields such
as national ID, phone, DOB, address stripped), device registration with
SHA-256 token digests, leases carrying roles/permissions/operations, and an
idempotent `sync_operations` ledger with `pending_review`/`accepted`/
`rejected`/`conflicted` states. Client: IndexedDB mirror + outbox in the PWA;
Drift/SQLite + outbox in Flutter; both queue honestly and never show a queued
write as confirmed. `tests/sync-client-check.js` **26/26** proves pull of 1318
students, sequence advance, minimal payloads, offline queueing, acceptance
after reconnect, conflict handling and sign-out wipe.

## 12. Edge gateway deployment and DNS instructions

**Status: implemented, tested; awaiting institutional approval (school DNS
and LAN deployment).** `docs/gateway-architecture.md` documents the split-DNS
model (public A/CNAME → Railway; school resolver override → local gateway),
local TLS, and the relay protocol; migration 122 adds the gateway state;
`tests/gateway-bridge.php` **28/28** proves cloud-authoritative verdicts, relay
of accepted/rejected/conflicted operations, resolution propagation, epoch
invalidation and cursor agreement. No school network was touched.

## 13. Conflict-resolution report

**Status: implemented, tested, offline-verified, staging-deployed.** A duplicate
offline attendance write returns `conflicted` with the server row; the admin
workspace offers accept-local / keep-server / discard, and
`tests/sync-client-check.js` proves the resolution closes the conflict and
rewrites the server record. Gateway operations follow the cloud verdict
(`tests/gateway-bridge.php`). Conflicts surface as local notifications; no
conflict is auto-merged into official data.

## 14. Native Android architecture

**Status: implemented, tested.** Flutter/Dart only (no WebView, no duplicated
backend): feature-first MVVM, Riverpod, GoRouter, Dio, Drift/SQLite replicated
entities, secure storage on the Android Keystore, workmanager 15-minute
headless sync, local notifications, AR/EN, role-aware workspaces resolved
after auth. Layout and commands: `mobile/README.md`.

## 15. Android build and device test report

**Status: tested (unit/widget + live contract); built; NOT device-verified.**
`flutter analyze lib test` clean; `flutter test` **47/47** plus 2 live-server
contract tests. Debug APK built for a physical phone:
`mobile/build/app/outputs/flutter-apk/app-debug.apk`, 164,830,112 bytes,
SHA-256 `b064918449f1c0c7911ccfd3ff4d1c26f89f0bd15f47e9143f929ec3d8e1c12`.
The dev server was made reachable on the LAN (`0.0.0.0:8093`, host
`192.168.1.7`) so the school can point Settings at it. **No device run was
performed here** — by instruction the phone test is user-held, and no emulator
was installed. Device-verified is not claimed.

## 16. Signed AAB artifact and SHA-256

**Status: blocked — awaiting institutional approval (upload keystore and Play
account).** `android/key.properties` and the `.jks` are intentionally absent
from the repo and history. Only the debug APK exists (hash above); a release
AAB must be signed with the institution's upload key and never built with the
debug fallback for upload.

## 17. Google Play listing package

**Status: draft — ready for Play submission after credentials.** Bilingual
listing draft (name, short/full description, category, content rating,
privacy-policy requirement) is in `docs/mobile-release.md` §3. Store graphics
and phone screenshots must be captured from the real device run in item 15;
they are not fabricated here.

## 18. Privacy and Data Safety package

**Status: draft — awaiting institutional approval (public privacy policy
URL).** The Data Safety answers are derived from implemented code
(`docs/mobile-release.md` §4, backed by `docs/privacy-pdpl-mapping.md`): no
third-party sharing, no analytics/ads SDKs, HTTPS-only release traffic,
Keystore-backed credentials, server tokens as digests, sign-out wipes local
data, deletion via school admin, permissions limited to INTERNET,
ACCESS_NETWORK_STATE and POST_NOTIFICATIONS.

## 19. Play Console testing and submission status

**Status: not submitted.** No Play Console account, no upload, no internal
testing track, no review. Nothing in this repository may be described as
submitted or published.

## 20. Security report

**Status: tested.** `tests/security-sweep.php` **23/23** (one-way password
storage, wrong password never verifies); ASVS review in
`docs/security-asvs-review.md`; RLS with `nizam_app` least privilege on all
sync tables; CSP/HSTS/nosniff/SAMEORIGIN/no-store headers verified on prior
releases; CSRF and session regeneration covered by the HTTP suite; offline
writes never bypass live permission and lease checks.

## 21. CI evidence

**Status: local suites green; no CI run for this branch.** GitHub Actions
(`.github/workflows/ci.yml`) runs PHP 8.2/8.3, PostgreSQL parity and the
production container build, but only for pushed branches. This branch was not
pushed, so the evidence is the local matrix in
`docs/release/release-2026-12-05-unified.md`. Prior merged releases have CI
runs recorded in their release docs. Pushing the branch is an operator action
that also triggers CI; it was not taken unilaterally.

## 22. Backup and restoration evidence

**Status: tested; production backup procedure unchanged.** `tests/backup-archive.php`
**26/26** proves archive creation and byte-identical restore of database and
attachments; `.github/workflows/scheduled-backup.yml` drives scheduled
production backups; the production cutover practice is
`POST /backups/scheduled` with `SCHEDULED_BACKUP_TOKEN` before any deploy.
That token is not on this machine, so no production deploy was attempted.

## 23. Performance and reliability report

**Status: tested.** The duplicate-person report was O(n²) and blocked the
dashboard for over a minute; it is now identifier-bucketed (O(n)) with proved
parity (synthetic 1440 rows → 381 identical groups; real data 0 groups) and
runs in 0.02–0.03 s instead of ~11 s. `tests/performance-trend.php` **29/29**;
staging `/healthz` and `/readyz` answer 200; startup is gated by migration
runner + schema contract so a bad schema never serves traffic. Known limits:
`php -S` dev server is single-threaded; background sync is 15-minute
periodic; FCM is prepared but not wired (no Firebase project).

## 24. Remaining institutional decisions

1. **Written cutover authorization** for production (cutover package
   `docs/production-cutover-package.md`; decisions D-004, D-010, D-018).
2. **`SCHEDULED_BACKUP_TOKEN`** (or an approved backup procedure) so production
   can be deployed after a verified backup.
3. **Mass provisioning authorization** plus an identifier policy and a
   code hand-over channel (1318 learners, 37 teachers; 0 guardians).
4. **The 16 unplaced learners'** official section/placement.
5. **Play account, upload keystore, Firebase project** for the Android release
   (FCM endpoint is designed, not implemented).
6. **SMTP** for outbound mail (all recovery paths are SMTP-free).
7. **School DNS/LAN** for the gateway's split-horizon deployment.
8. **Privacy policy URL** on the school domain for the Play Data Safety form.

## 25. Final release recommendation

**Deploy staging to production after items 1–2 close, then merge the branch.**

The unified platform is implemented and every independently runnable check is
green: HTTP 2243/2243, schema gate 11/11, parity 36/36, gateway 28/28, backup
26/26, security 23/23, performance 29/29, PWA 23/23, offline 5/5, sync 26/26,
Flutter 47/47 + 2 live. Staging deployment `6eb366ae` passed the schema
contract after the gate correctly refused two incomplete cuts, and answers
all probes. Recommendation: approve the production cutover (backup first),
merge `nizam/unified-platform-20261205` through a reviewed PR so CI runs on
it, then treat Play submission as the next milestone once the upload key and
Play account exist. Class **B** remains until the institutional items in
§24 close.

---

## Requirements-to-evidence matrix

| Mandate phase | Deliverable | Evidence (run in this tree) | Status |
|---|---|---|---|
| 1 | Baseline survey | `docs/developer_guide.md`, route integrity | verified |
| 5a | Installable PWA foundation | `tests/pwa-check.js` 23/23 | browser-verified |
| 5b | Server sync engine (devices, leases, pull/push) | `tests/sync-client-check.js` 26/26, HTTP suite | tested |
| 5c | PWA local data + offline UX | `tests/offline-check.js` 5/5, `tests/pwa-check.js` | offline-verified |
| 6 | Edge gateway + canonical domain routing | `tests/gateway-bridge.php` 28/28, `docs/gateway-architecture.md` | tested; awaiting school DNS |
| 7 | Native Android app | `flutter test` 47/47 + 2 live; APK built | tested; device test user-held |
| 8 | Google Play readiness | `docs/mobile-release.md` drafts | blocked: keystore, Play account, Firebase |
| 10 | Full test matrix | suites in `release-2026-12-05-unified.md` | tested |
| 11 | Staging release | deployment `6eb366ae` SUCCESS, 10/10 probes | production-deployed: staging only |
| 11 | Production release | — | awaiting institutional approval |
| 12 | Handover | this document | delivered |
