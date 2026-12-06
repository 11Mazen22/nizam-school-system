# Outstanding-work matrix — unified platform

**As of 2026-12-06 (session update).** This matrix is the execution view of the
master mandate. The authoritative requirement register remains
`docs/requirements-register.md` (262 rows: 253 verified complete, 9 blocked, 0
unverified, 0 not started) and its generated digest
`docs/implementation-status.md`. This file adds what the register does not
express: the state of the *delivery* items (release, Play, device acceptance)
and the work finished after the last release record.

Classification used below:

| Code | Meaning |
|---|---|
| **CV** | Complete and verified — evidence run in this tree or on the named deployment |
| **IV** | Implemented, verification incomplete (no device run, not deployed, or evidence predates a change) |
| **PI** | Partially implemented — a real piece of the requirement is missing |
| **NI** | Not implemented |
| **BX** | Blocked by external/institutional authority (not a software gap) |

---

## 1. Workstream matrix

| # | Mandate workstream | Status | Evidence | Remaining action |
|---|---|---|---|---|
| 1 | Cloud authority on Railway + PostgreSQL, RLS, schema contract | **CV** | staging `6eb366ae`; schema gate 11/11, parity 36/36; prod untouched | Production cutover is **BX** (§2.1) |
| 2 | PHP product application (controllers → services → repositories, portals) | **CV** | HTTP suite 2243/2243; route-integrity 7/7; architecture-contract 16/16; access-matrix 14/14 | — |
| 3 | Installable PWA, three offline levels, background sync, honest queued states | **CV** | `pwa-check` 23/23; `offline-check` 5/5; `sync-client-check` 26/26 after the sign-out cache fix (§3) | — |
| 4 | Server sync engine (devices, leases, outbox, conflicts, revalidation) | **CV** | migration 121–123; sync 26/26; gateway 28/28 (re-run this pass) | — |
| 5 | School-local edge gateway + split-DNS design | **IV** | `gateway-bridge.php` 28/28; `docs/gateway-architecture.md` | School LAN/DNS deployment is **BX** |
| 6 | Native Flutter app (Drift/Riverpod/GoRouter/Dio, keystore, workmanager, AR/EN) | **CV** | `dart analyze` clean; `flutter test` 67/67 (incl. 2 live) | Device run is **IV** (§2.2) |
| 7 | Flutter homework review workflow | **CV** | widget tests + `mobile-api` 69/69 | — |
| 8 | Flutter admissions workflow (queue, sheet, checklist, decisions, stage moves) | **CV** locally | 10/10 new widget/contract tests; 69/69 mobile API | Not deployed; staging deploy is **IV** |
| 9 | Flutter recovery-request review (verify, approve with one-time code, reject) | **CV** locally | same suites; independent-approver rule proved server-side | Not deployed; staging deploy is **IV** |
| 10 | Flutter finance (staff books, register, invoice, record payment; family balances) | **CV** locally | same suites; overpayment/settled/cancelled/period rules proved | Not deployed; staging deploy is **IV** |
| 11 | Identity and account lifecycle (activation, recovery, TOTP, recovery codes, security center) | **CV** | prior production releases `acac807`/`4fba6b8`; recovery-center 41/41; **e-mail reset pass 2026-12-06**: `tests/password-reset.php` 52/52, redesigned sign-in shell (AR/EN, RTL), Playwright screenshots, zero console errors | Mass provisioning is **BX** |
| 12 | Android release engineering | **PI** | debug APK rebuilt from this tree: 190,695,975 bytes, `SHA-256 b8cfb75f360f4f057686ba69aed81b13f75d3a198971f141aa30555292d72077`; no upload keystore in repo | Signed AAB is **BX** (upload key); debug APK is not a Play artifact |
| 13 | Google Play readiness (listing, Data Safety, review access) | **BX** | drafts `docs/mobile-release.md` §3–4 | Play account, keystore, Firebase, public privacy URL |
| 14 | Visual acceptance (web AR RTL / EN LTR; 390 px; PWA) | **CV** for the current tree | `tests/responsive-check.js` **120/120** (AR+EN × 1440/1280/1024/768/390/360 × 10 pages, 0 overflow, 0 console errors, 0 raw-key leaks); fresh dashboard screenshots in `docs/release/screenshots/web-2026-12-05/`; prior full set in `screenshots/final-2026-12-04/` | New mobile surfaces still need device-run screenshots (§2.2) |
| 15 | Device acceptance (real phone) | **IV** | none — no emulator installed, phone test user-held by instruction | User-held pass over sign-in, missions, homework, admissions, recovery, finance |
| 16 | Full regression matrix | **CV** for touched areas | §5 below: HTTP 2243/2243, mobile API 69/69, Flutter 67/67, gateway 28/28, backup 26/26, security 23/23, performance 29/29, architecture 16/16, route-integrity 7/7, access-matrix 14/14, recovery-center 41/41, bulk-provisioning 25/25, PWA 23/23, offline 5/5, sync 26/26, **password-reset 52/52, docs-consistency 26/26** | PG-only suites not runnable on this host (§5.1) |
| 17 | Staging RC gates | **CV** | 2026-12-06 e-mail/auth build: migration 125 applied at boot, schema gate **127 migrations / 73 required tables**, `/login`, `/forgot-password`, `/reset-password`, `/webhooks/resend` (503 unsigned) probed, sw `nizam-v1.8.3-authmail`; prior staging `4732774a` in `deployment-2026-12-06-unified.md` §8 | Redeploy after the honest "mail not configured" notice change; then activation when a valid Resend key exists |
| 18 | Production release | **CV** | 2026-12-06 e-mail/auth release (commit `8ff77d5`, build `e14e7aba…`): migration 125 applied, gate **127 / 73**, probes green on `/login`, `/forgot-password`, `/reset-password`, `/webhooks/resend` (503), sw `nizam-v1.8.3-authmail`; prior production `7fa8b23e` retained for rollback — `docs/release/deployment-2026-12-06-email-auth.md` | Mail delivery activation waits on valid Resend/Hostinger credentials |
| 19 | Production protection | **CV** | deploy executed only under the operator's explicit 2026-12-05/06 authorization; no provisioning, notification, secret change or Play action; no keystore or token committed | — |
| 20 | Documentation, release records, handover | **CV** | this file + `mobile-office-finance-2026-12-05.md`; `HANDOFF.md` updated | Keep the register generated file refreshed when rows change |
| 21 | Final 12-part report | **IV** | prior 25-deliverable handover `handover-2026-12-05-unified.md` | Reissue at cutover with the final evidence set |
| 22 | FCM push delivery | **NI** | endpoint designed, not wired | Firebase project (institutional) |
| 23 | Transactional e-mail (Resend): outbox, templates, retries, webhook | **IV** staging + production | migration 125 (MySQL+PG twins, manifest updated); `ResendMailer`, `EmailTemplates` (AR/EN), `EmailDispatcher` with installation-scoped idempotency + backoff; `ResendWebhookService` (Svix signature, replay window) covered by `tests/password-reset.php` 52/52; `bin/email-outbox.php` drainer started from the entrypoint every 120 s. `notify.hadaba.online` verified (DKIM, SPF TXT+MX, `rsend` CNAME); webhooks registered on both environments; test messages `delivered`; signed webhook 200, unsigned 401 | Rotate keys/secrets through Railway variables when needed |
| 24 | Self-service password reset (e-mail link) + unified recovery entry | **IV** staging + production | new `/forgot-password`, `/reset-password`, digest-only 30-min single-use tokens, per-IP + per-account throttles, epoch bump, confirmation mail; enumeration-resistant generic response. Live staging acceptance: request → link → reset → sign-in with new password, old password refused, spent link invalid, `session_epoch` 0→1, reset + confirmation mails `sent`; disposable member removed | — |
| 25 | Sign-in surface redesign (Arabic-first) | **IV** deployed | shared `views/auth/partials/shell.php` + `auth.css` (paper/emerald/frosted card), external `auth.js` (CSP-safe), password reveal, submit lock, AR/EN screenshots at 1440 px and 390 px; RTL arrow flip fixed | — |
| 26 | Canonical domain `hadaba.online` | **IV** production | apex ALIAS to the Railway edge + `_railway-verify` TXT added through Hostinger DNS (previous A record backed up first); certificate `CN=hadaba.online` valid; `/healthz`, `/readyz`, `/login`, `/forgot-password` 200 over HTTPS; `APP_PUBLIC_URL` points at the canonical host | `www.hadaba.online` has no certificate: Railway plan allows one custom domain per service — upgrade plan or add a `www` forwarder |

