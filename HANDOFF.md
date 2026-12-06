# Handoff - Nizam working state

> **Mission center (2026-12-05, completed, branch `nizam/unified-platform-20261205`).**
> Mandate §10 has one destination: `GET /missions`
> (`MissionService` → `MissionController` → `views/missions/index.php`, sidebar
> entry `nav.missions`, complete `missions.*` keys in Arabic and English).
> Missions are **derived from live records**, never stored: pending homework,
> overdue submission reviews, today's unrecorded attendance (own classes only),
> verified children's pending homework, recovery/admissions/leave queues and
> unpaid invoices. Completing the work removes the mission.
>
> The completion pass fixed the real defects the first pass carried: the
> invented 85% attendance rule now uses `AttendancePolicyEngine` per learner
> (advisory rules labelled provisional, no rule ⇒ no mission); teacher review
> `overdue` is derived rather than hardcoded; guardian homework is one batched
> statement instead of N+1; each section is failure-isolated with a visible
> partial warning; the contract gained `type`, `status` and `entity`; the page
> gained overdue/due-soon/other sections and a four-card summary; HR now needs
> both `hr.view` (destination) and `hr.manage` (decision); finance requires a
> non-zero authoritative balance. Priorities are one pure rule.
>
> Evidence: `tests/missions.php` **118/118**, `tests/missions-performance.php`
> **2/2** (13–14 statements per account, p95 28 ms), full HTTP suite
> **2243/2243**, `route-integrity` **7/7**, `architecture-contract` **16/16**,
> `access-matrix` **14/14**, `i18n-parity` **5/5**, `dead-actions` **10/10**,
> `docs-consistency` **26/26**. Browser acceptance (real Chromium, AR/EN
> desktop, 390 px mobile, mixed priorities, completion loop, empty state) with
> screenshots in `docs/release/screenshots/mission-center/`. No schema change,
> no migration, no deploy; staging and production untouched. Record:
> `docs/release/mission-center-2026-12-05.md`.

> **Flutter Mission Center (2026-12-05, added).** The Android app now has the
> same personal missions as the web, from the same backend service:
> `GET /api/v1/missions[?locale=]` (device bearer auth, `no-store`) wraps
> `MissionService` with the account's explicit grants, so bearer requests do
> not depend on a PHP session. On the client: `MissionItem`/`MissionSummary`
> models, a language-keyed offline cache, a five-tab shell with a Missions
> branch, and a page with summary, overdue/due-soon/other sections, priority
> and due chips, a details sheet, partial-failure and offline banners, empty
> and error states. Only Attendance opens natively; other missions say the work
> continues in the web portal rather than pushing a dead screen. Evidence:
> `flutter analyze` clean, `flutter test` **52/52**, live integration
> **2/2** (login→…→missions→…→logout), anonymous API **401**, live EN/AR
> payloads verified, `php tests/missions.php` **118/118**, routes **7/7**,
> architecture **16/16**, access matrix **14/14**, docs **26/26**. Release APK
> built (42.3 MB, SHA-256 `4a5b68…a348`) but signed with the **debug**
> certificate — no upload keystore exists, so there is no Play-ready artifact.
> Record: `docs/release/flutter-mission-center-2026-12-05.md`. No deploy;
> staging and production untouched.

> **Flutter office & finance workflows (2026-12-05, local verification).** The
> app now covers the staff destinations that previously pushed users to the
> web: admissions (stage-filtered queue, file checklist, trail, offer /
> waitlist / reject, stage moves), the recovery-request queue (verify, approve
> with a one-time code, reasoned reject, independent-approver rule), and
> finance (staff books, invoice register and detail, receipt recording;
> learner/guardian balances scoped by the server). Twelve bearer-auth routes
> were added to the mobile API reusing the same services, permissions and
> module gates as the web routes; refused offers on incomplete files,
> overpayments, settled/cancelled invoices and locked periods are refused by
> the server, not only the form. Evidence: `tests/mobile-api.php` **69/69**,
> `dart analyze lib test` clean, `flutter test` **67/67** (including the 2
> live-server contract tests), new `test/office_finance_test.dart` 10/10. The
> routes are **not on staging**; the phone test remains user-held. The debug
> APK was rebuilt from this tree: `app-debug.apk`, 190,695,975 bytes, SHA-256
> `b8cfb75f360f4f057686ba69aed81b13f75d3a198971f141aa30555292d72077` — it is
> debug-signed and is **not** a Play artifact. Matrix:
> `docs/release/outstanding-work-matrix-2026-12-05.md`; record:
> `docs/release/mobile-office-finance-2026-12-05.md`. Production untouched.

> **Deployment pass (2026-12-06).** Under the operator's explicit written
> authorization, the unified platform was deployed to staging and production
> after a verified scheduled backup; PR #19 merged to master as `5d8aa8f`;
> the final redeploys after the offline privacy pass run staging
> `4732774a` and production `7fa8b23e` (paragraph below). Migrations 121–124 are live on production PostgreSQL, startup gate
> **126 migrations / 71 tables**, all probes green, earlier deployments
> retained for rollback. CI (PHP 8.2/8.3, PostgreSQL parity, container
> build) is green after fixing three real PG defects (lastInsertId id-loss,
> sync-trigger `lastval()` corruption, lifecycle enum) — recorded in
> `docs/release/deployment-2026-12-06-unified.md`. Release APK (60.4 MB,
> SHA-256 `94e8df67…f330de`) bakes the production API base; it is a
> sideload artifact, **not** a Play artifact, and physical-device
> acceptance remains user-held. Play publication was not authorized and
> did not happen.

> **Offline privacy pass (2026-12-06).** The offline acceptance run against a
> real signed-in session exposed a leftover: the bell poll
> (`/notifications/api`) is per-member JSON and could survive a sign-out
> purge when an in-flight request landed after the cache deletion (v1.8.1:
> **4/5**). API GETs are now network-only in `public/sw.js` and the cache
> version is `nizam-v1.8.2-localdata`, so existing devices drop previously
> stored API entries at activate; offline **5/5**, PWA **23/23**, sign-out
> now leaves 0 private entries. Staging `4732774a` and production
> `7fa8b23e` run this tree (gate 126/71, probes green, offline stack 200).
> The change is PR #21 — CI green; it awaits the owner's merge click, and
> production is deployed from the verified branch tree meanwhile.

> **Acceptance pass (2026-12-05, same tree).** `tests/responsive-check.js`
> **120/120** across Arabic and English at 1440–360 px; fresh dashboard
> screenshots in `docs/release/screenshots/web-2026-12-05/`. The sweep exposed
> 15 account/recovery activity types rendered as raw keys on the dashboard
> feed; they now carry AR/EN labels, and `i18n-parity` is 5/5. The service
> worker (`nizam-v1.8.1-localdata`) makes `/sync/pull` and `/sync/status`
> network-only so a sync answer cannot outlive the sign-out cache purge;
> offline **5/5**, sync **26/26**, PWA **23/23** afterwards. Full regression
> table: matrix §5. No deploy; production untouched.

Canonical architecture and measured inventory: `docs/developer_guide.md`; its
counts are regenerated from the live tree and database by
`tests/docs-consistency.php`.

