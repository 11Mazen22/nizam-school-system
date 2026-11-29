# Handoff - Nizam working state

Canonical architecture and measured inventory: `docs/developer_guide.md`; its
counts are regenerated from the live tree and database by
`tests/docs-consistency.php`.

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
- Real school data: 1 318 students, 38 teachers, 29 classes. **Read-only for
  this work.** Fixtures only in disposable DBs. The canonical, measured
  inventory (133 permissions, 188 base tables, 96 controllers, 89 repositories,
  252 GET + 413 POST routes, 71 sidebar destinations, 19 roles) is generated by
  `tests/docs-consistency.php` into `docs/developer_guide.md`; quote that, never
  a copy.

## 3. What was actually done in this pass

> **Historical record.** Items 1–5 below describe the earlier reconstruction pass
> and are kept as an audit trail; their figures (register roll-up, HTTP count,
> migration totals) were true at that moment. The **current** measured state is:
> register **251 VC / 0 IU / 11 BL / 0 NS over 262 rows**, HTTP suite **2 181
> passed, 0 failed, 0 skipped**, 665 registered routes and the canonical
> inventory in `docs/developer_guide.md` (133 permissions, 188 base tables,
> 96 controllers, 89 repositories). `tests/docs-consistency.php` and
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