---

## 2. Blocked items and why

### 2.1 Production cutover — BX

Needs written authorization and a verified pre-deploy backup
(`SCHEDULED_BACKUP_TOKEN` is not on this machine). Until then production stays
on `e7465283` with the identity/recovery releases; no production data,
provisioning, notifications or secrets were touched.

### 2.2 Physical-device acceptance — IV

The mandate requires honest evidence. No emulator was installed and the phone
test is user-held. Widget tests prove behaviour, not hardware rendering,
keyboard/IME, RTL layout on a real screen, or background sync on a real OEM
build. Device-verified will be claimed only after the user runs the built APK.

### 2.3 Play submission — BX

No Play Console account, no upload keystore, no Firebase project, no public
privacy-policy URL. The debug-signed APK is **not** a Play artifact and must
never be uploaded as one.

### 2.4 Institutional data items — BX

- Mass provisioning authorization, identifier policy and code hand-over channel
  (1318 learners, 37 teachers; 0 guardian identity records).
- Official placement for the 16 unplaced learners.
- School LAN/DNS for the gateway.
- RPO/RTO agreement with the school.

---

## 3. Completed in this session (since `3d8ad27`)

- Backend: 12 bearer-auth mobile routes for admissions, recovery queue and
  finance, with module gates, permission checks and exact error codes.