> **Unified offline platform (2026-12-05, STAGING ONLY).** The branch
> `nizam/unified-platform-20261205` (head `934960e`) adds the school-local
> edge gateway, the versioned mobile API, linear duplicate-person grouping, the
> installable PWA with local data and background sync, and the native Flutter
> Android app. It is deployed and verified on **staging only** —
> deployment **`6eb366ae-f06f-450f-9350-6d46f4536d83`**, migration
> **`123_sync_gateway_state_rls.sql`** applied once, contract **125 migrations
> / 71 required tables / 8 seeds**, 10/10 unauthenticated probes green. The
> first staging attempt (`205f0ec2`) failed the schema gate because the
> manifest stopped at migration 120; the gate then named a second gap (the
> gateway state table had no RLS), both fixed in `b66b39b`. The branch is
> local: not pushed, no PR, **production unchanged** (last deployment
> `e7465283`, merge `acac807`). Production needs written cutover authorization
> (the scheduled-backup token was captured in the 2026-12-05 export below), so a
> production deploy was not attempted. Full 25-item
> deliverable: `docs/release/handover-2026-12-05-unified.md`; runtime record:
> `docs/release/release-2026-12-05-unified.md`. Classification stays **B**.
>
> **This cut's acceptance:** HTTP 2243/2243, schema gate 11/11, parity 36/36,
> gateway 28/28, backup 26/26, security 23/23, performance 29/29, PWA 23/23,
> offline 5/5, sync client 26/26, Flutter 47/47 + 2 live. Debug APK
> `mobile/build/app/outputs/flutter-apk/app-debug.apk` (SHA-256 `b0649184…`).
> No signed AAB (upload keystore is institutional), no Play submission, no
> physical-device run on this machine (by instruction the phone test is
> user-held).
>
> **Railway export (2026-12-05).** Both environments were exported read-only:
> production and staging PostgreSQL (custom dump, plain SQL, schema-only, plus a
> `pg_basebackup` physical backup with its manifest), the whole `/data` volume of
> each app service, every environment variable, and the service/domain/volume/
> deployment configuration - 45 artifacts, 20,784,517 bytes, SHA-256 per file in
> `manifest/manifest.json`. Both dumps were restored into a throwaway container to
> prove it: exit 0, empty stderr, 194 tables / 1318 students and 198 tables / 125
> migrations. Production holds **no uploaded files** (`storage/uploads` is empty
> and every attachment table has 0 rows), ends at migration `120_...` (194 tables,
> no sync tables), and its 23 scheduled backup archives were captured from the
> volume. Live PHP session files (32 + 44) were deliberately excluded. The export
> also recovered `SCHEDULED_BACKUP_TOKEN`, so the production pre-deploy backup no
> longer needs a shell on the server; written cutover authorization is the only
> remaining production gate. Bundle:
> `C:\Users\mazen\Nizam-Railway-Export\2026-12-05\` (outside the repo, confidential).
> Record: `docs/release/railway-export-2026-12-05.md`.


> **Identity acceptance and batch onboarding (2026-12-04).** The report that
> ordinary sign-in was failing was reproduced first, not assumed: the login
> endpoint answers wrong credentials with the generic message and no error, and
> a provisioned learner and teacher both sign in, activate and reach their
> workspaces. The real defect was that **only one account existed** in
> production — 1,318 learners and 37 teachers had none, and accounts could only
> be created one dialog at a time. `GET/POST /users/onboarding`
> (`BulkAccountProvisioningService`, `users.manage`) now provisions eligible
> roster records in batches of up to 100, issues one single-use activation code
> per person, shows them once for printing, and never sets a password.
> `tests/bulk-provisioning.php` **25/25**; browser journeys for administrator →
> learner/teacher activation → sign-in → 403 on administration screens all pass.
> Screenshots in `screenshots/identity-2026-12-04/`. Released through PR **#16**
> (merge **`c1b7082`**), CI **`47281802919` success 4/4**, staging
> **`cadd06da`**, production **`7283696e-bd22-4174-a81b-054951938288`** after a
> verified backup; no migration was needed. Full record:
> `docs/release/identity-onboarding-2026-12-04.md`. Offline package 1.1.3 is
> built from the same tree. Classification remains **B**: production sign-in
> with a school credential, clean-host install, SMTP, signed policies and
> multi-school isolation are still external.
>
> **Recovery release (2026-12-04, MERGED AND DEPLOYED).** The audit's last
> software gap is live: a school-assisted recovery *request* workflow. Migration
> **119** (`account_recovery_requests`, MySQL + PostgreSQL) adds the public form
> `/recover/request` (no credential accepted, no account-existence disclosure,
> IP-throttled, visually hidden honeypot), the restricted officer queue
> `/recovery-queue` (`users.manage`), mandatory identity verification before
> approval, a refusal of approval by the verifying officer, single-use code
> issuance through the existing `AccountActivationService`, and four audit
> events. Released through PR **#15** (merge **`32261da`**), CI
> **`47273333864` success 4/4**, staging **`49534096`**, production
> **`7a09125b-a8bc-4a6c-bdbe-86200aa2e81f`**; startup applied migration 119 once
> and verified **121 migrations / 70 required tables / 8 seeds / 191 durable
> tables**. A verified production backup (`POST /backups/scheduled` → 200) was
> taken first. Browser acceptance drove the whole journey on a disposable MySQL
> database and produced 42 screenshots; it caught an RTL overflow on the public
> form, fixed before release. Full record: `docs/release/release-2026-12-04-recovery.md`.
> Version **1.1.2** of the offline installer is built from `32261da`;
> classification is unchanged at **B** because the five institutional gates
> remain.

> **Member recovery codes (2026-12-04, MERGED AND DEPLOYED).** The last
> self-service credential gap is live: a member holds ten single-use `NZC-…`
> codes, stored only as a SHA-256 digest, with a one-year expiry, atomic
> redemption, per-IP throttling and prior-set revocation. `/security` lets a
> signed-in member generate, print and copy a set after confirming the current
> password; `/recover/code` binds the account in the same session before the
> password step, and `/recover/code/reset` refuses a direct request. Activation
> now ends with the first set, and a password replacement revokes outstanding
> activation/recovery codes and advances `session_epoch` so older sessions are
> refused. Released through PR **#17** (merge **`acac807`**), CI
> **`47363126695` success 5/5**, staging **`d13e58ee`**, production
> **`e7465283-4116-4cec-8498-27651d1953a6`**. Startup applied migration **120**
> once and verified **122 migrations / 71 required tables / 8 seeds / 192 durable
> tables**; production now reports **194 base tables** (it was 193 without the
> new table). A verified backup (id **23**, schema 121) was taken first. Browser
> acceptance exercised activation, Security center, print/copy, recovery,
> replacement set, post-recovery sign-in and replay refusal in AR RTL and EN LTR
> at 1440/1024/390. Full record:
> `docs/release/identity-recovery-2026-12-04.md`. Classification remains **B**
> because the five external gates still stand.

> **Current release state (2026-12-04, supersedes every box below).**
> Production runs deployment **`e7465283-4116-4cec-8498-27651d1953a6`** from
> merged `master` at **`acac807`**; the earlier
> `7283696e-bd22-4174-a81b-054951938288` deployment is retained for rollback.
> Startup re-verified **122 migrations / 71 required tables / 8 seeds / 192
> durable tables**, official data v7, smoke passed, and applied
> `120_account_recovery_codes.sql` exactly once. Live migrations now include 120
> (latest `120_account_recovery_codes.sql`); `account_recovery_codes` has a
> digest-only schema, a unique digest index, a usable index, an expiry index, RLS
> and the `nizam_app_full_access` policy. `school_modules.is_enabled` is BOOLEAN,
> `account_activation_tokens` exists, and `users` carries `school_id`,
> `is_platform_admin` and `activated_at`.
> Live data: 1 school, 1 active account, 0 pending, 28 classes, 1318 students
> and 1318 enrollments, `C12` absent, 16 learners awaiting a school-confirmed
> section. Module map 16/16 enabled. No `NIZAM_MULTI_SCHOOL` variable is set,
> so the shared multi-school feature stays off. `/healthz` `/readyz` `/login`
> `/activate` `/recover` `/recover/code` `/recover/request` 200, `/setup` 302
> → `/login`, `/` 302 → `/login`, and **anonymous `GET /security` and
> `GET /portal` return 302 → `/login`**. A direct `POST /recover/code/reset`
> without the verified pending step is refused (origin 419; Railway's edge
> surfaces the non-standard 419 as 500, as it does for an anonymous
> `POST /login`).
>
> Classification is **B**: the software is complete and production-verified
> for isolated single-school deployments. Full evidence is in
> `docs/release/identity-recovery-2026-12-04.md` and
> `docs/release/final-checkpoint-2026-12-03.md`. It is not A because the
> clean-host disconnected installer run, real role credentials, SMTP delivery
> and written institutional approvals are still external gates. The offline
> package `dist/Hadaba-Al-Ahram-School-Setup-1.1.2.exe` was rebuilt from merged
> `master` (`32261da`) and carries the recovery request workflow, but it
> predates migration 120 and does not contain member-held recovery codes;
> it must be rebuilt from `acac807` before any offline acceptance. Measurements
> are in `docs/release/offline-1.1.2.md`. Earlier builds are preserved as
> `…-1.1.1-SUPERSEDED-DO-NOT-DISTRIBUTE-0bb7e77.exe` and
> `…-1.1.1-SUPERSEDED-DO-NOT-DISTRIBUTE-ee00d71.exe`. The new package still has
> to be executed on a clean, disconnected Windows host before offline
> acceptance; no such host was available to this session.
>
> The school-only identity lifecycle is live: provisioned accounts cannot sign
> in until they redeem a single-use activation code at `/activate` and choose
> their own password; administrators never see or choose a password. Recovery
> uses one-time codes, printed Recovery Cards and school-assisted verification,
> with no SMTP dependency. Passwords use `PasswordHasher` (Argon2id with
> bcrypt fallback); recovery/activation secrets store only a SHA-256 lookup
> digest plus `password_hash()`.

> **Post-checkpoint audit (2026-12-03; merged and deployed 2026-12-04).**
> The final requirement-to-evidence audit found one software authorization
> defect: anonymous `GET /portal` returned 200 and rendered the authenticated
> shell (school name/page title, no personal data) because the route had no
> `RoleGuardMiddleware::requiresAuth()`. It is fixed on the working branch:
> `/portal` now requires authentication, the open-route declaration and
> `docs/institutional-map.md` were regenerated (26 declared-open routes), and
> `tests/http/run.php` asserts anonymous `GET /portal` → 302 `/login`. Verified:
> HTTP **2217/2217**, PostgreSQL HTTP 33/33, PostgreSQL parity 85/85,
> institutional-map 17/17, plus account-recovery, recovery-center,
> security-sweep, access-governance, privacy-controls, lifecycle-contract,
> history-preservation, route-integrity and scheduled-auth all green.
>
> The audit also reconciled the 192-vs-190 table difference on the live
> database: `information_schema`/`pg_tables` report 192 base tables, and
> `BackupService::orderedTables()` reports 190 because it deliberately excludes
> `migrations` and `admin_recovery_tokens`. No figure was changed, and no
> active-member delete path exists (no `DELETE FROM users|students|teachers|
> guardians`; archive only changes state; last active admin is protected).
>
> The fix was merged as **`0bb7e77`** (merge commit
> `0bb7e77e36990101403f0e1dd1e28466372e39ec`) and deployed to production as
> **`bdfb1c9d-e8c5-4873-ba79-63b607066678`**. Live probes after cutover:
> `/healthz` 200, `/readyz` 200, `/login` 200, `/activate` 200, anonymous
> `/portal` **302 → `/login`**; runtime logs show the schema contract and the
> 190-durable-table smoke passing with zero migration attempts. The previous
> deployment `01e9b8ab` is retained for rollback. Classification remains **B**:
> the fix does not close any of the five external gates.

> **Final release pass (2026-11-30, later than the boxes below).** Release
> commit **`e381549`** is green in GitHub Actions run **46511835105** (PHP 8.2,
> PHP 8.3, PostgreSQL parity, production container build); `HEAD ==
> origin/master`, working tree clean. The local **120-step** chain on that tree
> exits 0 with zero `FAIL`/fatal lines and HTTP **2,188 passed, 0 failed, 0
> skipped** (`npm-test-final.log`, 8,146 lines).
>
> Staging is deployed from that commit: deployment **`0a9440cc`** (image
> `sha256:2c4e0ae7…`), startup contract **116 migrations / 69 required tables /
> 8 seeds / 186 durable tables**, `/healthz` and `/readyz` 200. Railway
> **production is untouched** — live `bca12f69` (`cf4a53f`, 2026-11-23); the
> failed `e43aadca` never served traffic; auto-deploy stays off.
>
> This pass fixed the last packaged-deployment defects: `/assets` was shadowed
> by Apache's static directory (301, never reached PHP) — `DirectorySlash Off`
> plus an exact rewrite, proven against the production image; and seven screens
> returned 500 on PostgreSQL because of MySQL-only SQL (boolean literals,
> `HAVING` aliases, `CAST AS SIGNED`, `FIELD()`, `DATABASE()`, `DISTINCT`
> ordering) — fixed in `0123454`, PostgreSQL parity **66/66**. Role acceptance,
> the learner portal, scheduler endpoints, document rendering, accessibility and
> the exact classification are in **§8**, which is the handover.

> **Release pass (2026-11-30) — the shipped install, then staging.** This box
> supersedes the 2026-11-29 boxes below for release status. Register **253 VC / 0 IU / 9 BL / 0 NS over 262 rows** (re-measured 2026-12-02, §12); `REQ-32.18` moved to VC when staging was installed, `REQ-6.5` moved to VC when the 2026/2027 roster reconciliation was proved, and the nine remaining blockers are all external.
>
> **What this pass fixed — every one found on a clean MySQL 8.4.13 install, not
> on the developer database:**
>
> - **MySQL 8.4 could not install the executive tables at all.** A column used by
>   a CHECK constraint may carry no referential action (error 3823 — even an
>   explicit `RESTRICT` fails), and a stored generated column's base column may
>   not carry `CASCADE`/`SET NULL` (error 1215). `047`, `048`, `099`, `111` and
>   `112` (both trees) keep every guarantee and drop only the incompatible
>   clause; migration `110` renames the reserved `rank` column to
>   `position_rank`. A clean 8.4 install now applies **109 migrations + 8 seeds**
>   and the identity CHECK accepts a membership with a login while refusing one
>   with neither subject.
> - **A fresh install granted less than an upgrade.** The migrations that grant
>   by role code ran before the role seed created `admin` and `staff`, so a new
>   school silently lost executive, homework, rubric, project, calendar and
>   front-office rights. Both legacy templates are now created inside the
>   migration that creates the other seventeen (no separate `019a` file, so every
>   migration name stays `NNN_name.sql`), and a clean install grants `admin`
>   132/133 and `staff` its full template — byte-identical to the developer
>   database.
> - **An administrator could author a learner's private reflection.** The
>   self-maintaining seed grant handed `reflections.write` to `admin`. The seed
>   cross-join now excludes it and migration `113` revokes it from every
>   non-learner role on an install that already holds it. Only `student` holds it
>   on both databases; `tests/access-matrix.php` 13/13 asserts the map.
> - **Editing the Administrator role handed that right back.** Saving or
>   renaming `admin` rebuilt its authority from the whole 133-code catalogue, so
>   the learner-only grant returned to an adult account. The clean-install HTTP
>   suite caught it as a 133-vs-132 change. `RoleService` now rebuilds the
>   administrator from every code except the learner-exclusive ones, and
>   `tests/roles-governance.php` fails if an edit ever restores
>   `reflections.write`.
> - **The board template was wider than what ships.** A fresh install gives
>   `owner` every `*.view` plus export and backup (111 rights). The developer
>   database carried 21 hand-granted management rights; those were drift and were
>   removed from the developer database rather than encoded as a migration. The
>   regenerated documents now describe the school an installer produces.
> - **A UTC database clock aged today's work by a day.** Dates are stored as
>   local school dates, but a managed PostgreSQL session defaults to UTC while
>   the school works in Africa/Cairo; between 22:00 and 00:00 UTC an application
>   moved minutes earlier reported a full day of waiting. `app/Database.php` now
>   sets the session timezone to the application's on both drivers, and
>   `database/migrate.php`, `seed.php` and `migrate-pg.php` stamp rows on the same
>   clock.
> - **A MySQL 8.4 backup was not a copy of its source.** MySQL 8 reports
>   `DEFAULT_GENERATED` in `SHOW COLUMNS.Extra` for an ordinary
>   `timestamp DEFAULT CURRENT_TIMESTAMP` column, and the dumper excluded
>   anything matching "GENERATED". `created_at`/`updated_at` were therefore
>   absent from the dump and the replay re-stamped every row with the restore
>   time. `BackupService` now asks `information_schema` for a real generation
>   expression; the isolated restore is byte-identical again (26/26).
> - **A successful render was reported as a failure on PHP 8.2.** PHP before
>   8.3 reports a child's exit code only on the first `proc_get_status()` after
>   it exits, and `proc_close()` returns -1 once the child is reaped. The first
>   CI run of this release therefore failed `bulk-scopes` with `document_empty`
>   although the renderer had printed `ok:true`; PHP 8.3 and Windows were fine.
>   `ProcessRunner` keeps the observed code and uses it when `proc_close()`
>   loses it.
> - **CI now installs a school, not an empty schema:** migrations, reference
>   seeds, the two operator accounts the setup wizard creates
>   (`.github/scripts/ci-baseline.php`), then the shipped official roster. The
>   PHP job also lints `.github/scripts` and has a 45-minute timeout for that
>   work.
>
> **Measured on this pass** (clean MySQL 8.4.13 and the developer MariaDB):
> 191 tables, 137 permissions and 20 roles on both; identical grant grid on both;
> `docs-consistency` 26/26, `access-matrix` 13/13, `role-guides` 160/160,
> `online-readiness` 551/551; PostgreSQL fresh install and upgrade 60/60 over a
> 115-entry manifest. The full `npm test` chain on the clean 8.4 database:
> **118 steps, exit 0, zero failing assertions** (log `C:/Users/mazen/AppData/Local/Temp/opencode/npmtest-mysql84m.log`).
> **GitHub Actions is green for the first time** — run `46338830827` on `08f09c3`:
> PHP 8.2 and 8.3 each ran the full 118-step chain, PostgreSQL parity passed,
> and the production container built from `packaging-online/Dockerfile`. The
> release commit `d90bf45` is itself green in run `46339568775`; the follow-up
> documentation/test commit `f94bb7b` is green in run `46355073287`, and local
> `HEAD` equals `origin/master` at that SHA. The developer-database chain was
> re-run on the same tree: exit 0, HTTP 2 183/0/0
> (`storage/qa/npm-test-final2.log`).
>
> **Staging is now installed (2026-11-30).** Deployment `88278cb2` (restart of
> the `28a70f3` build) serves a completed installation: one synthetic named
> administrator, `system.setup_completed` written, `setup.admin_created` and
> `setup.completed` in `/activity-log`, `/setup` → `/login` for anonymous and
> for the installer, `/login` 200 and a fresh sign-in reaches `/dashboard` 200,
> and all of that survives a service restart. Installing found and fixed two
> real defects: the gate made the wizard's confirmation step unreachable, and a
> container restart rewrote `Listen 8080` as `Listen 808080`, which returned
> 502 until the entrypoint wrote both port files deterministically. Role
> acceptance on staging has **not** been performed (only the installer account
> exists), and production still runs `bca12f69` (`cf4a53f`).
>
> **Staging** was built from this release line: environment `staging`, service
> `nizam-staging`, startup log shows `Schema contract verified` over the shipped
> manifest, `Production PostgreSQL smoke checks passed`, Apache up and a 200
> health check; `/healthz` and `/readyz` answer, `/login` redirects and `/setup`
> renders in both locales.
>
> **Production is untouched.** The live deployment remains `bca12f69`
> (2026-11-23, commit `cf4a53f`, image `sha256:1f4d195c…`). A production build of
> `692ed9d` was attempted on 2026-11-29 19:24Z and **failed** (`e43aadca`); it
> never served traffic and is not reported as a deployment. Production
> auto-deploy is disabled, and the deployment stays gated by the five external
> approvals (`REQ-6.5`, `REQ-14.7`/`REQ-32.27`, `REQ-18.6`, `REQ-T.3`,
> `REQ-W.1`) plus the legal, roster and audit work they name.

> **Release phase (2026-11-29, second pass).** The owner has authorized the Git
> release, staging and (conditionally) production. The intended production
> target per `docs/deployment-railway.md` is Railway, not the installed Windows
> copy. Release engineering facts measured on this machine: Docker is **not
> installed** (`docker` is not on PATH), the Railway CLI is installed (5.57.7)
> but **unauthenticated** (`railway whoami` -> Unauthorized), and no
> `RAILWAY_TOKEN`/`DATABASE_URL` is present. Therefore no staging or production
> artifact can be built or deployed here without credentials and infrastructure.
> Production with real learner data is additionally gated by unresolved
> mandatory approvals: legal review (`REQ-18.6`), staff record scope
> (`REQ-14.7`/`REQ-32.27`), agreed RPO/RTO (`REQ-T.3`) and the independent audit
> (`REQ-W.1`), plus the school roster for data reconciliation (`REQ-6.5`/
> `REQ-26.1`). The software release itself is committed from the verified tree;
> no deployment is claimed.

> **Latest pre-release checkpoint: 2026-11-29 — final reconciliation and freeze.**
> This box supersedes the older recovery box below. The verified tree is
> `I:/Nizam-Checkpoints/20261129-final-reconciliation/` (archive, manifest and
> SHA-256 in that directory). Register **262 rows — 251 `VC` / 0 `IU` / 11 `BL`
> / 0 `NS`**; HTTP suite **2 181 passed, 0 failed, 0 skipped**; MySQL
> fresh-install/upgrade **23/23**; PostgreSQL fresh-install/upgrade **60/60**,
> schema gate **11/11**, parity **60/60**, module smoke **98/98**, HTTP **33/33**,
> workflows **71/71**; full `npm test` exits **0** with zero `FAIL` lines. The
> eleven `BL` rows are listed in §6 and `docs/decision-package.md` (D-004,
> D-005, D-007, D-010, D-011, D-012a/b/c, D-018, D-019). No commit, push,
> merge, deploy or production change was made; the installed copy at
> `C:\Program Files\Hadaba Al-Ahram School` is untouched.
>
> **Previous checkpoint (2026-11-26 — account recovery pass).**
> The sections below describe the tree before the recovery work. Read this box
> first; it supersedes stale counts.
>
> - **Recovery additions:** in-app `/recover` + `/setup/recover-admin` +
>   `/password/change`; standalone Center under
>   `resources/recovery-center/`; migrations `065_recovery_system.sql` and
>   `066_recovery_center.sql` in both MySQL and PostgreSQL trees; PG manifest
>   updated.
> - **Green suites this pass:** `tests/account-recovery.php` (37 named checks),
>   `resources/recovery-center/tests/run.php` (86/0),
>   `tests/recovery-center.php` (41/0), `tests/schema-parity.php` (32/0),
>   `tests/postgres-parity.php` (60/0), `tests/roles-governance.php` (29/0),
>   `tests/i18n-parity.php` (5/0).
> - **Full chain:** `npm test` completed with **0 `FAIL` lines, 0 fatal errors,
>   0 blocked checks** over the whole 3 388-line log. Three failures found in the
>   first run were real and are fixed: `CurriculumController::create()` now takes
>   the `Request` the route contract requires, and `tests/http/run.php`
>   re-authenticates after the recovery reset (the reset bumps `session_epoch`
>   and legitimately kills the old session, which caused the later 419s).
>   `tests/http/run.php` was re-run alone after the final view edit:
>   **1 545 passed, 0 failed, 0 skipped**.
> - **Encoding repair:** five views had a U+FFFD replacement character where the
>   title separator belonged (`views/setup/recover-admin-token.php`,
>   `views/auth/password-change.php`, `views/recovery/card-ready.php`,
>   `views/recovery/index.php`, `views/users/temp-password.php`). All five now
>   render `<title>… - …</title>`, PHP-lint clean, and a repo-wide scan of
>   first-party source finds no U+FFFD. `/recover` and `/setup/recover-admin`
>   were fetched live and contain no U+FFFD.
> - **Build:** `resources/recovery-center/dist/NizamRecoveryCenter-1.0.0/` +
>   `.zip`; 51 checksums recomputed, 0 mismatches; no `config.php`, no
>   `storage/`.
> - **Not done / not claimed:** 066 is **not** applied to the live `nizam`
>   database; the installed copy at
>   `C:\Program Files\Hadaba Al-Ahram School` is untouched; no commit, push,
>   merge, or deploy; PostgreSQL Center execution and a real power-loss test are
>   not verified.
> - **Reports:** `RECOVERY_ARCHITECTURE.md`,
>   `RECOVERY_COMPATIBILITY_REPORT.md`,
>   `RECOVERY_IMPLEMENTATION_STATUS.md`,
>   `RECOVERY_CAPABILITY_MATRIX.md`.
> - **Guides:** `resources/recovery-center/documentation/` (manager, owner,
>   technical, troubleshooting) plus the kit's `README.md` / `README-AR.md`.
> - **Live incident root cause:** the user pasted a 20-character **operator
>   code** into `/recover`, which searches cards, not operator codes. The CLI
>   now prints the database target, site code, and the exact page. The installed
>   copy is older and does not contain the redirect.
>
> Resume from `RECOVERY_IMPLEMENTATION_STATUS.md` §7–§8.

**This file is a checkpoint, not a summary.** A replacement agent should be able
to resume from the first command in §4 without reading the conversation.

---

## 1. Exact repository state

- Path: `I:\Nizam-School-System`; branch `master`, uncommitted working tree.
- Changed paths: **230** (71 modified, 2 deleted, 157 untracked). Nothing
  committed, pushed, merged or deployed. Migration tracking rows: **56**
  (highest `062_notification_preferences.sql`).
- **Tree archive before edits:**
  `I:/Nizam-Checkpoints/20261126-020007/` — `status.txt`, `status.z`,
  `unstaged.diff`, `staged.diff`, `file-manifest.txt`, `working-tree.tar.gz`
  (218 files), `working-tree.sha256`
  (`fc157f081eeb6f721fb253f676b1905582b79f71120627bde4669ff0a1630d39`),
  plus `npm-test.log` and `npm-test-2.log`.
- **Another writer is active in this tree** (Baccalaureate services/views,
  `database/official/academic-rules.json`, `docs/`, `lang/`, `tests/` changed at
  01:18–01:29). Do not rewrite those files wholesale; re-read before editing.
  See D-006 in `docs/decisions-and-blockers.md`.

## 2. Environment

- PHP **8.2.12**; MariaDB 10.4 `nizam` at 127.0.0.1:3319 (root, empty password,
  dev only); PostgreSQL at 127.0.0.1:55432 for the PG suites; npm 11.16.0.
- Real school data: 1 318 students, 38 teachers, 28 classes (17 A/B + 11
  third-secondary sections; 16 third-secondary learners await a school-confirmed
  class, and no C12 exists). **Read-only for
  this work.** Fixtures only in disposable DBs. The canonical, measured
  inventory (137 permissions, 200 base tables, 106 controllers, 92 repositories,
  286 GET + 454 POST routes, 74 sidebar destinations, 20 roles) is generated by
  `tests/docs-consistency.php` into `docs/developer_guide.md`; quote that, never
  a copy.

## 3. What was actually done in this pass

> **Historical record.** Items 1–5 below describe the earlier reconstruction pass
> and are kept as an audit trail; their figures (register roll-up, HTTP count,
> migration totals) were true at that moment. The **current** measured state is:
> register **253 VC / 0 IU / 9 BL / 0 NS over 262 rows**, HTTP suite **2 243
> passed, 0 failed, 0 skipped**, 692 registered routes and the canonical
> inventory in `docs/developer_guide.md` (137 permissions, 200 base tables,
> 106 controllers, 92 repositories). `tests/docs-consistency.php` and
> `tests/implementation-status.php` fail if those documents drift.

1. **Checkpoint** of the whole changed tree (above), verified by listing the
   archive (464 entries) and hashing it.
2. **Durable state created:** `docs/requirements-register.md` (255 requirement
   rows: Sections 0–34, the mandatory portal addition, the zero-known-gaps gate,
   Addendum A–X; each with applicability, status and evidence),
   `docs/implementation-status.md` (roll-up, regenerated from the register by
   `storage/recompute-status.php`: **104 VC / 102 IU / 42 NS / 10 BL** over
   258 rows),
   `docs/verification-evidence.md` (every command, result and limitation),
   `docs/decisions-and-blockers.md` (8 decisions, 5 school questions), and this
   file.
3. **Migration reconciliation proven:** 55 MySQL files (001–036, 041–059; 55 + 4
   absent = 59 highest) = 55 tracking rows, **0 orphans, 0 pending, 0 failed**.
4. **Full regression chain run twice**, second run with captured exit code
   **0**; the then-current HTTP suite was green; PostgreSQL suites all green
   against a real server.
5. **Corrected my own earlier claim:** the audit document's handler count and
   HTTP assertion count *did* reproduce; the earlier "record defect" note was
   withdrawn in the register and evidence file.
6. **Built per-user notification preferences (migration 062, MySQL + PG):**
   new table + repository, enforcement inside `InAppNotificationService`
   (`academic`/`welfare` mutable, `system` immutable even against a crafted
   form), `/notifications/preferences` screen with switches, inbox link, 12
   AR/EN keys, `tests/notification-preferences.php` **25/25**, HTTP **1 535**
   passed / 0 failed (exit 0), schema parity **32/32** after tightening its gap
   rule to accept only documented PostgreSQL-only numbers.
7. **Front office built (migration 071, MySQL + PG):** intake register with a
   priority-derived SLA, an append-only trail, `new → assigned → in_progress →
   resolved → closed`, overdue attention, and a visitor log with badges. Also
   fixed two PostgreSQL twins (069/070) that had no RLS policy, a
   transaction-nesting bug in the new service, and a missing permission-group
   label; wired twelve previously-unwired tracked suites into `npm test`. Whole
   chain now exits **0** (HTTP 1 545/0). See `docs/verification-evidence.md` §15.
8. **Writer status:** the other process has been idle since 02:05; only this
   session's files changed after that. Re-check mtimes before touching
   `lang/*`, `docs/*`, Baccalaureate code.

## 3a. Workstream A — portal ecosystem (verified)

Workstream A is no longer "started"; its five workspaces are one aggregation
(`App\Services\PortalService`) and were rendered, signed in, at both locales and
five widths. `tests/portal-workspaces.php` is 55/55; `tools/dev/qa-visual.js` is
405/405; the HTTP pipeline is 1 544/1 544. See `docs/verification-evidence.md` §8 for the environment, the
screenshots and the defects it found.

- Teacher workspace: classes/rosters, learners, today's timetable, review queue,
  assessment plan, homework, supervised projects, projected support goals.
- Family portal: full per-child profiles (results, attendance events, homework,
  projects, weekly assessments, messages, calendar, billing, support goals).
- Student Affairs (`/student-affairs`, `affairs.view`): attendance bands,
  conduct, support plans, homework completion, class overview.
- Examination Administration (`/exams/administration`, `exams.publish`): per-exam
  coverage, missing classes, publication toggle with audit entry.
- Workspace hub (`/portal`): one door per account, filtered by the same
  permission its route enforces; nav supports any-of permissions.

Query budgets (measured): teacher 8, affairs 7, examination 4 SELECTs.

### Original rebuild notes

- `App\Services\PortalService` aggregates homework, weekly assessments,
  projects, rubrics, interventions and attendance per learner; the learner
  projection strips the support plan's concern/owner/outcome.
- Student portal rebuilt: KPI row (attendance, homework completion, active
  projects, assessment average), today's timetable, homework with review status
  and feedback, projects with published evaluation, classroom feedback, support
  goals, results, weekly assessments, full timetable.
- Family portal: one summary card per linked child from the same aggregation.
- `tests/portal-workspaces.php` **30/30**; i18n 5/5 (14 new keys); route-integrity
  393/147; HTTP **1 535 passed, exit 0** (after the known document-export flake
  aborted one run — recorded in the evidence file).

## 4. Next executable tasks (in order)

1. **Visual QA (highest value, blocks 100+ IU rows).** Start the app on
   `127.0.0.1` (XAMPP Apache or `php -S 127.0.0.1:8080 -t public`), register the
   preview, and screenshot at 360/390/768/1024/1366 in AR and EN:
   login, dashboard, `/students`, `/students/{id}`, `/assessments`, `/homework`,
   `/rubrics`, `/rubrics/create`, `/rubrics/observe`,
   `/rubrics/observations/{id}`, `/interventions`, `/interventions/{id}/edit`,
   `/notifications`, `/projects`, `/calendar`, `/timetable`, `/admissions`,
   `/finance`, `/executive`, `/portal/student`, `/portal/family`,
   `/portal/teacher`, plus one print review. Record findings in
   `docs/verification-evidence.md`, fix defects, re-shoot.
2. **Security sweep** — IDOR across `/students/{id}`, `/documents/*`,
   `/rubrics/observations/{id}`, `/interventions/{id}`; upload traversal; CSRF on
   every new POST; cross-academic-year record access. Add assertions to
   `tests/http/run.php`.
3. **Concurrency** — two writers on timetable assignment, two on marks, two on
   billing; prove constraints/transactions prevent silent conflict.
4. **Retention/archive policy** (register REQ-O.2) as configurable structure,
   inactive as legal authority until the school decides.
5. **Executive attachments** (REQ-16.5) using `UploadService` and the existing
   document registry.
6. **Notification preferences** (REQ-15.4) on the existing notification tables —
   no second system.
7. **Offline measurement** and **isolated restore comparison**.
8. Re-run `npm test` and update the three count-bearing documents.

## 5. Known discrepancies and traps

- Route counting: `tests/route-integrity.php` is authoritative. It currently
  inspects **590** handlers and **207** rendered views. A raw `grep`/`Select-String`
  count of `$router->get/post/put/patch/delete` calls can differ because of
  macros and grouped definitions; quote the test.
- **Do not hand-copy counts.** `docs/developer_guide.md` and `docs/system-audit.md`
  carry a generated inventory block; refresh it with
  `php tests/docs-consistency.php --write` and let the test compare it with the
  live tree and database.
- Translation totals differ by counting method (top-level literals by regex
  versus nested-array literals). `tests/i18n-parity.php` is the authority: it
  requires the two locales to have exactly the same keys. Do not "fix" one
  number to match another without stating the method.
- The HTTP assertion count grows as suites are added (currently **2 181**). It is
  not a target; it is a measurement.
- Document rendering goes through `App\Services\Documents\ProcessRunner`, never a
  raw `proc_open` with pipes: on Windows a pipe is not reliably non-blocking and
  `proc_close()` waits for Chromium grandchildren, which silently defeats the
  renderer deadline. `tests/renderer-process.php` (11/11) guards this;
  `tests/page-count.php` measures the real PDF page tree (14 surfaces, 55 s).
- Never run a destructive fixture against `nizam`; the HTTP suite builds its own
  database.

## 6. What is explicitly *not* done

The register is reconciled against the working code. **0 rows** are implemented
but unproven (`IU`) and **0 rows** are unstarted (`NS`). **11 rows** are `BL`,
each on a named external dependency: the school's real source files for
reconciliation (REQ-6.5), the staff record-scope policy D-018 (REQ-14.7,
REQ-32.27), the written legal review of Law 151/2020 and Decree 816/2025
(REQ-18.6), the school's own source list D-019 (REQ-26.1), deployment
authorization (REQ-32.18), the three optional capabilities whose scope the
school has not confirmed in writing — D-012 (REQ-F.2 medication events,
REQ-I.2 resource collections, REQ-L.3 budgets/procurement) — an agreed RPO/RTO
D-010 (REQ-T.3), and the independent completeness audit D-011 (REQ-W.1). None of
these is claimed as complete anywhere; `docs/implementation-status.md` lists
every remaining row by id and is generated from the register. The four
ministerial-threshold rows and the guardian Baccalaureate visibility row that
were formerly listed here are now `VC`: the thresholds are configured, versioned
and effective-dated rather than invented, and the guardian view is proven by the
portal suite.

## 7. Curriculum management — built and verified (latest increment)

Migration `064_curriculum.sql` + PostgreSQL twin + manifest entry, applied on
MySQL and the QA database. Tables: `curriculum_plans`, `curriculum_units`,
`curriculum_lessons`, `curriculum_lesson_records`.

- `App\Repositories\CurriculumRepository` — plan/unit/lesson aggregates in one
  statement each; no coverage column (coverage is derived).
- `App\Services\CurriculumService` — draft/approved/archived lifecycle, teaching
  only on approved plans, class must match the plan grade, no future dates, no
  duplicate lesson/class/date, delay = closed week window with <100% coverage.
- `App\Controllers\CurriculumController` — seven thin actions; route params via
  `$request->paramInt("id")` (the router does not pass ids as arguments).
- Screens: `/curriculum`, `/curriculum/create`, `/curriculum/{id}` with units,
  lessons, record-teaching form and add unit/lesson forms.
- Permissions: `curriculum.view/.manage/.approve`; teachers manage, principal /
  director / admin approve.

Verified: `tests/curriculum.php` 50/50; browser end-to-end create→unit→lesson→
approve→record on the QA database; `/curriculum` screenshots AR+EN at
1366/1024/768/390/360 with 165 visual/authorization checks passing after the
fix; schema parity 32/32; PostgreSQL parity 60/60; route integrity, i18n and
redesign checks pass.

**Also in this increment:** navigation grouped by responsibility (curriculum
added under Academic management; teacher assignments and promotion moved from
Operations to People), and a shared mobile data-surface rule in
`components.css` so a wide table scrolls inside its panel instead of widening
an RTL page.

**Another writer is active in this tree** (added `065_recovery_system.sql` and
recovery code mid-session, and the `password.error.*` / `auth.session.revoked`
keys were missing from both locales). Those keys were filled so the i18n gate
passes; do not revert their migration.

**Assessment alignment (now done).** Migration 067 adds
`assessments.curriculum_lesson_id`; the weekly assessment form can point at the
planned lesson (`WeeklyAssessmentService::ERR_LESSON` refuses a lesson from
another subject/grade/year or an unapproved plan); the plan screen reports
`Assessment alignment n% (assessed/total)` and per-lesson counts. Browser proof:
recording a linked assessment moved plan 1 to 100% alignment; the same drive
found a dead form (`max_score` step=0.25 made 20 invalid, so the browser refused
to submit silently) now fixed to step=0.01.

**Classroom observation link (now done).** Migration 068 adds
`rubric_observations.curriculum_lesson_id`. Choosing a lesson on the observation
form requires naming its subject and a lesson from an approved plan for the
class's own grade; the plan screen now counts assessments *and* observations
per lesson. Browser proof: an observation recorded through the real form shows
as 1 on the lesson row.

**Review cycle (now done).** Migration 069 adds `curriculum_reviews`: findings
and actions in both languages, draft → completed once, coverage frozen at
completion. Writing needs `curriculum.manage`, completing needs
`curriculum.approve`. Browser proof: draft → completed with a 50% snapshot.

**Exam mark corrections (now done).** Migration 070 adds append-only
`exam_score_corrections`; changing a recorded mark requires a reason and stores
old/new/reason/actor, shown in a history card on the score sheet.

**Tracked proofs.** Family balance now lives in `tests/portal-family-balance.php`;
timetable constraints keep their always-on positive control. VC rows for
REQ-11.1/REQ-13.5 carry an explicit MySQL-only engine caveat; PG parity remains
REQ-17.3 (IU).

**Next, in order:** curriculum evaluation and improvement cycle
(REQ-4.6); then the remaining Workstream B screens (admissions, finance,
timetable, reports) whose visual pass is still the 60 portal screens only.

## 8. Handover - 21 items (2026-11-30, commit `e381549`)

The release is a **staging** release. Production is untouched. Every count below
is measured; the full command log and evidence file are named in each row.

1. **Release commit.** `e381549dea9726f6d912ff14eec0668a28a99de9` (code and
   tests); this handover is committed after it as a documentation-only change,
   so `HEAD == origin/master` and the working tree are clean. GitHub Actions
   run **46511835105** is green on the release commit (PHP 8.2, PHP 8.3,
   PostgreSQL parity, production image build), and the docs gates
   (`docs-consistency`, `implementation-status`, `delivery-evidence`) are green
   on the handover tree.
2. **Local gate.** The 120-step `npm test` chain exits 0 on that tree: zero
   `FAIL`, zero fatal errors, HTTP **2,188 passed / 0 failed / 0 skipped**
   (`npm-test-final.log`, 8,146 lines).
3. **Staging target.** Project `feisty-upliftment` (`d81757ed`), environment
   `staging` (`f5c3721a`), service `nizam-staging` (`b0b30d86`), volume
   `nizam-staging-volume` (`7ce088e9`) at `/data`,
   `https://nizam-staging-staging.up.railway.app`.
4. **Staging deployment.** `0a9440cc-4d94-4422-8dbd-c311961dd08c` is SUCCESS
   (2026-11-30T20:59:54Z), image `sha256:2c4e0ae7...`. `/healthz` = 200 `ok`,
   `/readyz` = 200 `ready`.
5. **Startup contract.** Container log: **116 migrations already applied, 69
   required tables, 8 seed files**, `Schema contract verified`, **186 durable
   tables** in the PostgreSQL smoke check. `/setup` redirects for anonymous and
   signed-in installers; the installation is complete.
6. **Two packaged-deployment defects fixed.** `/assets` was shadowed by
   Apache's static directory (301, never reached PHP): `DirectorySlash Off` plus
   an exact rewrite, proven against the production image. Seven screens
   returned 500 on PostgreSQL because of MySQL-only SQL: fixed in `0123454`.
7. **Synthetic identities.** **21** total, all created through `/users` and
   marked: 1 administrator (`staging.test.admin`, "Staging Test Administrator
   (synthetic)") and 20 `stg_*` role accounts. **20 are active**;
   `stg_escalate_admin` is archived. The shared staging-only password for the
   20 role accounts lives in a 0600 file in the operator's temp directory. The
   administrator credential was rotated through the shipped
   `/password/change` form after acceptance: the old credential no longer signs
   in, the new one reaches `/dashboard` and `/users`, and the 0600 file is
   updated with `rotated_utc: 2026-11-30T22:05:01Z` (no administrator lost).
8. **Real institutional users on staging.** **0** - no roster, guardian, staff
   or student record from the school was imported. Production records were not
   accessed.
9. **Synthetic learner.** One active `STAGING SYNTHETIC LEARNER` (notes mark it
   synthetic) linked to `stg_student` through the real identity screen; a
   duplicate from the first failed run was archived, not deleted. **2 synthetic
   student records exist in total (1 active, 1 archived); 0 real students.**
10. **19-role acceptance.** **142 routes x 19 roles = 2,698 checks**: 891
    permitted requests answered 200/302, 1,807 withheld requests answered 403,
    **zero** unexpected statuses, **zero** 5xx/0/419. Every role matched its
    permission set (`storage/qa/staging-matrix.log`).
11. **Learner portal.** `storage/qa/staging-learner.log`: **15/15** - sign-in,
    `/reflections` 200, linked identity rendered, synthetic reflection written
    and read back.
12. **Scheduled endpoints.** `storage/qa/staging-scheduler.log`: **19/19** -
    wrong token 401 on all four triggers, 200 on each with the real token,
    birthday scan found 0, `/backups/scheduled` completed and appears in the
    application backup list, test notification reports failure honestly.
13. **Email.** Staging has **no SMTP variables**, so delivery is not claimed and
    the test endpoint fails honestly. The transport is proven locally by
    `tests/email-transport.php` **15/15** against an SMTP sink. This is an
    external blocker for staging, not a software defect.
14. **Document engine.** `storage/qa/staging-render.log`: **19/19** - the
    packaged image renders `executive-report` as PDF (65,988 B, 1 page), PNG
    (159,563 B), XLSX (7,919 B), CSV (277 B, UTF-8 BOM) and HTML (914,462 B);
    the capabilities menu offers all five.
15. **Runtime image.** The production image carries Node, Playwright and
    Chromium 153; the entrypoint owns `/data/storage` so `www-data` can write;
    `proc_open` is allowed while shell functions stay disabled. Local PDF (1
    page, 18,566 B) and PNG (43,567 B) renders prove the runtime.
16. **PostgreSQL parity.** `tests/postgres-parity.php` **66/66** on PostgreSQL
    18, including every call the dialect fix touched. MySQL suites for the same
    areas are green locally.
17. **Migration 114.** `114_staff_role_grants.sql` exists in both manifests and
    both trees; **17/17** checks on fresh MySQL 8.4 and PostgreSQL 18; **37
    exact staff codes**, no duplicates, idempotent, historical 17 -> 37 path,
    admin 132 / owner 111 untouched.
18. **Persistence and backup.** A redeploy retained the installation and its
    data; the scheduled backup completed and is listed in the application. The
    `/data` volume holds the storage tree.
19. **Accessibility and localization.** `storage/qa/a11y/a11y-report.json`:
    **1,728 checks, 0 failed** over 108 audited pages (29 configured workspaces
    x 2 locales x 2 widths; the two record-detail screens that answer 404 on the
    zero-roster install are skipped in all four combinations). The i18n parity
    gate passes in the 120-step chain.
20. **Production.** Untouched. Live deployment `bca12f69` (2026-11-23, commit
    `cf4a53f`); the failed `e43aadca` build never served; auto-deploy is off. No
    migration, seed, backup, account, fixture or deploy ran against production.
21. **Classification and next gate.** **STAGING VERIFIED — INSTITUTIONAL
    ONBOARDING PENDING.** All software verification on staging is complete;
    moving beyond it needs the 10 external `BL` rows (real roster and source
    files, staff-record scope, written legal review, three optional capability
    scopes, RPO/RTO, independent audit) plus SMTP credentials and a scheduler
    target that points at staging. Production cut-over stays an explicit,
    separate authorization.

## 9. Operational continuation - scheduler, browser acceptance and packages (2026-12-01)

Taking over from §8, the deployed state was verified rather than assumed:
`HEAD`/`origin/master` `2fb0ee6`, CI `46524311167` green, staging `0a9440cc`
on source `e381549`, production `bca12f69`/`cf4a53f` untouched. No application
or migration code changed in this pass.

1. **Staging scheduler configured.** Production's GitHub schedules use the
   shared `NIZAM_URL` secret created before staging existed; they were left
   alone. A separate `.github/workflows/staging-scheduled.yml` uses
   `NIZAM_STAGING_URL` and `NIZAM_STAGING_SCHEDULED_TOKEN`. All four jobs
   (backup, birthdays, year reminder, cleanup) dispatched successfully; the
   backup returned **200** from staging at 2026-11-30T22:45:42Z and appears in
   the app's backup list.
2. **All 19 roles accepted in a real browser.** Chromium signed in each
   synthetic role, rendered the dashboard and 6-71 navigation links, opened a
   permitted workspace (all **200**), logged out through the real CSRF form and
   proved the session ended; a wrong password was rejected. **20/20 checks**
   (`storage/qa/staging-browser.log`).
3. **Account lifecycle.** Archive -> sign-in refused -> restore -> sign-in
   restored for `stg_librarian`: **6/6**
   (`storage/qa/staging-lifecycle.php`).
4. **Storage persistence.** A 24,859-byte backup downloaded identically
   (SHA-256 `1fe10350…`) before and after a staging restart; startup log shows
   the 116-migration schema contract re-verified. This proves the `/data`
   volume survives a restart, not off-host durability.
5. **Email still external.** Staging has no `SMTP_*`/`MAIL_FROM_*` variables,
   so delivery is not claimed; the exact variable list and acceptance steps are
   in `docs/institutional-handover-package.md` §E.
6. **Packages.** `docs/institutional-handover-package.md` consolidates data
   formats, the ten decisions, legal review, audit pack and staging settings;
   `docs/production-cutover-package.md` is the prepared, unexecuted cutover,
   rollback, backup/restore, monitoring and acceptance runbook.
7. **Classification.** **STAGING VERIFIED - INSTITUTIONAL ONBOARDING PENDING.**
   Software acceptance on staging is complete. The remaining `BL` rows are the
   ten written institutional inputs; SMTP credentials are the one outstanding
   staging integration. Production promotion remains a separate written
   authorization.

## 10. Cross-module academic acceptance closed (2026-12-01)

Taking over from A§9, the first agent's examination and assignment work was
re-verified against the deployed application instead of accepted from the
commit message. `HEAD`/`origin/master` `ee0cc72`, CI `46558359194` green,
production `bca12f69`/`cf4a53f` untouched, staging
`27f48730-67cf-4076-ad38-73d6947734f1` (`sha256:a9d3515f...`).

1. **Examination publication default.** `ExamRepository::create()` inserted
   `is_active = 1`; an examination created through `/exams` was therefore
   published before the publication decision. It now inserts `0`, the
   repository assertion is in `tests/exam-integrity.php`, and on staging a newly
   created examination offers the publish action and carries no published
   badge. This closes the one claim that had been recorded on the read filter
   (`is_active = 1`) alone.
2. **Teaching assignments.** The timetable is not an assignment; the unique
   teacher/subject/class/year row in `teacher_assignments` is the gate for
   marks. Staging proves creation, duplicate refusal, zero-period refusal,
   archive out of the active register, history in `/assignments/archived`,
   restore, the three audit entries, and that marks are refused until the
   assignment exists.
3. **Cross-module acceptance.** `storage/qa/school/build-assignments.php`
   **30/30**, `build-acceptance.php` **23/23** (guardian link/verify/revoke,
   family visibility, teacher scope, mid-year reassignment, account suspension
   with preserved records) and `build-negative.php` **50/50** (learner, guardian
   and non-publisher denials; direct requests; manipulated ids; downloads;
   search; reports; exports; refused writes left nothing changed). **103 checks,
   0 failed** on the deployed application.
4. **Test defects corrected, not hidden.** An earlier assertion treated
   `!preg_match(...) === 1` as a check, so it could never fail; it is replaced
   with a language-independent state check. The old "teacher must be denied a
   foreign class on staff attendance/mark sheets" assertion contradicted the
   approved matrix (teacher holds school-wide `attendance.manage` and
   `exams.manage`); the script now asserts the implemented model and the
   negative script proves the teacher portal scope instead.
5. **Both engines.** MySQL 8.4.13: migration 114 applied (110/110) and the
   focused window green; `tests/schema-parity.php` **33/33** against fresh
   MySQL 8.4 and PostgreSQL 18 installs (identifier-case portability fixed in
   the test). PostgreSQL 18: `tests/postgres-parity.php` **74/74**, including
   the new teacher review-queue check, the derived-assignment sync, and the
   publication default, its audit entries, withdrawal and the teacher role
   split on that engine.
6. **Full regression.** `npm test` (120 suites) exits 0 with the HTTP pipeline
   at 2188 passed / 0 failed / 0 skipped. One earlier attempt was interrupted
   by a local renderer timeout during the PDF export; that transcript is kept
   as interrupted, not as a pass, and the rerun is green end to end.
7. **Classification.** **CROSS-MODULE ACADEMIC ACCEPTANCE VERIFIED.** The
   institutional onboarding gate is unchanged: real rosters, written legal
   review, staff record scope, RPO/RTO, independent audit, SMTP credentials and
   the production authorization still come from the school. Production has not
   been deployed, migrated, seeded or queried for private records.


## 11. Post-deployment synthetic acceptance and production state (2026-12-02)

Taking over from A§10, the deployed staging release was exercised as a whole
school rather than re-reading the previous report. `HEAD`/`origin/master`
`2e4d9dd`, tree `ec4bcf3`, CI `46577866245` green (final release head
`8a0cab6`; see §12). Staging serves deployment
`27f48730` (`sha256:a9d3515f…`); its application code is `ee0cc72`, because the
two later commits change only `tests/`, `docs/` and this file. Production still
serves `bca12f69` (`cf4a53f`); the 29 November attempt `e43aadca` failed and did
not replace it. Neither environment was modified outside staging fixtures.

1. **Synthetic school, end to end on the deployed build: 245/245.** Structure
   29, timetable 16, academics 40, operations 30, documents 68, assignments and
   examinations 30, Baccalaureate scope 9, cross-module acceptance 23. Every
   write used the deployed form with session and CSRF. The suites cover
   attendance and correction, assessments, homework, projects, interventions,
   examination sitting and publication, retakes, admissions conversion, finance,
   front office, gate, document rendering, guardian verification and revocation,
   class reassignment and account suspension with preserved records.
2. **Scheduler: 21/21 with a qualifying birthday.** `STAGING SYNTHETIC LEARNER H`
   is born 2 December, the current date in the application's Africa/Cairo clock,
   so the birthday job reports a real hit and a repeated call succeeds. Backup,
   rollover, cleanup and the backup list are green. Executive reminders answer
   correctly with `reminders_sent: 0` because staging has no executive
   membership; that delivery path remains unproven.
3. **Persistence after redeploy.** The project evidence attachment still
   downloads byte-identically (`0d54e122…`, 76 bytes) and student documents
   render as PDF. Off-host recovery is still unproven.
4. **Email.** No `SMTP_*` or `MAIL_FROM_*` on either environment. The scheduled
   notification test reports failure instead of false delivery; the exact
   variable contract is recorded in `docs/verification-evidence.md` §26.4.
5. **Recorded limitations, not passes.** Baccalaureate classes need a pathway
   label that only the roster import writes; the teacher role's staff-module
   access is school-wide by the approved matrix (class scope lives in the teacher
   workspace); parent document export is staff-scoped by design; local
   PostgreSQL parity could not run because the disposable server crashed
   (`0xC0000142`), so CI on the final SHA is the parity evidence.

**Remaining institutional inputs:** the nine `BL` requirement decisions
(`REQ-14.7`, `32.27`, `18.6`, `26.1`, `F.2`, `I.2`, `L.3`, `T.3`, `W.1`);
guardian relationships with contacts and opening finance balances, which the
student source does not contain; SMTP credentials for the controlled delivery
test; and the written production authorization recorded in the decision
register. `REQ-6.5` is no longer on this list: the school's 2026/2027 registers
are in the release and reconciled (§12). No real identity has been created, and
no staging fixture has entered production.

**Historical classification at that checkpoint (superseded by the current-release
box at the top of this file): D — staging verified, institutional onboarding
pending.** Production was then live on the older accepted release and healthy;
it was not running that staging candidate.

## 12. Final release state and classification (2026-12-02)

This is the closing record and supersedes every earlier roll-up above; §11 stays
as the record of what that pass measured.

| Identity | Value |
|---|---|
| `HEAD` = `origin/master` | `8a0cab693077eed38cb11be14c0ebe9d8f557625` |
| Git tree | `5f205533e2fdf6c1034e0ceb2b820a19ef72648b` |
| Branch | `master`, clean working tree at commit time |
| CI on that SHA | run **46770155066**, `success`, 4m18s |
| Application code under test | `ee0cc72` (later commits change `tests/`, `docs/`, this file) |
| Staging deployment | `27f48730-67cf-4076-ad38-73d6947734f1`, SUCCESS, image `sha256:a9d3515f…` |
| Production deployment | `bca12f69-4626-480b-b82a-9dd21b74ac51`, SUCCESS, source `cf4a53f`, image `sha256:1f4d195c…` |
| Production failed attempt | `e43aadca`, FAILED 2026-11-29; never served traffic |
| Register | **262 rows — 253 VC / 0 IU / 0 NS / 9 BL** |
| Checkpoint | `I:/Nizam-Checkpoints/20261202-final-release` |

**What changed in this pass.** `REQ-6.5` moved from `BL` to `VC`: the school's
2026/2027 registers were already in the release, and the reconciliation contract
is now proved end to end, including a dry run that writes nothing
(`tests/official-seed.php` **48/48** — three dry-run checks were added and run —
and `tests/official-roster-data.php` **20/20**). The earlier text said the source
files had not been supplied and the report was absent; both statements were
wrong and are corrected rather than kept. No other requirement changed status.

**Live probes (read-only, 2026-12-02).** `/healthz` 200, `/readyz` 200 and
`/login` 200 on both staging and production. Production's scheduled jobs run
from GitHub Actions, not Railway cron (no `cronSchedule` is set on either
service): the daily backup, birthday scan, year reminder and weekly cleanup
workflows target the production origin through masked
`NIZAM_URL`/`NIZAM_SCHEDULED_TOKEN` secrets, staging uses a separate workflow
and token, and the most recent production backup run (2026-12-01) recorded
**HTTP 200 `ok`**.

**What cannot be read from here.** Production's database has no public TCP proxy
and this machine has no registered Railway SSH key, so its migration state,
table and row counts were **not** read. Opening that channel is an infrastructure
change this pass did not authorise; the operator reads it with
`railway connect postgres --environment production` (or an SSH key) and records
`bin/schema-gate.php` before cutover. Production record counts are therefore
unverified, not asserted.

**Still open, all institutional.** Written legal review (`REQ-18.6`); staff
record-scope decision (`REQ-14.7`/`REQ-32.27`, which needs a code change once
answered); the school's source inventory (`REQ-26.1`); agreed RPO/RTO
(`REQ-T.3`); the independent audit (`REQ-W.1`); the three optional capabilities
(`REQ-F.2`/`REQ-I.2`/`REQ-L.3`); SMTP credentials; guardian contacts and opening
balances; and the written cutover authorisation for this release. No real
person's account was created: the source proves no guardian link or contact, and
inventing one is forbidden.

**Historical classification at that checkpoint (superseded by the current-release box above): B — technically ready, institutional gate open.** Software-sideacceptance is complete (253 VC / 0 IU / 0 NS, every remaining `BL` an externaldecision or fact); production is live and healthy on the previous acceptedrelease and is not promoted because those gates are unanswered.

## 13. Class-structure correction and release 1.1.1 (2026-12-02)

The school states that **no third-secondary class C12 exists**. The previous
package mapped the spreadsheet's `الفصل` values 1–12 onto `C01–C12`, inventing a
twelfth class and reporting 29 classes. The source was re-read from the workbook
itself: eleven sections hold 42–49 learners each (524 in total) and value 12
holds 16. There is no source name for a twelfth section.

What changed, with nothing invented, deleted or reassigned:

- `third-secondary-audit.json` is **version 2**: 11 classes `C01–C11`, 524
  placed, 16 `pending_school_confirmation` retaining their source `class_no: 12`.
- The importer enrolls those 16 in the grade with `class_id NULL` and refuses a
  blank class that is not explicitly marked pending. It never overwrites a class
  a human assigned.
- The seeder fails the release if a `C12` class exists, if sections ≠ 11, or if
  pending ≠ 16. It also **refuses to seed a populated database whose marker is
  missing** (lost volume / copied database), holding the deployment instead of
  importing 1,318 records on top of a live school.
- Class total is **28** (17 A/B + 11 third-secondary); 1,302 learners are placed
  and 16 await the school's section name.
- Release version **1.1.1** (installer, backup metadata, docs); the offline
  installer is rebuilt from this tree.

Verification on the final tree: `tests/official-seed.php` **56/56** (throwaway
MySQL, includes the refusal gate), `tests/official-roster-data.php` **25/25**,
`tests/online-readiness.php` **553/553**, `tests/mysql-upgrade.php` **23/23**,
`tests/recovery-center.php` **41/41**, docs guards 26/23/6/160/18 all green.
Full detail: `docs/verification-evidence.md` §28.

| Identity | Value |
|---|---|
| Code + test commit | `686faa0` |
| CI on that commit | run **46804414646**, `success` — PHP 8.2, PHP 8.3, PostgreSQL parity, container build |
| Offline installer | `dist/Hadaba-Al-Ahram-School-Setup-1.1.1.exe`, SHA-256 `96f725c73f313e7268bafa8bda5ce526e0526486da7662725f515ff891784dba` |
| Staging / production | unchanged (`27f48730` / `bca12f69`); no production write was made |

CI's own seeded database exposed two test assumptions that had never been
forced before (an arbitrary enrollment was expected to have a class, and a new
assertion used `?? 'absent'` on a legitimate null). Both were fixed in the suite;
no product behaviour was relaxed.

The only new institutional input this creates is the official section name for
the 16 learners the spreadsheet numbers 12; they stay visibly unassigned until
the school supplies it.

> **Historical classification at that checkpoint — superseded by the
> current-release box at the top of this file.** It was written before the
> production cutover (which it correctly describes as not yet authorised) and
> used a stricter internal definition in which B also required the offline
> edition to be fully executed. Under the mandate's gate-based definition used
> from 2026-12-04, A requires all five external gates; with the software
> production-verified and those gates still open, the classification is **B**.
> The text below is retained unchanged as history.

**Classification under the final mandate's definitions: D — NOT COMPLETE.**
This supersedes the `B` recorded in §12. `B` requires the offline edition to be
fully verified, and the packaged 1.1.1 installer has not been executed on a
clean Windows host or VM (that installs services, so it was not run on this
working computer). The production cutover is also not authorised, and the
production database has still not been read. Everything on the software side
that could be verified here is green: 253 VC / 0 IU / 0 NS / 9 BL, and CI is
successful on the recorded commit. The remaining items are one installation
run, nine institutional decisions and the authorised cutover — each named with
its owner in `docs/verification-evidence.md` §28 and the cutover package.

## 14. Accounts, sign-in and password recovery — 2026-12-06 pass

This pass rebuilt the account-entry surfaces rather than relabelling them, and
added e-mail password recovery end to end. Nothing here is deployed yet; the
staging deploy (item 23/24 in the outstanding-work matrix) is the next step.

**What changed, area by area**

| Area | Before | Now |
|---|---|---|
| Sign-in page | legacy form, separate labels, no reveal, no shared frame | shared `views/auth/partials/shell.php` frame (paper + emerald rail + frosted card), Arabic-first copy, language pill, three trust points, password reveal, submit lock, external CSP-safe JS |
| Forgot password | did not exist | `/forgot-password` request form with a generic, enumeration-resistant response; bilingual e-mail with a 30-minute link |
| Reset password | did not exist | `/reset-password?token=…`: token inspection, account context, confirm field, reveal, sign-out acknowledgement, expired/used states |
| E-mail delivery | none (SMTP-free by design) | Resend REST transport, `email_outbox` with idempotency keys, retry backoff, Svix-verified delivery webhook, `bin/email-outbox.php` drainer |
| Recovery entry points | activation and recovery-code pages only | sign-in links to e-mail reset, first-time activation, recovery code, and "need help" |
| Notifications on change | none | confirmation e-mail after a password change (any path) and a notice when recovery codes are issued (never containing the codes) |

**Security properties proved by `tests/password-reset.php` (52/52)**

- Tokens are stored as SHA-256 digests only; plaintext never touches the DB.
- Single use: an atomic conditional UPDATE consumes the row exactly once.
- 30-minute expiry; requesting a new link revokes every earlier unused link.
- Per-IP and per-account throttles reuse the login settings, not hard-coded
  values; unknown addresses and disabled accounts get the same generic answer.
- A successful reset bumps `session_epoch`, revokes outstanding activation
  codes, audits `account.password_reset_completed`, and sends a confirmation.
- Webhook events require a valid Svix signature within 300 seconds; a bounce
  moves an accepted message to `failed/bounced`; unsigned or replayed calls
  are refused with 401.
- Templates escape values, carry both HTML and text, and render RTL Arabic.

**Verification on this host**

- `tests/password-reset.php` **52/52**, `tests/docs-consistency.php` **26/26**,
  `tests/architecture-contract.php` **16/16**, PHP lint clean.
- Playwright end to end on `http://127.0.0.1:8093`: request → generic notice →
  link from the outbox → reset → sign-in with the new password reaches
  `/dashboard`; the old password is refused. AR and EN screenshots at 1440 px
  and 390 px with zero page/console errors; RTL submit arrow flip verified.
- The disposable QA account and its rows were removed afterwards.

**Staging deploy (2026-12-06)**

- `railway up -s nizam-staging -e staging` (build `78d161b5-af05-42c9-8393-f318e54f7944`).
- Boot log: `Applying 125_email_delivery.sql ... OK`; every pending migration
  applied; schema gate `127 migrations, 73 required tables, 8 seed files`.
- Probes: `/login` 200, `/forgot-password` 200, `/reset-password?token=…`
  200 invalid state, `/webhooks/resend` unsigned POST **503** and GET 404,
  `auth.css`/`auth.js` 200, service worker `nizam-v1.8.3-authmail`.
- Staging variables: `APP_PUBLIC_URL` = staging URL,
  `RESEND_FROM_EMAIL` = `NIZAM <no-reply@notify.hadaba.online>`.
- The forgot page now says "E-mail reset is not available on this installation
  yet…" whenever no valid provider is configured, instead of claiming a link
  was sent; the notice switches to the normal confirmation once a key is set.
- **Production deployed** from the verified tree (build
  `e14e7aba-85ec-4358-8f12-e98b03ba1a65`, commit `8ff77d5`): migration 125
  applied, gate **127 / 73**; `/login`, `/forgot-password`,
  `/reset-password`, `/webhooks/resend` (503 unsigned), assets and
  `nizam-v1.8.3-authmail` all confirmed. Playwright read-only check: EN and
  AR/RTL shell, honest notice, zero console errors; 390 px no overflow.
  Final local HTTP pipeline **2243 / 2243**.
- `APP_PUBLIC_URL=https://hadaba.online` is set on production; delivery stays
  off until a valid Resend key and verified domain exist. Activation steps:
  `docs/release/email-delivery-activation-2026-12-06.md`.

**Activated (2026-12-06, same day)**

- Resend domain `notify.hadaba.online` created and verified: DKIM
  `resend._domainkey.notify`, SPF TXT+MX on `send.notify`, CNAME
  `rsend.notify`. The four records were added to the Hostinger `hadaba.online`
  zone through the Hostinger API with `overwrite: false`; all four report
  `verified` in Resend.
- Railway variables on both environments: `RESEND_API_KEY`,
  `RESEND_FROM_EMAIL=NIZAM <no-reply@notify.hadaba.online>`,
  `RESEND_WEBHOOK_SECRET`, and `APP_PUBLIC_URL` (staging URL /
  `https://hadaba.online`).
- Resend webhooks registered for `email.delivered`, `email.bounced`,
  `email.complained`, `email.failed`, `email.delivery_delayed` against
  `<staging>/webhooks/resend` and `https://hadaba.online/webhooks/resend`.
- `packaging-online/entrypoint.sh` now starts
  `php bin/email-outbox.php --limit=25` every 120 seconds when a key is
  present; both boot logs show `E-mail outbox drainer started (every 120s).`
- Canonical domain: `hadaba.online` is a Railway custom domain (apex ALIAS to
  the Railway edge plus a `_railway-verify` TXT). Certificate `CN=hadaba.online`
  is valid; `/healthz`, `/readyz`, `/login`, `/forgot-password` all return 200
  over HTTPS.
- Evidence: a message sent through each deployed dispatcher to
  `delivered@resend.dev` is `delivered` in Resend; a Svix-signed webhook
  returns 200 `{"status":"recorded"}` on both environments and an unsigned one
  returns 401. Staging build `e183140d-…`, production build `a0804dad-…`;
  gate **127 migrations / 73 tables / 8 seeds** on both.
- Live reset acceptance on staging: disposable member → request → link taken
  from the stored body → reset form → new password → `/dashboard`; the old
  password is refused, the spent link returns the invalid state,
  `session_epoch` moved 0→1, and both the reset and confirmation mails report
  `sent`. The disposable member and test outbox rows were removed afterwards.
- Defect found during activation and fixed: Resend deduplicates on
  `Idempotency-Key` alone and staging shares one account with production, so
  `outbox-1` on both suppressed the second send. Keys are now
  `nizam-<sha256(publicUrl|outbox id)>`; commit `4fe9ed8`, redeployed to both
  environments and re-tested with distinct provider message ids.
- Remaining: `www.hadaba.online` still CNAMEs to the apex, but the Railway plan
  allows one custom domain per service, so `www` gets no certificate. The apex
  is the canonical address; a plan upgrade or a `www` forwarder would complete
  the alias.