- Flutter: admissions queue/sheet, recovery queue with one-time-code approval,
  finance overview/register/invoice with payment recording, workspace
  shortcuts, router wiring, error mapping.
- Localization: ~114 new AR/EN strings with placeholders; generated getters
  build cleanly.
- Tests: `test/office_finance_test.dart` (10) added; full suite **67/67**;
  mobile API **69/69**; analyzer clean.
- PWA privacy fix: `/sync/pull`, `/sync/status` and `/api/v1/sync/pull` are
  now network-only in `public/sw.js` (cache version `nizam-v1.8.1-localdata`;
  PR #21 extends the same rule to every `/api/` GET, bell poll included, as
  `nizam-v1.8.2-localdata`).
  They answer with the signed-in member's own change stream; a cached copy
  could survive sign-out by a few milliseconds. The `/sync/workspace` page
  stays cacheable because it is a real offline surface. This closed the last
  offline-acceptance failure (`remaining=/sync/pull`).
- Activity feed: 15 account/recovery action types were rendered as raw keys
  (`account.recovery_codes_generated`, `recovery.request_rejected`, …); they
  now have AR/EN labels in `lang/ar.php` and `lang/en.php`. The responsive
  sweep that caught this is now 120/120 with no raw-key leaks.
- Android: debug APK rebuilt from this tree (hash in §1 row 12).

Detailed record: `docs/release/mobile-office-finance-2026-12-05.md`.

---

## 4. Ordered next actions

1. **User-held device pass** on the rebuilt APK (`b8cfb75f…`); report rendering,
   RTL, input and offline behaviour. (IV → CV)
2. **Operator approval** to push the branch, run CI, and redeploy staging.
   Then re-probe the new endpoints on staging. (PI → CV)
3. **Capture screenshots** of the new mobile surfaces in AR and EN after the
   device run. (IV)
4. **After authorization:** backup → deploy → probe → merge branch via reviewed
   PR so CI runs; only then consider Play submission.

---

## 5. Regression evidence (this pass, 2026-12-05)

Run on this host unless marked otherwise, sequenced so no two DB-writing
suites overlap. An early HTTP attempt overlapped other suites and saw
transient 500s on login; the final idle run recorded below passed 2243/2243
after the activity-label change.

| Suite | Result | Notes |
|---|---|---|
| `tests/http/run.php` | **2243 / 2243** | real request pipeline on a throwaway MySQL DB |
| `tests/mobile-api.php` | **69 / 69** | bearer device API incl. the 12 office/finance routes |
| `tests/architecture-contract.php` | **16 / 16** | |
| `tests/route-integrity.php` | **7 / 7** | |
| `tests/access-matrix.php` | **14 / 14** | |
| `tests/gateway-bridge.php` | **28 / 28** | |
| `tests/backup-archive.php` | **26 / 26** | byte-identical restore; run idle (source must not change mid-drill) |
| `tests/security-sweep.php` | **23 / 23** | |
| `tests/performance-trend.php` | **29 / 29** | |
| `tests/recovery-center.php` | **41 / 41** | |
| `tests/bulk-provisioning.php` | **25 / 25** | |
| `tests/docs-consistency.php` | **26 / 26** | generated inventories refreshed from the live tree/database |
| `tests/i18n-parity.php` | **5 / 5** | after adding 15 activity labels |
| `tests/responsive-check.js` | **120 / 120** | AR+EN × 6 widths × 10 pages; 0 overflow, 0 console errors, 0 raw-key leaks |
| `tests/pwa-check.js` | **23 / 23** | SW `nizam-v1.8.2-localdata` |
| `tests/offline-check.js` | **5 / 5** | real session; sign-out leaves 0 private entries (was 4/5 on v1.8.1: `remaining=/notifications/api`) |
| `tests/sync-client-check.js` | **26 / 26** | pull/search/queue/accept/conflict/lease/sign-out |
| Flutter `dart analyze lib test` | **clean** | |
| Flutter `flutter test` | **67 / 67** | includes 2 live-server contract tests |

### 5.1 Not runnable on this host

`tests/schema-gate.php` and `tests/schema-parity.php` need a disposable
PostgreSQL on port 55432. No PostgreSQL is installed here and the Docker
daemon is unavailable, so they were not re-run in this pass. Their last
recorded evidence is the staging deployment `6eb366ae` (schema gate 11/11,
parity 36/36) in `release-2026-12-05-unified.md`. This is an environment
limit, not a changed result; the suites must run on CI or a PG host before
the cutover gate.

### 5.2 E-mail reset and sign-in pass (2026-12-06)

| Suite | Result | Notes |
|---|---|---|
| `tests/password-reset.php` | **52 / 52** | fresh DB with migration 125; request/inspect/reset, throttles, expiry, revocation, outbox retry + backoff, idempotency, Svix signature/replay, bounce handling, template escaping/RTL |
| `tests/docs-consistency.php` | **26 / 26** | inventories regenerated (106 controllers, 200 base tables, 74 sidebar destinations); HANDOFF figures aligned |
| `tests/architecture-contract.php` | **16 / 16** | controller count updated to 106 after `PasswordResetController` and `ResendWebhookController` |
| PHP lint (all changed files) | **clean** | controllers, services, views, CLI worker |
| Playwright acceptance | **passed** | `/forgot-password` → generic notice; link extracted from outbox; `/reset-password` → new password; sign-in with new password reaches `/dashboard`, old password refused; AR/EN screenshots, 0 console errors, RTL arrow flip verified |

The live PostgreSQL schema gate is not runnable on this host (no server, no
Docker); it runs in `packaging-online/entrypoint.sh` and passed on both
deployments — `127 migrations, 73 required tables, 8 seed files`.

### 5.3 E-mail activation and canonical domain (2026-12-06, later pass)

| Check | Result |
|---|---|
| Resend `notify.hadaba.online` | **verified** (DKIM, SPF TXT+MX on `send.notify`, CNAME `rsend.notify`) after Hostinger API writes with `overwrite: false` |
| Railway variables | `RESEND_API_KEY`, `RESEND_FROM_EMAIL`, `RESEND_WEBHOOK_SECRET`, `APP_PUBLIC_URL` set on staging and production (secrets via stdin) |
| Webhooks | registered for delivered/bounced/complained/failed/delivery_delayed on both hosts; signed 200 `{"status":"recorded"}`, unsigned 401 |
| Drainer | `E-mail outbox drainer started (every 120s).` in both boot logs |
| Test delivery | staging provider id `01a249b4-…`, production `01a249b5-…`, both `delivered` |
| Canonical host | `CN=hadaba.online` certificate valid; `/healthz`, `/readyz`, `/login`, `/forgot-password` 200 |
| Live reset acceptance (staging) | request → link → reset → sign-in → `/dashboard`; old password refused; spent link invalid; reset + confirmation mails `sent`; disposable member removed |
| Regression for the fix | `tests/password-reset.php` **52 / 52** after scoping idempotency keys |

Defect fixed during activation: Resend deduplicates on `Idempotency-Key` alone,
so staging and production outbox `#1` collided. Keys are now derived from
`publicUrl|id` (commit `4fe9ed8`), verified by distinct provider ids.
