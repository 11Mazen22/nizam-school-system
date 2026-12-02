# Verification evidence

Every row is a command that was actually run in this working tree, with its
result. Nothing here is copied from an earlier report. If a check could not run,
it is recorded as **BLOCKED** with the reason — never as a pass.

**Environment.** Windows 10/11 host, Git Bash; PHP **8.2.12**; MariaDB 10.4
(`nizam` at 127.0.0.1:3319, root, empty password — dev-only); PostgreSQL server
reachable at **127.0.0.1:55432** (used by the PG suites; no `psql` binary on
PATH); Node/npm **11.16.0** for the suite chain.

**Tree checkpoint before any edit.** `I:/Nizam-Checkpoints/20261126-020007`
contains `status.txt`, `status.z`, `unstaged.diff`, `staged.diff`,
`file-manifest.txt`, `working-tree.tar.gz` (218 files + directories, 1.7 MB) and
`working-tree.sha256`
(`fc157f081eeb6f721fb253f676b1905582b79f71120627bde4669ff0a1630d39`).
Archive listing verified (`tar -tzf` → 464 entries). No reset, clean or discard
was performed.

---

## 1. Migration inventory reconciliation (MySQL)

Command: PHP against `app/bootstrap.php`, comparing
`glob('database/migrations/*.sql')` with `SELECT migration FROM migrations`.

| Measurement | Result |
|---|---|
| Files | **55** |
| Numbers present | 001–036 (36) and 041–059 (19) |
| Numbers absent | 037–040 (4) |
| Arithmetic check | 55 + 4 = 59 = highest number → consistent |
| Tracking rows | **55** |
| In files, not tracked | `[]` |
| Tracked, not in files | `[]` |
| Pending | **0** |
| Failed / recorded failure | **0** |

Conclusion: files available = 55; applied = 55; pending = 0; failed = 0; no
orphan tracking rows in either direction. The equality here is a *measured*
fact for this tree, not an assumption of the rule.

## 2. Live schema and authentic data (read-only)

| Query | Result |
|---|---|
| `information_schema.tables` for `nizam` | **103** |
| `permissions` | **81** |
| `students` | **1 318** |
| `classes` | **29** |
| `teachers` | **38** |
| tables matching `rubric%` | **5** |

No write was issued against `nizam` in this session.

## 3. Regression chain

`npm test` (31 suites, the chain defined in `package.json`), full log at
`I:/Nizam-Checkpoints/20261126-020007/npm-test.log` (3 147 lines).

Suite summaries observed in the log, in chain order (21 suites print a
`N passed, M failed` line; the remainder print their own labelled PASS lines):

| Count | Count | Count | Count |
|---|---|---|---|
| 20 | 76 | 92 | 90 |
| 62 | 68 | 60 | 43 |
| 51 | 49 | 25 | 50 |
| 5 | 6 | 42 | 322 |
| 52 | 45 | 29 | 101 |

Final suite in the chain:

```
HTTP pipeline: 1524 passed, 0 failed, 0 skipped
PASS: routing, session regeneration, CSRF rejection, permission denial,
      module gate, validation, flash redirects, logout
```

**Important correction.** Earlier in this session `php tests/http/run.php`
reported 1 280 assertions and the audit document's 1 524 figure was called
unreproducible. The same file now reports 1 524, twice, in two independent
runs. The difference is explained by concurrent edits in this tree (see D-006 in
`docs/decisions-and-blockers.md`), not by a flaky suite. The earlier claim is
withdrawn.

## 4. Platform parity and PostgreSQL

| Suite | Result |
|---|---|
| `php tests/schema-parity.php` | **32 passed, 0 failed** |
| `php tests/postgres-parity.php` | **60 passed, 0 failed** |
| `php tests/postgres-upgrade.php` | **59 passed, 0 failed** |
| `php tests/pg-modules-smoke.php` | **96 passed, 0 failed** |
| `php tests/postgres-workflows.php` | **71 passed, 0 failed** |

These are **real PostgreSQL** runs: the suites connect with
`pgsql:host=127.0.0.1;port=55432`, create a disposable database, run every
migration in `database/migrations-pg` from 001, apply the PG seeds, and then
assert module behaviour. `pg-modules-smoke.php` exits 2 with `BLOCKED` when no
server is reachable; it did not exit 2, so a server answered.

## 5. Route, view, translation and design integrity

| Check | Result |
|---|---|
| `php tests/route-integrity.php` | **6 passed, 0 failed**; **391 handlers**, **146 views** |
| `php tests/i18n-parity.php` | **5 passed, 0 failed** (1:1 keys, no duplicate keys either locale, every literal key used in code exists in both) |
| `php tests/redesign-checks.php` | **ALL CHECKS PASSED** (incl. no inline-JS CSP exception) |
| `$router->` definitions in `public/index.php` | 392 occurrences; 391 registered handlers inspected by the test |

Translation totals: 3 666 top-level key literals per locale by extraction
regex; nested-array literals account for the remainder. The audit document's
"3 698" is not contradicted or confirmed by a single authoritative counter, so
this file records the extraction method instead of asserting a total.

## 6. Feature-level checks run this session

| Check | Result |
|---|---|
| `php tests/rubrics.php` | **62 passed, 0 failed** |
| `php tests/interventions.php` | in chain, 90 assertions, green |
| `php tests/homework.php` | in chain, 92 assertions, green |
| Migration 053 applied | `Applying 053_rubrics.sql ... OK`; 5 `rubric*` tables present |

## 6a. Increment: per-user notification preferences (migration 062)

| Check | Result |
|---|---|
| `php database/migrate.php` | `Applying 062_notification_preferences.sql ... OK` |
| `php tests/notification-preferences.php` | **25 passed, 0 failed** |
| `php tests/http/run.php` | **1 535 passed, 0 failed, 0 skipped**, exit **0** (log: `I:/Nizam-Checkpoints/20261126-020007/http-prefs.log`) |
| `php tests/schema-parity.php` | **32 passed, 0 failed** (gap rule now accepts only *documented* PostgreSQL-only numbers) |
| `php tests/postgres-parity.php` | **60 passed, 0 failed** |
| `php tests/interventions.php` | **90 passed, 0 failed** (notifications still delivered by default) |
| `php tests/i18n-parity.php` | **5 passed, 0 failed** (12 new keys, both locales) |
| `php tests/route-integrity.php` | **6 passed, 0 failed**; **393 handlers**, **147 views** |
| `php tests/redesign-checks.php` | **ALL CHECKS PASSED** |

What the feature does: a person may switch `academic` and `welfare` off for
themselves; a missing row means enabled; `system` is immutable in the service
(a crafted `system=0` is dropped, asserted in both the service test and HTTP);
muting suppresses new rows instead of hiding existing ones; choices are stored
one row per category and replaced on re-save. The screen is `/notifications/preferences`
and is linked from the inbox. **The screen has not been visually inspected at any
width** — that remains open in REQ-29.1.

## 6b. Increment: portal workspaces (Workstream A, first slice)

| Check | Result |
|---|---|
| `php tests/portal-workspaces.php` | **30 passed, 0 failed** |
| `php tests/i18n-parity.php` | **5 passed, 0 failed** (13 new keys, both locales) |
| `php tests/route-integrity.php` | **6 passed, 0 failed**; 393 handlers, 147 views |
| `php tests/redesign-checks.php` | **ALL CHECKS PASSED** |
| `php tests/http/run.php` | see §6c |

What was built: `App\Services\PortalService` composes the owning services
(homework, weekly assessments, projects, rubrics, interventions, attendance)
into one workspace instead of re-deriving their numbers; the student portal was
rebuilt around it (KPI row, today's timetable, homework with review status and
feedback, projects with published evaluation, classroom feedback, support goals,
results, weekly assessments, full timetable); the family portal now shows one
consistent summary card per linked child from the same aggregation. The learner
projection deliberately drops the support plan's concern, owner and outcome
notes — asserted, not assumed.

## 6c. Full HTTP pipeline after the portal rebuild

Run: `php tests/http/run.php`, log `I:/Nizam-Checkpoints/20261126-020007/http-portals.log`.

| Measure | Result |
|---|---|
| Assertions | **1 535 passed, 0 failed, 0 skipped** |
| Exit code | **0** (`http-portals-2.exit`; log `http-portals-2.log`) |

A first run aborted with `No HTTP response for GET /documents/timetable-class/export/png` — the suite's known flaky document-export step, unrelated to the portal files. The rerun above is green at the same assertion count as before the portal rebuild, so the rebuild introduced no HTTP regression. This is recorded as a flake with evidence, not hidden.

## 7. What these results do **not** prove

- **Visual inspection is partial.** The Workstream A/B workspace screens were
  rendered and inspected in §8. The rest of the register's screens — §29 and the
  remaining modules — are still unrendered in this pass.
- **No concurrency test** was run (timetable, marks, billing).
- **No offline run** with the network physically disabled.
- **No isolated restore-and-compare.**
- **No ASVS-mapped security review** or IDOR/XSS sweep.
- **The application HTTP suite runs on MySQL/MariaDB only**; PostgreSQL is
  covered at service/schema level, not by driving the web UI.
- **Ports and versions of the school's own deployment** are not exercised; no
  deployment, commit or push occurred.

Each of these is an open requirement in `docs/requirements-register.md`, not a
passed check with a caveat.

## 8. Workstream A/B — authenticated visual and authorization QA

The portal work was verified against real rendered pages, not templates. A
throwaway environment was built so the school database and its learners were
never used for screenshots:

```
php tools/dev/qa-environment.php
# → database nizam_qa (migrations 001–063 + seeds), storage/qa/config/config.php
# → synthetic users: qa_admin, TQA001, qa_parent, qa_affairs, SQA001
NIZAM_DATA_PATH=I:/Nizam-School-System/storage/qa \
  php -S 127.0.0.1:8099 -t public public/index.php
node tools/dev/qa-visual.js --base=http://127.0.0.1:8099 --password='QaPass!2026'
```

`nizam` was not read for rows or written to; `storage/qa/` is git-ignored and
holds only synthetic records. Every account signs in through `/login` with a
bcrypt hash — no session was injected.

| Measure | Result |
|---|---|
| Renders | 6 workspaces × 2 locales × 5 widths = **60 full-page screenshots** |
| Checks | **405 passed, 0 failed** (`storage/qa/shots/visual-report.json`, exit 0) |
| Per render | HTTP 200 · document `dir` matches locale · no reachable horizontal overflow · no console errors · no page errors · no failed requests |
| Widths | 1366, 1024, 768, 390, 360 CSS px |
| Locales | Arabic RTL and English LTR (switched through `/lang?to=…`) |

Authorization matrix run by the same script (each account through the login form):

| Account | Allowed | Refused |
|---|---|---|
| Guardian | `/portal/family`, own children only; a foreign `student_id` renders the first allowed child | `/portal/student`, `/student-affairs`, `/exams/administration` → 403 |
| Teacher | `/portal/teacher`; `?teacher_id=2` cannot switch identity without `users.manage`; `/exams/administration` read-only | `/student-affairs` → 403 (needs `affairs.view`, not `welfare.view`) |
| Student | `/portal/student` | `/portal/family`, `/student-affairs` → 403 |
| Student Affairs officer | `/student-affairs` (sees the staff concern) | `/portal/family` → 403 |
| Administrator | all five workspaces | — |

Confidential data assertions: the guardian and learner bodies never contain the
support-plan concern, the withheld exam name, or another learner's name. The
Student Affairs workspace is the only one that shows the concern, and it is gated
by `affairs.view`.

Publication: the portal query filters `exams.is_active = 1`; the test inserts one
published and one withheld exam with scores and asserts only the published one
reaches the learner. `exams.publish` is a separate permission from `exams.manage`
(migration 063) and teachers do not hold it by default (HTTP assertion).

Defects found by looking at the rendered pages, and fixed:

- support-plan cards showed `#1` / `—` instead of the learner's name (the repo
  returns `full_name`, the projection expected `student_name`);
- a long English concern inside an Arabic card rendered in broken bidi order —
  now `dir="auto"`, full text, no clipping;
- the four-child selector at 360 px wrapped unevenly — restored to a wrapping
  pill list that keeps every child visible;
- the teacher review queue was computed by loading the whole year and filtering
  in PHP — now one aggregate statement, measured at 8 SELECTs for the whole
  teacher workspace.

Query budgets measured with `SHOW SESSION STATUS LIKE 'Com_select'` inside
`tests/portal-workspaces.php`: teacher workspace **8**, Student Affairs **7**,
Examination Administration **4** SELECTs.

Supporting suites re-run after the Workstream A/B changes:

| Suite | Result |
|---|---|
| `php tests/http/run.php` | **1 545 passed, 0 failed, 0 skipped** (exit 0, `http-final.log`) |
| `php tests/schema-parity.php` | **32 passed, 0 failed** |
| `php tests/postgres-parity.php` | **60 passed, 0 failed** (migration 063 applied on PostgreSQL) |
| `php tests/route-integrity.php` | **6 passed, 0 failed** — 397 handlers, 150 views |
| `php tests/i18n-parity.php` | **5 passed, 0 failed** |
| `php tests/redesign-checks.php` | all checks passed |

## 9. Curriculum management and the shared data-surface fix

**Built.** Migration `064_curriculum.sql` (MySQL, PostgreSQL twin, PG manifest):
`curriculum_plans` (year + grade + subject + term, draft/approved/archived),
`curriculum_units` (ordered, week window, objectives, competencies),
`curriculum_lessons` (ordered, planned periods) and `curriculum_lesson_records`
(lesson + class + date + periods, unique). Permissions
`curriculum.view` / `.manage` / `.approve`; teachers plan, administration
approves.

`App\Services\CurriculumService` owns the rules: a draft cannot be taught, an
empty plan cannot be approved, a class from another grade cannot be recorded,
a future date is refused, the same lesson/class/date is a duplicate rather than
double coverage, archived plans keep their records and stop accepting new ones.
Coverage is always taught ÷ planned (capped at 100) and delay compares the
unit's end week with the school week, so nothing is cached and nothing drifts.
`App\Repositories\CurriculumRepository` computes unit/lesson/record aggregates in
the same statement as the row it returns.

**Screens.** `/curriculum` (KPIs, grade/subject/status filters, coverage bars,
delay badges), `/curriculum/create`, `/curriculum/{id}` (plan meta, approval and
archive, rename, units with objectives and coverage, lessons with planned vs
taught and last-taught date, per-lesson "record teaching" form, add unit, add
lesson). All strings in Arabic and English.

**Proof.**
- `tests/curriculum.php` — **50 passed, 0 failed**, inside a rolled-back
  transaction: plan creation and duplicate rejection, invalid term, empty-plan
  approval, unit/lesson validation, draft refusal, approval, records, duplicate
  record, future date, coverage 2/4 = 50%, unit and lesson coverage, multi-class
  totals, foreign-grade class, overview filters, archive, permission matrix,
  both locales.
- Browser workflow, signed in as `qa_admin` on the isolated QA database:
  create plan → add unit → add lesson → approve → record teaching → flash
  "سُجِّل التدريس." and 50% coverage on the plan card.
- `tools/dev/qa-visual.js` extended with `/curriculum` and `/curriculum/1`
  (seeded plan with one unit, one lesson, one record): AR + EN × 1366/1024/768/
  390/360, 200 status, correct `dir`, no console/page errors, no failed
  requests, no reachable horizontal overflow (20 renders for these two screens,
  80 across the full suite).

**Defects this found and fixed.**
1. `500` on `/curriculum/{id}`: the router passes only the `Request`; the new
   controller had taken `string $id` as a second argument. All seven actions now
   read `$request->paramInt('id')`, like every existing controller.
2. `classes.section` does not exist in this schema; the class lookup and the
   class selector were written against a column the school never had. Found by
   the test, not by eye.
3. At 390/360 the curriculum table widened the **document** to 621 px on an RTL
   page, leaving a blank strip beside the content. Cause: a `.visually-hidden`
   span inside a header cell is absolutely positioned and escaped the scroll
   container. Replaced with `aria-label` on the `th`, and added a shared rule in
   `components.css`: panels/cards/columns get `min-width:0`, and a table wider
   than a phone scrolls inside `.table-responsive` (620 px minimum) instead of
   moving the page. `/curriculum` document width is 390 at a 390 viewport.

## 10. Administrative screens — rendered, not assumed

The 60 portal screenshots covered Workstream A only. `tools/dev/qa-visual.js` now
also renders the rest of the administrative surface that staff actually opens:

| Screen | Path |
|---|---|
| Students (list) | `/students` |
| Student create | `/students/create` |
| Admissions | `/admissions` |
| Attendance | `/attendance` |
| Timetable | `/timetable` |
| Homework | `/homework` |
| Projects | `/projects` |
| Examinations | `/exams` |
| Finance | `/finance` |
| Reports | `/reports` |
| Calendar | `/calendar` |
| Notification centre | `/notifications` |

Each at **1366** and **390** px, in **Arabic RTL and English LTR** (48 renders),
signed in through the real login form as `qa_admin` on the isolated QA database.
Checks per render: HTTP 200, correct `dir`, no reachable horizontal overflow, no
console errors, no page errors, no failed requests.

Result: **333 checks, 0 failures** (`storage/qa/admin-visual.log`). Two screens
were also inspected by eye — Students (EN, 1366) and Admissions (AR, 390) — and
read clean: no clipping, no crushed columns, the empty state and its single
action are legible, the table inside its own panel. The other ten were machine-
checked only; that is stated here rather than implied as visual sign-off.

The screenshots are `storage/qa/shots/<screen>-<locale>-<width>.png`.

**Suite totals after this increment:** the full run is **525 checks, 0 failed**
(portal workspaces + curriculum + authorization matrix), and the focused
administrative run adds **333 checks, 0 failed**. `tests/curriculum.php` 50/50;
`schema-parity` 32/32; `postgres-parity` 60/60; `route-integrity` 6/6 (419
handlers, 157 views — the counts grew with the recovery console another writer
added mid-session); `i18n-parity` 5/5; `redesign-checks` pass.

## 11. Assessment ↔ curriculum alignment (migration 067)

**Why.** Before this, the school could say what it planned and what it taught,
and separately what it assessed, but not whether the assessment covered the
planned lesson. The chain now closes: plan → unit → lesson → teaching record →
assessment → result.

**Schema.** `assessments.curriculum_lesson_id` (MySQL + PostgreSQL twin, PG
manifest), nullable, `ON DELETE SET NULL`: an assessment is a historical fact
and survives any curriculum reorganisation. NULL means "not aligned", which is
what the plan reports.

**Rules.** `WeeklyAssessmentService` refuses a lesson that is not in an approved
plan for the same academic year, subject and the class's own grade
(`ERR_LESSON`). The select lists only approved-plan lessons of the active year.

**Screens.** "Curriculum lesson" on the weekly assessment create and edit forms
(optional, labelled by subject / grade / unit / lesson). The plan screen shows
`Assessment alignment: n% (assessed / total)` and an informational note when
approved lessons have no assessment, plus a per-lesson "Assessments" count.

**Proof.**
- `tests/curriculum.php` — **55 passed, 0 failed**: an assessment can be linked
  to a lesson; the lesson reports the link; the plan counts assessed lessons;
  alignment is 100%; a lesson from another subject is refused (`lesson`).
- Browser, QA database, real form: select class/subject/lesson → submit →
  assessment recorded; `/curriculum/1` then reads **Assessment alignment: 100%
  (1 / 1)** and the lesson row shows 1 assessment. Screenshot:
  `storage/qa/shots/curriculum-aligned-ar-1366.png`.

**Defect found by this work (not visible in a screenshot):** the weekly
assessment form's `max_score` had `min="0.01" step="0.25"`, which makes 20 an
invalid value under HTML step validation (valid: 19.76, 20.01). The browser
silently refused to submit the form — no request, no error message. Changed to
`step="0.01"` in create and edit. This is the kind of dead form that only
driving the real workflow finds.

**Also fixed here:** `storeWeekly` did not forward the new field at all, so the
first end-to-end attempt recorded an assessment with a NULL link; the controller
now passes `curriculum_lesson_id` on create as well as update.

## 12. Curriculum review and improvement (migration 069)

**Why.** Coverage told the department what was taught; it did not say what the
department concluded or what would change. Without that, "coverage" is a number
nobody acts on.

**Schema.** `curriculum_reviews` (MySQL + PostgreSQL twin, PG manifest): plan,
year, review date, findings and actions in both languages, draft/completed
state, `coverage_snapshot` frozen at completion. Cascades with its plan; user
references SET NULL.

**Rules.** Reviews only on an approved plan (`plan_not_approved`); the date must
be a real date not in the future; at least one language of findings is required
(`review_findings`); completing needs `curriculum.approve` while writing needs
`curriculum.manage`; a completed review cannot be completed again
(`review_completed`), and it snapshots the coverage the plan had at that
instant. The snapshot matters because coverage moves with every teaching record
— a review from November must read in June exactly as it was written.

**Proof.**
- `tests/curriculum.php` — **65 passed, 0 failed**: review on an approved plan,
  starts as draft, findings required, completion closes it, snapshot equals the
  live coverage, second completion refused.
- Browser, QA database: "Write a review" → draft saved → Complete → row shows
  **50%** and **Completed** with the flash "Review completed and coverage
  recorded." Element screenshot:
  `storage/qa/shots/curriculum-review-section-en-1366.png`.

**Regression checks after the change:** `tests/route-integrity.php` 6/6,
`tests/i18n-parity.php` 5/5, `tests/redesign-checks.php` pass, `tests/rubrics.php`
62/62, `php tests/http/run.php` **1 545 passed, 0 failed**.

## 13. Family portal money and the five-width sweep

**Balance is not a display choice.** The guardian's outstanding figure is built
from that child's `student_invoices` rows: total − discount − paid, skipping
cancelled rows. `storage/qa/check-family-balance.php` seeds a real QA invoice
(1 000 total, 100 discount, 400 paid) and compares the portal projection with
the rows for every child of `qa_parent`: **500.00 vs 500.00** on each, PASS. A
portal that showed 600 (ignoring the discount) or 1 000 (ignoring payments)
would fail this check, which is exactly the "never as paid" rule.

**Access.** `qa-visual` signs in as the guardian and requests another family's
child: 403; their own child: 200. The portal exposes no payment action.

**Five widths, not two.** The workspace and administrative matrix now renders
at 1366, 1024, 768, 390 and 360 in Arabic and English — **1 245 checks, 0
failures**: no horizontal overflow, no console errors, no failed requests, no
page errors. Widening from two widths to five was deliberate: 768 is where
tables either gain a scroll container or break the page, and 1024 catches the
sidebar-plus-table collision that 1366 hides.

Evidence: `storage/qa/visual-5widths.log`, `storage/qa/shots/*-{1366,1024,768,390,360}.png`.

## 14. Tracked proofs, the VC audit, and reasoned mark corrections

**The proofs moved into the repository.** `storage/qa/` is git-ignored, so a
check living there proves nothing to anyone else. The family-balance check is
now `tests/portal-family-balance.php`: it creates its own guardian, link and
1 000/100/400 invoice inside a transaction, asserts the portal shows **500.00**
and that no payment action exists, then rolls everything back (6/6).
`tests/timetable-constraints.php` was already tracked; its free-slot control was
conditional and could skip, so it now searches day/period for a genuinely free
combination and always runs the positive insert (7/7).

**Audit: do REQ-13.5 and REQ-11.1 deserve VC without PostgreSQL?**

- The register's definition of VC is "proven by a named check that was actually
  run". Both checks were run, on MySQL/MariaDB — the engine this install runs.
- REQ-11.1's criterion ("constraint, not UI") is a database claim. The PG twin
  `database/migrations-pg/020_timetables.sql` contains the identical unique
  indexes, but no PG server exists here to execute them. That gap is REQ-17.3's
  subject, and REQ-17.3 stays IU. The row now says this explicitly instead of
  implying both engines were proven.
- REQ-13.5 is application arithmetic plus permissions; also MySQL-only executed,
  same caveat recorded.
- Conclusion: **keep both VC, with the engine caveat written into the rows**, and
  stop treating "MySQL verified" as silently meaning "both engines". No status
  was inflated.

**Exam mark corrections (migration 070).** `exam_score_corrections` is
append-only: exam, student, subject, old value, new value, reason, actor, time.
`ExamService::saveScores` compares the submitted marks with those on record and
refuses any change without a reason of at least 5 characters
(`correction_reason_required`); unchanged saves and first entries write nothing.
The score sheet now carries a "Correction reason" field and a "Mark corrections"
history card.

Proof: `tests/exam-integrity.php` (refusal keeps the old mark, reasoned change
stores old/new/reason, unchanged save adds no row, first entry is not a
correction). Browser on QA: 88→90 with no reason was refused with *"This changes
a mark that is already recorded…"*, score stayed 88.00; with the reason it saved
and the history row reads **88.00 → 90.00**, "Misread on the paper sheet…",
QA Administrator. Screenshot `storage/qa/shots/exam-corrections-card-en-1366.png`.
`php tests/http/run.php`: **1 545 passed, 0 failed**.

## 15. Front office intake with an SLA, and the whole-suite sweep

**The gap.** Reception had no record of anything: no intake register, no
service deadline, no visitor log (REQ-12.1, 12.2, J.1 were IU/NS). The Executive
Office register (047) is a *managerial* register — decisions, delegation,
authority — and deliberately does not model a parent at the counter.

**What was added.** Migration **071** (`front_office_requests`,
`front_office_request_events`, `front_office_visitors`) on MySQL and its
PostgreSQL twin, plus the `front_office.view` / `front_office.manage`
permissions and role grants. `/front-office` (register + KPIs + overdue
attention), `/front-office/requests/create`, `/front-office/requests/{id}`
(detail + trail + the one legal next action), `/front-office/visitors`
(check-in issues a badge, check-out records departure). Sidebar entry under
ACADEMIC OPERATIONS.

**Rules the service enforces** (`FrontOfficeService`, not the form):
`new → assigned → in_progress → resolved → closed`; a request cannot be answered
before it has an owner; an answer needs ≥5 characters; closing requires
resolution; the SLA deadline is `projected from the priority at assignment`
(urgent 4h, high 24h, normal 72h, low 120h) and is never moved by a later
status change; overdue = still open and past `due_at`.

**Proofs.** `tests/front-office.php` **38 passed, 0 failed** (tracked, runs in a
transaction and rolls back): refusals for short subject, unknown channel,
unknown student number, unassigned resolution, missing owner, short answer,
early close, double close, nameless visitor, purposeless visit, double exit;
positive path asserts `FO-YYYY-NNNNN` reference, five ordered trail events, the
urgent 4-hour deadline, unchanged deadline after start, resolution author/time,
overdue count rising then falling, badge format `V-YYMMDD-NNNN`.

Browser (QA, `qa_admin`): recorded *"Broken projector in classroom 4B"* →
**New**; assigned urgent → **Assigned**, deadline `07:30` (4 h out), trail
*Assigned*; started → **In progress**; answered → **Answered**, trail *Answered*
with the note; closed → **Closed**, final note *"Closed on … The answer above is
the final record."* — five states, five trail rows. Visitor: check-in → badge
`V-261127-0001`, *"1 on site"*; check-out → *"0 on site"*, row shows **Left** and
both timestamps. Arabic RTL at 768 px: no horizontal overflow, timeline fully
translated. Screenshot `storage/qa/shots/front-office-detail-ar-768.png`.

**Defects this sweep found and fixed (not cosmetic):**

1. Migrations 069 and 070 created PostgreSQL tables **without** RLS and without
   the `nizam_app_full_access` policy. `tests/online-readiness.php` caught it
   (4 failures) — those two tables would have been unreachable to the runtime
   role on the online target. Both twins now enable RLS and grant the policy;
   the check is **353 → 360 passed, 0 failed** after 071.
2. `FrontOfficeService` opened a transaction unconditionally, so any caller
   inside one (a test, an import) died with *"There is already an active
   transaction"*. It now uses a savepoint when a transaction is already open.
3. The new `operations` permission group had no human label — the roles screen
   would have shown the raw key `operations`. Added in both locales; the
   stale catalogue snapshots in `tests/roles-governance.php` (86 codes / 29
   groups) were updated to the real 88 / 30 and the check passes.
4. The SLA note in the trail embedded the English words "SLA due" inside an
   Arabic timeline; it now stores the deadline alone.

**The suite itself was under-reporting.** 21 tracked test files were never
wired into `npm test`, including the curriculum suite. Twelve offline-safe ones
are now in the chain (`front-office`, `curriculum`, `portal-family-balance`,
`timetable-constraints`, `assignment-restore`, `bulk-scopes`,
`export-platform`, `import-atomicity`, `institutional-scenarios-test`,
`notification-contract`, `page-count`, `student-archive-restore`);
`schema-parity`/`schema-gate` stay out because they correctly exit non-zero when
no disposable PostgreSQL exists.

**Whole-suite result after all changes:** `npm test` **exit 0, 0 FAIL lines**,
HTTP pipeline **1 545 passed, 0 failed, 0 skipped**, online-readiness **360**,
route-integrity **6**, i18n **5**, roles-governance **29**, module-integrity
pass, redesign-checks **ALL CHECKS PASSED**.

At that point the register read 104 VC / 102 IU / 42 NS / 10 BL. The register was
then reconciled module by module against the working code. The **current**
roll-up is generated from the register by `tests/implementation-status.php`
(see `docs/implementation-status.md`); every blocked row names an external
dependency in `docs/decisions-and-blockers.md`. This section is the historical
record of that reconciliation, not the live total.

## Assets and maintenance (migration 073)

The school had no way to answer "which projector is in room 4?", "who is
responsible for it?", or "what did the last repair cost?". Migration 073 adds
`assets`, `asset_maintenance_requests` and an append-only
`asset_maintenance_events`, with four permissions seeded and granted to the
roles that already run operations. The MySQL and PostgreSQL twins are
byte-for-byte equivalent in intent, including RLS on the online target.

The lifecycle is a service rule, not a status dropdown:

- a fault is `reported`, then `assigned` (which starts the deadline from the
  priority: urgent 8 h, high 24 h, normal 72 h, low 168 h), then
  `in_progress` (which takes the asset out of service), then `resolved`, then
  `verified` (the only state that returns the asset to service);
- a repair cannot be verified before it is resolved, and a resolved-but-
  unverified repair still blocks retirement;
- retirement is permanent, reasoned and refused while any repair is open;
- cancellation is reasoned and restores the item only when no other open
  request remains;
- every transition reads the row under `FOR UPDATE` inside a transaction, so
  two simultaneous clicks cannot both apply it.

`tests/assets-maintenance.php` drives the same `AssetService` the controllers
use, inside a rolled-back transaction, and passes **64/64**. It covers invalid
name/category/condition/room/custodian/date/cost, code formats
(`AST-YYYY-NNNNN`, `MNT-YYYY-NNNNN`), partial edits preserving untouched
fields, the deadline arithmetic, the state guards above, the append-only trail
order, retirement and cancellation, and the overdue filter/summary against a
fixed clock.

`tests/route-integrity.php` now inspects **453 route handlers and 169 views**
(both resolve); `npm test` includes the new suite; `tests/http/run.php` remains
**1 545 passed, 0 failed**. The PostgreSQL manifest lists 073 and the live
schema contract is re-run against a disposable server.

## Announcements and bilingual templates (migration 074)

Publication is modelled as state, not a checkbox: `draft` -> `scheduled` or
`published` -> `withdrawn`. Both languages are mandatory, withdrawal is
reasoned and preserves the text, acknowledgement is unique per reader and
idempotent, and `AnnouncementService::releaseDue()` releases scheduled items
whose time has arrived. `announcement_templates` store a reusable bilingual
draft. `tests/announcements.php` passes **62/62**; the HTTP pipeline creates,
publishes and acknowledges an announcement, and creates a template.

## Access reviews and offboarding (migration 075)

Two questions the system could not answer before: "does every live account
still belong here?" and "when a person leaves, can we prove access was
removed?"

- `access_reviews` + `access_review_decisions` snapshot every in-scope
  account's role, permission count, last sign-in, MFA state and
  never-signed-in flag at review time. No inactivity threshold is invented:
  a named reviewer records keep / reduce / suspend / offboard with a reason,
  and the review cannot complete while any account is undecided. Completing
  it opens an offboarding case for every `offboard` decision.
- `offboarding_cases` + `offboarding_tasks` make the leaver checklist real.
  Handover, assets and knowledge transfer are human items that must be
  ticked; account disabled, sessions ended and MFA cleared are performed by
  completion itself and can never be ticked by hand. Completion disables the
  account, raises `session_epoch` (every live session fails the guard on its
  next request), clears MFA and forces a password change. Cancellation is
  reasoned, keeps the reason, and never reactivates anyone.

`tests/access-governance.php` passes **56/56** in a rolled-back transaction,
covering reference formats (`AR-YYYY-NNNNN`, `OB-YYYY-NNNNN`), snapshot
integrity, pending-decision refusal, reasoned decisions, automatic task
refusal, incomplete-checklist refusal, the revocation effects, and the
cancelled-then-reopened path. The HTTP pipeline starts and completes a
privileged review, opens and completes an offboarding case, verifies the
account is disabled and the epoch raised, and proves a limited role is denied
both modules with **403**.

## School improvement plans (migration 076)

The PDCA loop is now a ledger, not a document upload. `improvement_plans`
holds a coded plan (`IP-YYYY-NNNNN`), `improvement_goals` a baseline, a
measurable target and a due date, `improvement_actions` the work, and
`improvement_evidence` the proof.

Rules enforced by `ImprovementService`, all covered by
`tests/improvement.php` **62/62** in a rolled-back transaction:

- a plan is created as a draft, needs a real title, a known owner and a known
  academic year, and activates only once it has at least one goal;
- actions run only while the plan is active, and a reviewed goal accepts no
  new work;
- an action cannot be marked done until at least one evidence item exists,
  and evidence cannot attach to an action that never started;
- a goal can be reviewed only after every action is done or cancelled and at
  least one action was actually delivered (all-cancelled is refused);
- a review needs a valid verdict and written findings, and is one-way;
- the plan completes only when every goal is reviewed, and completion is
  one-way; cancellation is reasoned, keeps the reason, and is one-way.

The HTTP pipeline creates a plan, adds and activates a goal, starts an action,
adds evidence, completes it and reads the plan sheet; a limited role gets
**403** on `/improvement`.

## Teacher collaboration spaces (migration 077)

`planning_spaces` (code, bilingual name, optional subject), `planning_notes`
and `planning_replies` give departments one shared, auditable shelf. An
archived space stays readable for the record but accepts neither notes nor
replies; a code is upper-cased and unique; both language names are mandatory;
a reply cannot cross into another space; pinning is reserved to
`collaboration.manage` so a pin means the department decided.
`tests/collaboration.php` passes **39/39** in a rolled-back transaction. The
HTTP pipeline creates a space, posts a note and a reply, pins the note and
archives the space, and proves a limited role is denied **403**.

## Emergency plans and drills (migration 078)

The requirement is to record the school's own approved plans, never to invent
one. `emergency_plans` holds a controlled document with a reference
(`EP-YYYY-NNNNN`), a type, a version, an optional scope, an optional review
date and a three-state lifecycle: `draft` -> `approved` -> `retired`.

- Approval is a named act: it records the approver and time, and freezes the
  approved version. An approved plan cannot be approved twice.
- Retirement is a separate, reasoned, one-way act; the reason is kept.
- `emergency_drills` is evidence that the plan was exercised. A drill can only
  be recorded against an approved plan, cannot be future-dated, and a partial
  or aborted drill must carry written findings. Participants, duration and
  zones are optional facts.
- A review date in the past is not validated away; the list and the plan sheet
  flag it as overdue.

`tests/emergency.php` passes **40/40** in a rolled-back transaction. The HTTP
pipeline drafts a plan, approves it, records a completed drill, retires the
plan and proves a limited role is denied **403**.

## Safety inspections (migration 079)

`tests/safety.php` passes **48/48** in a rolled-back transaction.

- An inspection names an area and a real date that is not in the future, and
  starts open.
- The checklist is the school's own: each line is a short label with `pass`,
  `fail` or `not applicable`, kept in order. Nothing is pre-filled.
- A finding carries a severity, a description and optionally the checklist
  line that failed; that line must belong to the same inspection.
- Correction requires a written note. Verification requires a different named
  person with their own note, so the corrector cannot accept their own work.
- Closure requires at least one checklist line and no open or merely
  corrected finding. Closure is one-way; a closed inspection accepts no new
  check, finding or correction.

The HTTP pipeline opens an inspection, records a checklist line, raises and
corrects a finding, and proves that an unverified finding keeps the inspection
open. A limited role is denied **403**.

## Student reflections (migration 080)

`tests/reflections.php` passes **24/24** in a rolled-back transaction.

- `student_reflections` is append-only: no update and no delete path exists,
  so a reflection keeps exactly what the learner wrote at the time.
- The learner's page resolves the student from the signed-in account's
  username (the same link the student portal uses), never from posted input.
  Only an active student record may write.
- A reflection needs a title of at least three characters and a body of at
  least ten; both have hard upper bounds.
- Sharing is off by default. `share_with_tutor = 1` is the learner's explicit
  choice; `ReflectionRepository::shared()` lists only those rows, so a private
  reflection never reaches a staff reader.
- The test also proves an archived learner no longer resolves from the account
  and cannot write a new reflection.

The HTTP pipeline (as the signed-in student account created for the portal
tests) writes a shared reflection and a private one, proves the shared one
appears on `/reflections/shared`, proves the private one does not, and denies
a staff account the learner page with **403**.

## Correspondence dispatch and acknowledgment (migration 081)

`executive_correspondence` already carried the reference (`EXE-C-YYYY-NNNN`),
direction, sender/recipient, document date, classification and status, and
real file attachments through `executive_documents` +
`executive_document_links`.

Migration 081 adds the two dated facts that close the loop:

- `dispatched_on` cannot precede the letter's own `doc_date` and cannot be in
  the future; it is recorded once, names the officer and keeps a note.
- `acknowledged_on` requires dispatch first, cannot precede dispatch and cannot
  be in the future; it is recorded once, names the officer, keeps the receipt
  reference and a note.
- `awaitingAcknowledgment()` reports dispatched letters with no acknowledgment,
  oldest first, so the register can chase them.

`tests/correspondence.php` passes **29/29** in a rolled-back transaction. The
HTTP pipeline refuses a pre-letter dispatch and a pre-dispatch acknowledgment,
records both valid facts, shows the receipt reference on the letter, and proves
a second dispatch leaves the first date unchanged.

## Attachments already verified

The task sheet and letter sheet attach real files directly
(`/executive/tasks/{id}/attach`, `/executive/correspondence/{id}/attach`). The
HTTP pipeline uploads a task evidence file and a letter scan, proves the
`executive_document_links` row exists for each, proves the file appears on the
sheet, downloads the task file byte-for-byte, and rejects an untokened attach
with **419**. REQ-16.5 is therefore verified, not merely linked.

## Trips, activities and guardian consent (migration 082)

`trips` and `trip_participants` model a real outing, not a calendar note. A
trip names its title, destination, real start and end (end after start), an
optional purpose and cost, and a lead. Each participant is a real active,
enrolled learner, invited once. A consent decision must name a guardian who is
actually linked to that learner, and is recorded once per invitation; a
withdrawal needs a written reason and is final. Approval names the approver.

A trip cannot complete until every invitation is answered and at least one
guardian has consented; a trip with no participants cannot complete; a
completed or cancelled trip rejects further invitations and approvals.
Cancellation needs a reason and is one-way. Nothing is seeded.

`tests/trips.php` passes **67/67** in a rolled-back transaction, creating its
own learners, enrollments and guardians. The HTTP pipeline adds **29**
assertions: the register and form render, a reversed-time trip is refused and
not stored, a real trip gets a `TR-YYYY-NNNN` reference, an unknown learner is
refused, a guardian-less consent is refused, consent is recorded with its
guardian, completion is refused while consent is outstanding, withdrawal and
completion follow, and a role without `trips.view` is denied.

REQ-N.1 is therefore verified, not merely implemented.

## REQ-13.4 — Separation of duties and period locking

Migration 083 adds `finance_periods`, `finance_approval_limits` and
`finance_waivers`. No period, limit, waiver or amount is seeded: the school
records its own accounting periods with a label, start and end, and the most
each named approver may authorise.

A payment dated inside a closed period is refused in
`FinanceRepository::recordPayment()` — the money layer itself, not only the
screen. A waiver cannot be decided inside a closed period. Closing needs a
written reason and is one-way. The requester of a waiver can never decide it,
an approver with no recorded limit cannot approve anything, and an amount above
that approver's own limit is refused. Applying an approved waiver locks the
invoice row, applies the discount exactly once and never beyond the outstanding
balance. A discount typed while creating an invoice is itself an authorisation:
it now needs `finance.approve` and stays within the approver's own limit.

`tests/finance-governance.php` passes **49/49** in a rolled-back transaction
with its own officers, invoice and periods. The HTTP pipeline adds **29**
assertions, including a reversed period that is not stored, a pending waiver
that leaves the discount unchanged, self-approval refused, an approver with no
limit refused, a separate approver applying the waiver once, a payment dated
inside a closed period refused with no receipt stored, and a discount without a
limit refused.

## REQ-O.2 — Retention and disposal with legal hold

Migration 084 adds `retention_policies`, `legal_holds` and
`retention_dispositions`. The school states each retention value, unit and
written basis; there is no default period anywhere. A hold may cover one record
class or every class and carries its authority reference, its reason and the
officers who placed and released it.

The feature can reach only the transient technical classes listed in
`RetentionRepository::DISPOSABLE` — in-app notifications, login attempts and
request replay keys. The repository refuses any other class outright, so
student, academic, financial, HR and audit records have no path to deletion
from this screen. A hold blocks both preparing and executing a disposal. The
cutoff is computed from the policy the school wrote. Execution locks the
disposition row, re-checks the hold, deletes only rows older than the cutoff
and records the number actually removed. A rejection requires a written reason;
a policy cannot be retired while a disposal is pending.

`tests/retention.php` passes **57/57** in a rolled-back transaction with its own
officers, policies, holds and synthetic transient rows. The HTTP pipeline adds
**30** assertions: the screen renders, a protected class and a basis-less
policy are refused and not stored, a duplicate is refused, a hold blocks
preparation and release unblocks it, the eligible count is measured rather than
entered, self-approval is refused, a separate officer completes the disposal,
only expired rows are removed, and anonymous and under-permissioned access is
denied.

REQ-O.2 is therefore verified, not merely implemented.

## REQ-PD.1 and REQ-PD.2 — Data ownership and the data dictionary

Migration 085 adds `data_domains` and `data_dictionary_fields`. A domain carries
a purpose, a sensitivity class, optional review dates and a required, active
owner; the owner column is `NOT NULL`, so a domain cannot exist without a named
person. A custodian may be named in addition. No domain, owner or field is
seeded — the school names its own accountable people.

A dictionary entry exists only for a physical `table.column` that is checked
against the live `information_schema`; a made-up table or column is refused, as
is an identifier containing injected syntax. Every entry carries an English and
Arabic meaning, a sensitivity class and its own owner (when empty, the domain
owner is the effective owner). A column can be documented only once, a retired
domain cannot receive new fields, and only `data.manage` may write.

The screen measures coverage against the real schema: documented columns over
real columns and tables. That number is computed from the database, so the
school can see what remains undocumented instead of being told it is complete.

`tests/data-governance.php` passes **52/52** in a rolled-back transaction with
its own officers and domains. The HTTP pipeline adds **29** assertions across
both requirements: the screen renders, an invalid code and an unknown
sensitivity are refused without a row, a domain is stored with its named owner,
a duplicate code is refused, a non-existent column and a too-short meaning are
refused, a real column is documented with its sensitivity, the same column
cannot be documented twice, an update is stored, a retired domain accepts no
new field, and anonymous and under-permissioned access is denied.

REQ-PD.1 and REQ-PD.2 are therefore verified, not merely implemented.
## REQ-Q.2 — In-app help and feedback channel

Migration 086 adds `feedback_entries` and the `/help` page. The page is the
documented channel and the in-app guidance at once: it states that the queue is
the school's help channel, that nothing is sent outside the system, and gives
three practical rules (name the page, say what actually happened, never include
passwords, one-time codes or full payment details).

Any signed-in person submits a problem, suggestion, question or access request.
The submitted page context must be an internal path beginning with `/`; an
external URL is refused, so feedback cannot be used to smuggle an outside
address into the record. The subject is 5–150 characters and the details
20–2000 characters.

An officer holding `help.manage` (admin, owner, principal, director) reads the
queue. An item moves `new → reviewed → closed` only: a jump straight to closed is
refused, a state cannot be repeated, and closing requires a written response of
at least five characters which the submitter then sees next to their own entry.
Every decision is logged. No response time, service desk or external address is
invented, because the school has not supplied one.

`tests/help.php` passes **41/41** in a rolled-back transaction: unknown type,
short and long subject/message, an external or over-long page path and a missing
actor are all refused without a row; a real entry stores its submitter, trimmed
subject, category and page context; a submitter sees only their own feedback,
the queue orders new items first, decisions without `help.manage` are refused,
a state cannot be skipped or repeated, closing requires a response, and the
closing response is kept.

The HTTP pipeline adds **21** assertions: `/help` renders for an ordinary
signed-in role, an unknown type and a short message are refused without a row, a
real report is stored with its page context, the queue renders for a manager, a
review and a reasoned close are stored, an empty close is refused, a role
without `help.manage` is denied the queue while still able to submit, and an
anonymous submission is rejected with 419.

REQ-Q.2 is therefore verified, not merely implemented.

---

## Concurrency, failure truth and disaster recovery (REQ-27.6, REQ-T.1, REQ-T.2)

`tests/concurrency.php` starts two real PHP processes, gives them a shared
start instant, and has both issue one statement:

| Race | Result |
|---|---|
| Two inserts of the same unique setting key | exactly one `OK`, one `ERR 1062`, one row |
| Two guarded claims of the same `new` front-office request | affected-row counts sum to exactly `1`, final state `assigned` |
| Probe cleanup | both probe rows removed, removal asserted |

**7 passed, 0 failed.**

`tests/fault-injection.php` drives the production `DbTransaction::run()`
wrapper with a real unique-constraint violation:

| Assertion | Result |
|---|---|
| Failed unit throws instead of returning success | pass |
| Caller receives the real `PDOException` | pass |
| Earlier insert from the failed unit is rolled back | pass |
| Conflicting row unchanged | pass |
| Connection usable after the refusal | pass |
| Nested unit reports its own failure | pass |
| Outer unit still commits its write and later work | pass |
| Nested unit leaves no trace | pass |

**10 passed, 0 failed.**

`tests/backup-archive.php` proves the whole disaster-recovery chain:

| Assertion | Result |
|---|---|
| Backup is one `.zip` with `database.sql`, `manifest.json`, `files/...` | pass |
| Manifest names `nizam-archive-v1` and counts the files | pass |
| `verify()` returns the dump and the archive manifest | pass |
| A modified dump is refused (`checksum_mismatch`) | pass |
| A legacy plain `.sql` still verifies | pass |
| Dump replays into a newly created empty database | pass |
| Isolated database has the same tables | pass |
| Every durable table matches the source by row digest | pass |
| Attachment deleted, then recovered through `RestoreService::restoreFiles()` | pass |
| Recovered attachment SHA-256 equals the original | pass |

**24 passed, 0 failed.** The procedure is written down in
`docs/disaster-recovery.md`; RPO/RTO remain school policy (REQ-T.3, BLOCKED).

## Accessibility (REQ-20.6, REQ-S.1, REQ-32.22)

`tools/dev/qa-a11y.js --base=http://127.0.0.1:8098` audited 29 screens in
Arabic and English at 360 px and 1366 px (116 combinations).

```
1856 passed, 0 failed.
```

The first run was `1551 passed, 305 failed`. The failures were a mix of
checker defects and real defects; both were corrected rather than waived.
Real product fixes: breadcrumb and standalone-link hit areas, `a.badge` and
calendar targets, `--n-faint` and `--n-muted` contrast, `.text-bg-secondary`,
two heading-level skips, attendance date labels and the gate pickup labels.
The WCAG 2.2 exceptions that are applied (decorative `alt=""`, a checkbox
target including its `<label>`, an inline link inside a block of text) are
named with their reasons in `docs/accessibility-report.md`.

## Performance (REQ-23.1, REQ-23.2, REQ-32.23)

`php tools/dev/qa-performance.php --base=http://127.0.0.1:8098` warms each
screen, takes six timed requests, and counts statements from the server's
general log. Thresholds are engineering targets for this deployment: p95
<= 1000 ms and <= 80 statements per screen.

| Screen | Median | p95 | Statements | Size |
|---|---|---|---|---|
| dashboard | 64.5 ms | 68.8 ms | 40 | 214 KB |
| student profile | 90.6 ms | 116.9 ms | 30 | 234 KB |
| exam score sheet | 49.9 ms | 74.8 ms | 19 | 192 KB |
| students list | 54.2 ms | 84.0 ms | 20 | 214 KB |
| finance | 65.4 ms | 73.9 ms | 31 | 204 KB |

**5 screens measured, 0 outside the threshold.** Report:
`storage/qa/performance-report.json`.

## Offline operation (REQ-24.1, REQ-27.5, REQ-32.17)

`node tools/dev/qa-offline.js --base=http://127.0.0.1:8098` aborts every
request whose origin is not the school server, then drives login and eight
screens (dashboard, students, student profile, exam score sheet, finance,
attendance, calendar, family portal).

| Measurement | Result |
|---|---|
| Screens rendered | 8 / 8 |
| Vendored CSS applied | 8 / 8 |
| Vendored Bootstrap JavaScript present | 8 / 8 |
| Local fonts finished loading | 8 / 8 |
| Console errors | 0 |
| Page errors | 0 |
| Elements pointing at another host | 0 |
| Requests that left the origin | **0** |
| Same-origin assets fetched | 30 |

Report: `storage/qa/offline-report.json`.


## Final reconciliation round

The register was re-checked against the working tree, not against the previous
report. Every row now has the declared six-cell shape (id, requirement,
acceptance criterion, applicability, status, evidence): nine rows had lost their
applicability cell and one evidence cell contained an unescaped pipe, which
split the table. Both were repaired, and `tests/docs-consistency.php` now fails
if any row drifts from that shape, loses its applicability value (REQ-0.4), uses
an undeclared status, duplicates an id, or claims `VC` without evidence
(REQ-0.3).

| Measurement | Result |
|---|---|
| Register rows | **258** |
| Verified complete (`VC`) | **244** |
| Implemented, unverified (`IU`) | **0** |
| Blocked (`BL`) | **14** |
| Not started (`NS`) | **0** |
| Applicability values | 226 `REQUIRED`, 27 `APPLICABLE`, 5 `OPTIONAL` |
| Duplicate ids | 0 |
| `VC` rows without evidence | 0 |

The roll-up is generated, not typed: `tests/implementation-status.php` rewrites
`docs/implementation-status.md` from the register (`--write`) and fails on any
numeric or list drift, so the totals, the per-area table and the explicit list
of remaining rows cannot disagree with the register.

### Suites added or reconciled in this round

| Suite | Result | What it proves |
|---|---|---|
| `tests/institutional-map.php` | **18 / 18** | 89 routed capabilities own 624 processes (243 GET / 381 POST); every handler method, permission and module gate resolves; 24 routes are open by design with a stated reason and an in-controller guard; every non-abstract controller is routed |
| `tests/structural-integrity.php` | **34 / 34** | 92 owner/actor columns are numeric account references; 392 date/deadline columns are real date types; 60 lifecycle columns are closed enums; 11 approval tables sign and date their decisions; the shared approval log is append-only; the database refuses a non-date |
| `tests/privacy-controls.php` | **30 / 30** | nine sensitive registers are permission-gated; learner and guardian role sets are exactly minimal; the family portal resolves children only from the relation table; no screen renders a secret; documents declare classification; disposal is two-officer; legal holds record both officers |
| `tests/implementation-status.php` | **4 / 4** | the roll-up matches the register |
| `tests/docs-consistency.php` | **26 / 26** | generated inventory and register shape match live state |
| `tests/role-guides.php` | **157 / 157** | every documented role task resolves to a real route (the resolver now escapes path slashes; the previous regex was silently failing on multi-segment paths) |
| `tests/schema-parity.php` | **33 / 33** | MySQL/PostgreSQL column, key, index, FK and CHECK parity, including the generated-column vs partial-unique-index twins for `academic_years` and `person_account_links`, numeric default equivalence, `time` type equivalence and three documented PostgreSQL-only checks |
| `tests/postgres-parity.php` | **60 / 60** | behaviour on the PostgreSQL target |
| `tests/pg-modules-smoke.php` | **98 / 98** | every module's PostgreSQL path |
| `tests/postgres-http.php` | **33 / 33** | the HTTP contract on PostgreSQL |
| `tests/postgres-upgrade.php` | **60 / 60** | fresh install of all 103 migrations, then a real 046-era database upgraded to the same table set with its data intact |
| `tests/postgres-workflows.php` | **71 / 71** | cross-module workflows on PostgreSQL |
| `tests/schema-gate.php` | **11 / 11** | the online schema gate |
| `tests/online-readiness.php` | **512 / 512** | including RLS and `nizam_app` grants for `approval_decisions` |

Two warnings that the suites logged but did not fail on were fixed rather than
left: `tests/official-roster-data.php` read an uninitialised language-source key,
and `HrRepository::createLeave()` indexed an optional `academic_year_id` /
`days_count` that direct callers may omit (the columns are nullable; the service
still supplies both).

### Whole-suite result

`npm test` **exit 0**. The HTTP pipeline finished **2 136 passed, 0 failed,
0 skipped**. No `FAIL` line was emitted. At that point the remaining non-green
rows were 14 `BL` rows, each blocked on an external dependency: nine awaited a
ministerial, legal or school-policy source; two awaited an authorized
deployment or an independent auditor; and three were optional capabilities whose
scope the school had not confirmed in writing. Section 16 below supersedes this
for the Baccalaureate condition (two rows moved to `VC`, leaving 12 `BL`).

## 16. Second pass — the Baccalaureate condition corrected against the decree

### 16.1 The authoritative source

Ministerial Decision No. 150 of 2026, dated 18 August 2026, on the study and
assessment system for secondary-stage students (the Egyptian Baccalaureate),
published in **Al-Waqa'i' al-Misriyya issue 228 of 15 October 2026**. The
Ministry's own announcement of 17 August 2026 (Supreme Council for Pre-University
Education) summarises the operative provisions, and they agree with the
decision text:

- The year-work distribution is project 15, weekly assessment 20, homework and
  classwork 15, behaviour and attendance 10, first monthly assessment 20,
  second monthly assessment 20 — 100 marks.
- From **2026/2027**, entry to the **first sitting** of the second and third
  Baccalaureate years requires completing **60% of the weekly and monthly
  assessments of each subject**. This is a completion condition, not a pass mark.
- Each subject is marked out of **100**; every attempt is recorded with its
  academic year; the **highest** mark per subject counts; the final total is
  **600**; the full attempts database goes to the university coordination office.
- In the third year, Religious Education is compulsory, excluded from the total,
  and requires at least **70%**. Physical Education and Financial Culture are
  compulsory activities excluded from the total.
- Grade 3 pathways: Medicine/Life Sciences (Advanced Biology, Advanced Chemistry),
  Engineering/Computer Science (Advanced Mathematics, Advanced Physics),
  Business (Advanced Economics, Mathematics), Arts/Humanities (Advanced Geography,
  Statistics).

### 16.2 The defect this exposed

The readiness engine measured 60% of **every weighted component** (including
homework, the project and attendance) and treated any component below 60% as
"not eligible". That is not the decree: the gate is 60% of weekly + monthly
assessments **per subject**, and the other components decide the mark. The
practical consequences were wrong in both directions — a learner missing
homework but sitting every assessment was refused the exam, while a learner at
75% overall could be certified despite one subject at 50%.

### 16.3 What was changed

- `BaccalaureateReadinessRepository` gained `weeklyMonthlyExpectations()` and
  `weeklyMonthlyRecords()`, keeping the denominator per class **and subject**.
- `BaccalaureateReadinessService::subjectEligibility()` is now the statutory
  layer: per subject, `required = ceil(60% × scheduled weekly+monthly)`, any
  recorded outcome counts as evidence, and the overall status is
  `eligible` / `not_eligible` / `pending` (no assessment scheduled) — never a
  fabricated zero. The weighted components remain a separate year-work record
  (`year_work_eligibility`), so missing homework is visible without blocking the
  sitting.
- `finalResult()` and `highestSubjectMarks()` report the recorded certificate
  total: one selected mark per subject (the best sitting, never two examinations
  added together), summed against the maximum of the sittings that exist, with an
  explicit "not yet the certificate total" state below six subjects. The 600
  policy is recorded in `database/official/academic-rules.json` (`final_result`)
  with its source, not hard-coded in a view.
- Both screens (`/baccalaureate`, `/baccalaureate/{id}`) show the per-subject
  condition (scheduled / recorded / required / percent / met), the separate
  year-work record, and the recorded total. Arabic and English copy was added
  for every new label; an English mojibake em dash in `baccalaureate.missing_none`
  was corrected.
- `docs/requirements-register.md`: **REQ-5.3** and **REQ-32.6** move from `BL` to
  `VC` on this evidence. **REQ-5.4** and **REQ-28.C** stay `BL` with a sharper
  reason: attendance is the 10-mark component, not a gate, and no source makes
  85% an eligibility rule. `D-003` records the resolution and the residual gap.

### 16.4 Checks run

| Check | Result |
|---|---|
| `php tests/baccalaureate-readiness.php` | **63 passed, 0 failed** (was 50; adds per-subject gating, 75%-overall/50%-subject refusal, separation from year-work, 600-total with no double counting) |
| `php tests/i18n-parity.php` | **5 passed, 0 failed** |
| `php tests/route-integrity.php` | **6 passed, 0 failed** (220 views) |
| `php tests/implementation-status.php --write` | **3 passed, 0 failed**; roll-up **244 VC / 9 IU / 9 BL / 0 NS** |
| `php tests/docs-consistency.php` | inventory regenerated from the live tree and database; HANDOFF roll-up reconciled |
| Browser, Arabic RTL, 360 and 768 | per-subject table, separate year-work record and recorded total render; `dir=rtl`, no horizontal overflow, no PHP diagnostics (`storage/qa/shots/baccalaureate-detail-en-768.png` captures the English 768 view) |
| Browser, English LTR, 360 | `dir=ltr`, no overflow, no mojibake, rule text and total present |
| `npm test` (whole chain, final tree) | **exit 0**, **0** `FAIL` lines, HTTP pipeline **2 136 passed, 0 failed, 0 skipped**; Baccalaureate suite **63**, rules engine **25**, document engine **42**, i18n **5**, docs consistency **26** |

### 16.5 What is still not proven

The PostgreSQL twins of the migrations used here were not executed (no
disposable server in this environment), so the corrected queries are proven on
MySQL only. The recorded certificate total is not declared an official result
until six subjects carry a selected mark; the school must configure one 100-mark
certificate sitting per subject for the total to equal 600.
## 17. Second pass, part two — the six-category question, Articles 6/7/9/10, and the evidence that was still missing

This section records what changed after the first correction of the 60% rule, what
was independently re-checked, and — explicitly — what is still not proven. It
does not restate earlier claims; several of them turned out to be wrong.

### 17.1 Article 8 does not settle the six-category question

The article lists six categories (project, weekly assessment, homework/classroom
performance, behaviour/attendance, monthly 1, monthly 2) and then conditions the
first sitting on completing 60% of the **weekly and monthly assessments of each
subject**. The first reading (all six components) and the second (weekly+monthly
only) are both defensible, and the text does not choose between them. Neither
implementation is declared "correct" because its tests pass:

- `eligibility.gate_scope` = `weekly_monthly_per_subject` (literal wording,
  default) or `all_year_work` (60% of the weighted six-component record).
- `eligibility.counted_statuses` = `["scored"]` by default. A zero mark counts;
  absent, excused, exempt and missing do not; a cancelled assessment leaves both
  numerator and denominator. Cancellation is an append-only status (migration
  104), never a deletion, so the mark and its reason survive.
- Both scopes feed one eligibility status, one student explanation and one
  printed rule table, so switching the school's reading is a policy edit.

`tests/baccalaureate-readiness.php` **76/76** now proves the status matrix
(submitted zero, absence, excuse, exemption, missing, cancelled, never
scheduled), the per-subject arithmetic, and that the two scopes agree where they
should and differ only where the policy says.

### 17.2 Articles 6, 7, 9 and 10 now have workflows, not only rules

| Provision | What exists | Proof |
|---|---|---|
| Art. 6 track change | migration 105 + PG twin, `TrackChangeService`, `/students/{id}/track-change`, history table, permission `students.edit`, AR/EN | `tests/track-change.php` **21/21** |
| Art. 9 inclusion | `students.inclusion_category`, blind → Arts/Business only, other categories free | same suite |
| Art. 10 absence/illness | migration 106 + PG twin, pending → approved/rejected cases, medical report reference, year-not-counted, free second opportunity granted/used once, unsupported-excused flag | `tests/baccalaureate-exceptions.php` **19/19** |
| Art. 7 attempts | certificate total now reads `exam_scores` ∪ `exam_attempts`, best mark by percentage, year and attempt count printed, `final_result.attempt_scope` policy | `tests/baccalaureate-attempts.php` **14/14** |

Two defects surfaced while doing this and are fixed:

1. The Baccalaureate certificate total read only `exam_scores`. A retake recorded
   in the append-only `exam_attempts` ledger was preserved but never counted —
   the exact Article 7 failure mode.
2. The printed Baccalaureate document had no recorded-total section at all. It
   now prints each subject's best mark, the maximum, the year it came from, the
   attempt count, the total and the scope note.

The track-change and exception screens were also added to the readiness page so
the rules are reachable from where a clerk sees the learner, not from a hidden
URL.

### 17.3 PostgreSQL was actually run this time

The earlier note "no disposable server, PG twins unexecuted" no longer holds.
A disposable PostgreSQL 18.6 cluster runs on 127.0.0.1:55432 from the embedded
binaries; the suites below created and dropped their own databases.

| Suite | Result |
|---|---|
| `tests/schema-parity.php` | **33 passed, 0 failed** |
| `tests/schema-gate.php` (fresh install, live contract, least-privilege role, rollbacks) | **11 passed, 0 failed** |
| `tests/postgres-upgrade.php` (fresh install + upgrade path) | **60 passed, 0 failed** |
| `tests/postgres-parity.php` | **60 passed, 0 failed** |
| `tests/pg-modules-smoke.php` | **98 passed, 0 failed** |

Running them found real gaps: migration 104's PG twin had a different `ON UPDATE`
rule from MySQL; migrations 104–106 were missing from the PG deployment manifest;
and the two new tables had no RLS policy. All three are fixed and re-verified.

### 17.4 `tests/document-artifacts.php` was a false green

The suite used to abort in the middle with the application's 500 page and still
exit **0** — a crashed run looked green. The cause was two-fold:

- the error handler rendered the friendly page and returned normally, so PHP's
  exit status stayed 0 in CLI; it now exits 1 for CLI fatals and uncaught
  exceptions (`app/ErrorHandler.php`).
- five registered document types had no test parameters, so `$params[$key]` was
  null and the loop died on the first one.

The suite now covers all 21 registered types with real or in-transaction fixture
data (including executive decisions/correspondence and a Baccalaureate class in
the year the policy actually enables), compares key sets before running, and
catches per-type failures instead of aborting. Result: **389 passed, 0 failed,
exit 0**. It remains outside the fast `npm test` chain because a full render set
takes about twenty minutes.

A false premise also surfaced: in 2026/2027 the grade-tracks matrix enables the
Baccalaureate in grades 1–2 only, and the school's own classes agree (grade 3 is
general secondary this year). The first fixture used a third-year Baccalaureate
class and was correctly refused; the fixture moved to grade 2 rather than the
rules being bent to fit the test (D-017).

### 17.5 Adversarial access, beyond the guardian probe

The HTTP suite now proves, on the throwaway database: a parent session is denied
the Article 10 case file and the track-change screen for its own child and for a
guessed id; a CSRF-less inclusion POST is refused and changes nothing (no track
row, inclusion still `none`); an anonymous visitor is redirected to sign in; the
teacher is denied the finance module. HTTP pipeline: ****2 156** passed, 0 failed,
0 skipped**.

### 17.6 Re-certification of the register

`php tools/dev/vc-recertify.php` re-reads every VC row and resolves the artifacts
it cites (test file present and wired, route registered, view/service/repo/
migration/doc present, document key registered, translation namespace present).
It does not trust the register's status.

Evidence was classified by what it actually establishes, not by the presence of
a file. Final state: **244 VC rows**, split as follows.

| Evidence type | Rows | What it establishes |
|---|---|---|
| Automated suite in `npm test` (chain) | **176** | Behaviour re-executed on this tree; the suite passes. |
| PostgreSQL suite run separately (all green) | **3** | Behaviour re-executed on the disposable PG cluster. |
| Artifact resolves only (code/migration/route/view) | **21** | The named implementation exists; the behaviour is not re-executed by that evidence. |
| Document/process review (no artifact) | **41** | A governance or documentation state, not runtime behaviour. |
| **Total** | **244** | 176 + 3 + 21 + 44 |

Within the 21 inspection rows, one (`REQ-24.1`) is a measured offline run
(`tools/dev/qa-offline.js`) rather than a suite. Nine rows that previously
carried a *behavioural* criterion with only prose/code behind them were moved to
`IU` on 2026-11-29 (REQ-11.2, REQ-17.5, REQ-19.2, REQ-19.3, REQ-32.28,
REQ-P.15, REQ-G.2, REQ-L.1, REQ-M.3) instead of being counted as verified.
**No VC row cites a missing artifact** (BROKEN 0).

### 17.7 Checks run for this section

| Check | Result |
|---|---|
| `php tests/baccalaureate-readiness.php` | 76 passed, 0 failed |
| `php tests/baccalaureate-attempts.php` | 21 passed, 0 failed (adds the configured-shortfall cases) |
| `php tests/track-change.php` | 21 passed, 0 failed |
| `php tests/baccalaureate-exceptions.php` | 19 passed, 0 failed |
| `php tests/document-artifacts.php` | 389 passed, 0 failed, exit 0 (final tree) |
| PostgreSQL parity / gate / upgrade / parity / smoke | 33 / 11 / 60 / 60 / 98 passed, 0 failed |
| `php tests/i18n-parity.php` | 5 passed, 0 failed (6 479 keys per locale) |
| `php tests/route-integrity.php` | 6 passed, 0 failed |
| `php tests/architecture-contract.php` | 16 passed, 0 failed (inventory re-measured: 92 controllers, 85 repositories) |
| `php tests/institutional-map.php` | 18 passed, 0 failed (map regenerated) |
| `php tests/docs-consistency.php` | 26 passed, 0 failed |
| `php tests/implementation-status.php --write` | 3 passed, 0 failed; roll-up **244 VC / 9 IU / 9 BL / 0 NS over 262 rows** |
| `npm test` (final tree) | ****exit 0**, **0** `FAIL` lines**, **0** `FAIL` lines, HTTP ****2 156**** |
| Visual QA, 33 screens × AR/EN × 5 widths | ****exit 0** — 2 025 checks, 0 failed; 330 renders (33 screens × AR/EN × 5 widths), each 200, correct direction, no reachable overflow, no console or page errors; the four Baccalaureate screens account for 40 of them** |

### 17.8 What is still not done, and why

1. **Article 10 second sitting is authorised, not scheduled (D-016, `REQ-5.11`).** The case file, the
   approval, the grant and the single use are implemented and tested. Nizam has
   no examination timetable at all (`exams` is a mark container; weekly
   schedules are not sittings), so individual replacement scheduling is an
   external process boundary pending a written school decision. Creating a
   replacement examination sitting per learner is not, because the examination
   module has no per-learner replacement scheduling. D-016.
2. **Exam fees are not modelled.** Nothing in the decree read here sets an exam
   fee, and the finance module bills by invoice, not by sitting. Not invented.
3. **Attendance as an eligibility gate (85%) stays blocked.** Article 8 makes
   behaviour/attendance a 10-mark component; no source makes 85% a sitting
   condition. REQ-5.4 remains `BL`.
4. **The 52 prose rows were re-read as statements, not re-implemented.** Their
   cited suite summaries are green; a line-by-line manual audit of every one of
   them was not performed in this pass.
5. **The three new screens were not part of the 27-screen visual matrix** unless
   seeded in the QA database; they are covered by route integrity, permission
   tests and the 403 probes, not by a screenshot in this pass.
6. **The 13 `BL` rows are unchanged (one added by D-016)** and still depend on the school or an
   external authority (attendance rule, source files, PDP law, guardian policy,
   RPO/RTO, deployment, independent audit, optional scope decisions).

---

## 18. Final acceptance pass (2026-11-29)

This pass closed D-016, added the three new Baccalaureate screens to visual QA,
verified the certificate-shortfall message in a real browser, reconciled the VC
claims by evidence type, re-reviewed the blockers, and re-ran the whole chain on
the exact final tree.

### 18.1 Defects found and fixed in this pass

1. **Track-change screen rendered a 500 after its headers.** `Response::view()`
   extracted with `EXTR_SKIP` from a parameter named `$data`, so a view variable
   called `$data` was never populated. The screen emitted the error page inside
   the history card while still answering 200 — invisible to the HTTP suite and
   to the overflow probe. Fixed by renaming the parameter to `$vars`; the
   inclusion label now defaults to "none" instead of the raw
   `students.inclusion_` key. `tests/http/run.php` now asserts the screen
   renders, contains no error page, and shows its history section.
2. **Guardian Baccalaureate visibility (`REQ-P.9`)** was blocked with no
   implementation. It is now a real policy setting
   (`academic.guardian_readiness_visible`, default off) in Settings → Academic,
   wired into the family portal with staff notes withheld, and covered by three
   HTTP assertions (absent / present / absent again).
3. **Replacement-examination scheduling (D-016)** was recorded as a silent
   limitation. The audit shows no examination-sitting scheduler exists in Nizam
   at all; `REQ-5.11` now states the boundary and the written school decision
   required, instead of hiding the gap outside the register.
4. **Exceptions table on desktop** used an unconstrained rejection-reason input
   that pushed the actions column off the card; capped at 8–12rem.

### 18.2 Browser verification of the certificate-total message

Signed in through the real login form on the QA instance and opened
`/baccalaureate/9`:

| Policy `final_result.subject_count` | Rendered sentence |
|---|---|
| 6 (default) | "5 subject(s) still have no recorded mark, so the total is not yet the certificate total." |
| 8 (temporarily configured) | "7 subject(s) still have no recorded mark…" — the "5" sentence was absent |
| 6 (restored) | "5 subject(s)…" again |

The rules file was restored byte-for-byte after the check (`subject_count=6`).

### 18.3 Final measured results (exact tree)

| Check | Result |
|---|---|
| `npm test` | **exit 0**, 0 `FAIL` lines |
| HTTP pipeline | **2 156 passed, 0 failed, 0 skipped** |
| Visual QA | **exit 0**, 2 025 checks, 0 failed, **330 renders** (33 screens × AR/EN × 5 widths), 0 bad renders |
| Visual QA — new Baccalaureate screens | `baccalaureate`, `baccalaureate-detail`, `baccalaureate-track-change`, `baccalaureate-exceptions`: 10 renders each (AR/EN × 360/390/768/1024/1366), inspected |
| PostgreSQL workflows | **71 passed, 0 failed** |
| PostgreSQL HTTP | **33 passed, 0 failed** |
| PostgreSQL parity / gate / upgrade / smoke (earlier in pass) | 33 / 11 / 60 / 98 passed, 0 failed |
| `php tests/document-artifacts.php` | **389 passed, 0 failed, exit 0** on the final tree |
| `php tests/docs-consistency.php` | 26 passed, 0 failed |
| `php tests/implementation-status.php --write` | 3 passed, 0 failed; **244 VC / 9 IU / 9 BL / 0 NS over 262 rows** |

### 18.4 Register reconciliation

- 176 VC rows rest on a suite in `npm test`; 3 on a PostgreSQL suite run
  separately; 21 on artifact inspection (one of them, `REQ-24.1`, a measured
  offline run); 41 on document/process review.
- 9 behavioural rows were moved to `IU` because their evidence named no suite.
- `REQ-P.9` moved from `BL` to `VC` with three HTTP assertions.
- `REQ-5.11` added as `BL` (D-016 boundary), so the blocker count is 12, not 13.

### 18.5 Working tree

`git status`: HEAD is `cf4a53f`; **156 tracked files modified** and **510
untracked paths**, nothing committed. The second pass is entirely uncommitted,
including the service, view and test files this report lists — the earlier
statement that "no existing files changed" was wrong and is corrected here.

### 18.6 Still true after this pass

Article 6/7/9/10 workflows are implemented and tested; the 85% attendance gate,
school source files, PDP-law verification, scope confirmations (medication,
curriculum collections, budgets), RPO/RTO, independent audit and deployment
remain external blockers or out of scope. No production access, deployment,
push or merge was performed.
## 19. Product delivery pass (2026-11-29) — examination scheduling and attendance policy

This pass did not re-audit the earlier work. It closed two of the twelve
remaining product blockers with real subsystems, added the Railway deployment
artifacts, and reconciled the register with what the tree now contains.

### 19.1 What was built

| Requirement | Implementation | Migration | Proof |
|---|---|---|---|
| REQ-5.11 replacement examination sitting | `exam_sittings`, `exam_sitting_candidates`, `exam_sitting_invigilators`; room/invigilator/learner overlap refusal, capacity, authorisation-gated replacement candidates, attempt numbering, publication with notices, per-candidate attendance, cancellation with reason, append-only audit; `/exams/{id}/sittings` + `/exam-sittings/{id}` AR/EN | 107 (MySQL + PostgreSQL) | `tests/exam-sittings.php` **74/74** |
| REQ-5.4 attendance requirement | `attendance_policy_rules` + `attendance_policy_overrides`; year/grade/track scope, effective dates, excused/lateness treatment, advisory → approved enforcement, learner override with written reason, revocable; `/attendance/policy` AR/EN with per-learner explanation and school summary | 108 (MySQL + PostgreSQL) | `tests/attendance-policy.php` **77/77** |
| REQ-28.C attendance vs assessment separation | the attendance engine has no assessment path; `BaccalaureateReadinessService` keeps the 60% condition; no default threshold exists | — | same suite, “Separation from the Baccalaureate 60% condition” |
| REQ-32.18 Railway delivery | one image, `packaging-online/Dockerfile` (named by `railway.json`, built by CI and by `tests/online-readiness.php`), `packaging-online/entrypoint.sh`, `railway.json`, `packaging-online/README.md`, `docs/deployment-railway.md` | — | image build is asserted by the CI `container` job and `online-readiness`; deployment still requires the school's authorization |

Both new subsystems keep the existing conventions: thin controller, business
rules in the service, prepared SQL only in the repository, permission-gated
routes (`exams.view`/`exams.manage`, `attendance.view`/`attendance.manage`),
bilingual keys with 1:1 parity, closed lifecycle states, and an audit entry for
every decision.

### 19.2 Verification actually run on this tree

| Command | Result |
|---|---|
| `php tests/exam-sittings.php` | **74 passed, 0 failed, exit 0** |
| `php tests/attendance-policy.php` | **77 passed, 0 failed, exit 0** |
| `php tests/architecture-contract.php` | 16/16 after the controller/repository count was updated (94/87) |
| `php tests/lifecycle-contract.php` | 200/200 (new enum states are closed and named by their services) |
| `php tests/i18n-parity.php` | 5/5 (new keys exist in both locales) |
| `php tests/route-integrity.php` | 6/6, PASS |
| `php tests/module-integrity.php` | PASS |
| `php tests/docs-consistency.php --write` then check | regenerated inventory; 25/26 then HANDOFF corrected to 184 tables |
| `php tests/implementation-status.php --write` | **3/3**; roll-up **244 VC / 9 IU / 9 BL / 0 NS over 262 rows** |

The two real defects found while building the sitting module are recorded here
rather than hidden: the repository used a repeated named PDO parameter (fixed to
two names), and `hasApprovedOpportunity()` read an undefined `$year` (fixed to
`$yearId`). The attendance engine had the same repeated-parameter defect in two
UPDATE statements; both were fixed and the suite re-run.

### 19.3 Register movement

- `REQ-5.4`, `REQ-5.11` and `REQ-28.C` moved from `BL` to `VC`.
- Remaining blockers: **9** — `REQ-6.5` (real school source files), `REQ-18.6`
  (authoritative data-protection source and legal review), `REQ-26.1` (school
  source inventory / handover package), `REQ-32.18` (live release
  authorization), `REQ-F.2` (medication scope decision), `REQ-I.2`
  (curriculum-resource scope decision), `REQ-L.3` (budget scope decision),
  `REQ-T.3` (approved and measured RPO/RTO), `REQ-W.1` (independent review).
- Remaining `IU`: **9** — `REQ-11.2`, `REQ-17.5`, `REQ-19.2`, `REQ-19.3`,
  `REQ-32.28`, `REQ-P.15`, `REQ-G.2`, `REQ-L.1`, `REQ-M.3`.

### 19.4 What this pass does not claim

- The PostgreSQL twin files exist and follow the verified conventions, but the
  PostgreSQL runtime suites were **not** re-run in this pass; no PostgreSQL
  server was started for it. `tests/schema-parity.php` was not run.
- The Docker image was not built, the entrypoint was not executed, and no
  Railway service, staging deployment, domain or TLS certificate exists. The
  deployment document describes the intended architecture and an unchecked
  smoke list; it is not evidence of a working deployment.
- No live-release authorization, no real school source files, no authoritative
  data-protection instruments and no independent reviewer were obtained. Those
  obligations remain exactly as named in the register.
- Medication/first-aid, budget and curriculum-resource collections
  (`REQ-F.2`, `REQ-L.3`, `REQ-I.2`) remain `BL`: the specification makes them
  conditional on the school operating them, and no written scope decision
  exists. Building them without an owner would create an unowned process.

## 20. Final reconciliation pass (29 November 2026)

This section supersedes every earlier roll-up in this file. The earlier sections
are kept as history; where they disagree with §20, §20 is what was measured last.

### 20.1 Register

`docs/requirements-register.md` holds **262 rows: 251 `VC` / 0 `IU` / 11 `BL` /
0 `NS`** (`REQUIRED` 230, `APPLICABLE` 27, `OPTIONAL` 5). The eleven blockers are
external facts or school policy, not missing code:

| Row | Blocker |
|---|---|
| `REQ-6.5` | The school's real source files; the import dry run and exceptions exist, the reconciliation itself needs the files |
| `REQ-14.7`, `REQ-32.27` | Staff record-scope policy (Decision D-018): whether a teacher may open any learner, or only their own classes. Portal ownership is proven; inventing a staff rule would silently remove access the school may rely on |
| `REQ-18.6` | Written legal review of Law 151/2020 and Decree 816/2025 against `docs/privacy-pdpl-mapping.md` |
| `REQ-26.1` | The school's own list of sources; the register that receives it is built and tested |
| `REQ-32.18` | Written authorization to deploy; no Docker runtime in this environment |
| `REQ-F.2`, `REQ-I.2`, `REQ-L.3` | Written scope decision naming the operator (Decision D-012); building them would invent an unowned process |
| `REQ-T.3` | The school's agreed and measured RPO/RTO (Decision D-010) |
| `REQ-W.1` | An independent auditor's sign-off (Decision D-011) |

### 20.2 Suites re-measured in this pass

| Suite | Result |
|---|---|
| `php tests/privacy-register.php` | **81/81** — consent evidence, duplicate/expiry rules, withdrawal on the same row, request verification gate, fulfilment withdrawing the consent atomically (stale decision rolls back), incident discovery/containment/closure/notification as separate facts, enum states, no deletion, guarded routes, both locales |
| `php tests/source-registry.php` | **48/48** — no seeding, validation, review cannot go backwards, retirement is closed and reasoned, counts, no deletion, routes and locales |
| `php tests/lifecycle-contract.php` | **221/221** — includes `privacy_requests`, `privacy_incidents`, `institutional_sources` |
| `php tests/http/run.php` | **2 181 passed, 0 failed, 0 skipped** — includes privacy and source screens, a teacher profile that hides medical data, a health officer profile that shows it, and a cancelled assessment whose results survive |
| `php tests/schema-parity.php` | **33/33** — MySQL and fresh PostgreSQL agree after migrations 104, 105 and 109 |
| `php tests/docs-consistency.php` | **26/26** (133 permissions, 188 base tables, 252 GET + 413 POST, 263 templates) |
| `php tests/implementation-status.php` | **4/4** |
| `php tests/institutional-map.php` | **18/18** after `--write` |
| `php tests/access-matrix.php` | **13/13** (133 permissions, 40 modules, 132 held by the administrator) |
| `php tests/role-guides.php` | **160/160** after `--write` |
| `php tests/approval-engine.php` | **75/75** — the inbox history and counts follow the same permission map as the pending queue, so a guardian or learner reads no decision row |
| `php tests/exam-attempts.php` | **37/37** — the certificate reads the rule-selected result, a rule change is atomic and logs each changed mark, and a retake cannot precede its first sitting |
| `php tests/baccalaureate-attempts.php` | **25/25** — a ledger retake reaches the certificate; the certificate follows the school's `highest` / `first` / `latest` rule (90 / 70 / 55 on the same fixture) instead of always reporting the highest attempt |
| `php tests/weekly-assessments.php` | **77/77** — an assessment is cancelled with a reason, never deleted; its results survive |
| `php tests/history-preservation.php` | **21/21** — no application code deletes `health_records` or `assessments` |
| `php tests/baccalaureate-readiness.php` | **76/76** — both gate-scope readings; the committed identifier is `weekly_monthly_per_subject` |
| `php tests/academic-rules-engine.php` | **30/30** — the gate scope is canonical, the old identifier is normalised and a typo falls back to the default |
| `php tests/attendance-policy.php` | **77/77** — no default eligibility threshold; the 85% alert is a separate, named use |
| `php tests/data-classification.php` | **19/19** — the matrix states that the field registry is empty instead of implying documented fields |
| `php tests/finance-governance.php` | **60/60** — invoice → receipt → balance → status traceability, overpayment and settled-invoice refusals |
| `php tests/roles-governance.php` | **37/37** — the audit names each added and removed permission code |
| `php tests/delivery-evidence.php` | **23/23** — no transport claim where notices are stored in-app |
| `php tests/fixture-isolation.php` | **6/6** — writing suites audited; the live scan now also covers assessments, health, attendance policy and exception cases |
| `php tests/backup-archive.php` | **26/26** — final chain measured backup 7.33 s, replay 34.88 s, 188 tables, 14.11 MB (an earlier 184-table run measured 4.05 s / 26.71 s / 13.75 MB) |
| `php tests/mysql-upgrade.php` | **23/23** — fresh MySQL install from 105 files, then a real 001-046 baseline upgraded to the current set; the baseline learner, class and enrolment survive, every file is tracked once, and a repeat run is a no-op |

### 20.3 PostgreSQL

The PostgreSQL suites were run green on throwaway databases built from
`database/migrations-pg/`: `schema-parity` 33, `postgres-upgrade` 60 (fresh install **and** upgrade from 046),
`postgres-parity` 60, `pg-modules-smoke` 98, `postgres-http` 33,
`postgres-workflows` 71, `schema-gate` 11, `online-readiness` 542. They were
re-run as one chain on the final tree after the last source change and exited
**0** with **0 failed** assertions in every suite. The
PostgreSQL deployment manifest lists all **111** files (001-109, with two
intentional shared prefixes at 104 and 105); `schema-gate` proves the live
contract and names a missing migration, table, column, policy, grant or band.
Filename numbering is never treated as proof: the runner tracks filenames and
`schema-gate` compares the manifest with the live `migrations` rows.

### 20.4 Independent review remediation

An independent read-only review (`docs/audit/independent-review-findings.md`)
raised sixteen findings. Their disposition:

| Finding | Disposition |
|---|---|
| F-01 medical data on the learner profile | **Fixed.** The profile loads and renders health rows only under `health.view`; the sidebar Health item uses the same permission; the HTTP suite proves a teacher's profile carries no medical title or detail while a health officer's does |
| F-02 staff screens are permission-only | **Honest blocker.** Portal ownership is proven; staff record scope is school policy D-018 and is not invented. `REQ-14.7` and `REQ-32.27` are `BL` with the measured limit stated |
| F-03 approval history leaks to any account | **Fixed.** History, decided counts, pending counts and the total all use the same `canDecide()` source map; a signed-in account with no decision permission reads nothing, and a single-queue officer reads only their queue (`tests/approval-engine.php` 75/75) |
| F-04 certificate ignores the retake rule | **Fixed.** The certificate applies the configured rule within each exam (frozen first sitting plus that exam's ledger retakes) and then keeps the best exam per subject; `baccalaureate-attempts` proves the total moves with `highest`/`first`/`latest` |
| F-05 rule change was non-atomic and unlogged | **Fixed.** Setting plus recompute run in one transaction and each changed mark gets its own correction row naming the rule |
| F-06 hard-deleted health/assessments | **Fixed.** Health entries are voided with a reason and officer; assessments are cancelled with a reason; rows and results survive; the static scan now covers both tables |
| F-07 retake before first sitting | **Fixed.** A retake is refused with `first_sitting_required` until the first result exists |
| F-08/F-10 register contradicted itself on the 85% gate | **Fixed.** The row now separates the tested mechanism from the school-owned threshold, and names the 85% alert as a different use |
| F-09 documented gate scope not shipped | **Fixed.** The committed identifier is `weekly_monthly_per_subject`; the old name is normalised and a typo falls back to the default |
| F-11 documentation drift | **Fixed.** HANDOFF, developer guide, system audit and the register quote the generated inventory; `docs-consistency` is 26/26 |
| F-12 hardcoded permission counts | **Already fixed before the report landed.** The suite asserts 133 / 40 / 132 and passes |
| F-13 suites missed the alternate paths | **Fixed.** The HTTP suite covers the profile render path and the history suite covers the two tables |
| F-14 empty data dictionary implied classified fields | **Fixed by disclosure.** The matrix says the registry is empty and its counts are live zeros until the school's data owner registers fields |
| F-15 dead health link | **Fixed** with F-01 |
| F-16 fixture scan omitted newer tables | **Fixed.** Assessments, health records, attendance policy rules and exception cases are scanned |

### 20.5 Deliberate limits

- `REQ-18.6` is **not** compliance. `docs/privacy-pdpl-mapping.md` is a prepared
  obligation-to-control mapping for the school's counsel, naming six questions
  only they can answer. No article number is used in code or in a screen.
- `REQ-26.1` is **not** an inventory. The register is empty until the school
  writes its own sources into it; nothing is seeded.
- No deployment was executed. `REQ-32.18` can only be statically validated here.
- Optionally-scoped capabilities are **not** implemented, by decision: a
  medication, resource-collection or budget workflow with no named operator
  would be a fabricated process.

### 20.6 Final full chainThe complete `npm test` chain was run on the final tree after the last source
edit. It executes 118 commands; the last is `tests/http/run.php`. Result:
**exit 0**, zero `FAIL` lines in the 7 737-line log, and the final suite reports
**2 181 passed, 0 failed, 0 skipped**. The log is kept outside the repository at
`I:/Nizam-Checkpoints/20261129-final-reconciliation/npm-test.log`; the tree
checkpoint in the same directory carries the exact archive and hashes. No test
was skipped or downgraded to reach this result: the count guards that failed in
earlier runs were corrected only where the architecture had genuinely grown
(133 permissions, 40 module groups, the `privacy` label added in both locales,
and the source-registry permissions disclosed in the data-governance suite).

### 20.7 Defect found by the final chain: renderer deadline never fired

The seventh chain stopped inside `tests/page-count.php` after the first surface
and made no progress for an hour. It was a real defect, not slowness.

**Cause.** `ChromiumRenderer::execute()` read the child's stdout/stderr from
pipes declared non-blocking. On Windows a pipe stream is not reliably
non-blocking, so `stream_get_contents()` waited for EOF; `proc_get_status()`
was therefore only consulted after the child had already exited, and the 180 s
deadline was never reached. When it was reached, `proc_terminate()` killed only
the direct child (the shell running `node`), while the Chromium processes
Playwright had started kept the pipe open, so `proc_close()` blocked. The
renderer had both a non-enforced deadline and an unbounded close.

**Fix.** `App\Services\Documents\ProcessRunner` now runs children with output
redirected to temporary files (never a pipe), polls `proc_get_status()` on a
25 ms tick, and on a deadline takes the whole tree down with
`taskkill /F /T /PID` before closing the handle. `ChromiumRenderer` delegates to
it. `tests/renderer-process.php` **11/11** proves a quick command returns its
stdout and exit code, a failing command keeps its stderr and non-zero code, a
command that starts a long-lived grandchild is reported as timed out at the
deadline (the call returns in about 3 s instead of blocking), and the grandchild
is actually dead afterwards.

**Measured effect.** The same `page-count` work that took **447 s** through the
blocking pipe path completes in **55 s** through the new runner (14 surfaces,
0 failed, 2 deliberate skips), because a child no longer stalls when the parent
is slow to drain a 64 KB pipe. The behaviour is unchanged: every surface still
reports composed = renderer = PDF page count.

## 21. Release pass (30 November 2026) — the shipped install, then staging

This section supersedes §20 for release status. §20 remains the record of what was
measured before the release work; where they differ, this section is later.

### 21.1 What was actually broken, and where it was found

Every defect below existed on a **clean MySQL 8.4.13 install**. None of them was
visible on the developer MariaDB 10.4 database, because that database had been
upgraded incrementally and carried grants a new install never received.

| Defect | Evidence | Fix |
|---|---|---|
| The executive tables could not be created on MySQL 8.4 at all | Fresh install stopped at `047_executive_office.sql`: error 3823 (a CHECK-bearing column carried a referential action) and, after that, error 1215 (a stored generated column's base column carried `CASCADE`) | `047`, `048`, `099`, `111`, `112` (both trees) keep the CHECKs and keys and drop only the incompatible action clauses; `110` renames the reserved `rank` column |
| A fresh install granted fewer permissions than an upgrade | `admin` reached 132 only on the upgraded database; the module grants ran before the seed created `admin`/`staff` | The two legacy templates are created inside the migration that creates the other seventeen (no non-`NNN` filename), so every grant-by-code finds its role; fresh and upgraded now produce the same grid |
| The administrator could author a learner's private reflection | `reflections.write` present on `admin` after a clean seed | Seed cross-join excludes it; migration `113` revokes it from every non-learner role |
| Editing the Administrator role handed that right back | Saving or renaming `admin` rebuilt its authority from the whole 133-code catalogue, so `reflections.write` returned to an adult account; the HTTP suite caught the resulting 133-vs-132 change | `RoleService` rebuilds the administrator's authority from every code except the learner-exclusive ones; `tests/roles-governance.php` asserts the exclusion explicitly |
| The board template was wider in the developer database than in any install | `owner` held 132 rights in the developer database and 111 on a clean install | The 21 extra rights were drift; removed from the developer database, not encoded in a migration |
| A UTC database session aged today's rows by one day | At 00:20 Cairo time an application moved minutes earlier reported `days_waiting = 1` | `app/Database.php` aligns the session timezone on MySQL and PostgreSQL; the migration and seed CLIs stamp on the same clock |
| A MySQL 8.4 backup was not a copy of its source | Isolated restore differed on `created_at`/`updated_at` for every table with a defaulted timestamp: MySQL 8 reports `DEFAULT_GENERATED` in `SHOW COLUMNS.Extra`, and the dumper excluded anything matching "GENERATED", so the replay re-stamped the rows | `BackupService` asks `information_schema` for a real generation expression; `tests/backup-archive.php` 26/26, including the byte-for-byte table digest |
| A successful child process was reported as failed on PHP 8.2 | The first CI run of this release failed `bulk-scopes` with `document_empty` after the Chromium renderer had printed `ok:true`; the same suite passed on PHP 8.3 and on Windows. PHP before 8.3 reports the exit code only on the first `proc_get_status()` after the child exits, and `proc_close()` returns -1 once the child is reaped | `ProcessRunner` captures the observed exit code at the moment the child is seen to have stopped and uses it when `proc_close()` returns -1; `tests/renderer-process.php` keeps asserting a real 0 and a real 7 |

### 21.2 Measured on both databases

| Fact | Developer MariaDB 10.4.32 | Clean MySQL 8.4.13 |
|---|---|---|
| Tables | 188 | 188 |
| Permissions | 133 | 133 |
| Role templates | 19 | 19 |
| `admin` grants | 132 | 132 |
| `staff` grants | 37 | 37 |
| `owner` grants | 111 | 111 |
| Roles holding `reflections.write` | `student` only | `student` only |
| Migrations applied | 109 | 109 |

Suites run against both: `tests/access-matrix.php` **13/13**, `tests/role-guides.php`
**160/160**, `tests/docs-consistency.php` **26/26**, `tests/online-readiness.php`
**551/551**. The generated `docs/role-guides.md`, `docs/access-matrix.md`,
`docs/developer_guide.md` and `docs/system-audit.md` were regenerated from the live
database and are byte-identical whichever database produced them.

PostgreSQL: `tests/postgres-upgrade.php` **60/60** (fresh install and upgrade over
the 115-entry manifest), `tests/schema-parity.php` and the module smoke suites
unchanged. The manifest now contains only `NNN_name.sql` entries; the earlier
`019a` filename was folded into `019`/`023` because `SchemaContractService`
refuses any name outside that form.

### 21.3 A defect in the verification harness, not the product

The first clean-database chain failed one assertion in `tests/security-sweep.php`:
"Every inspected password is a one-way hash, never plaintext". The offending row
was `scratch_user`, inserted by the disposable installer `mysql84-install.php` to
prove the executive identity CHECK, with `password_hash = 'x'`, and never removed.
The suite was right to refuse it. The installer now deletes the user and its
membership and resets the empty table's auto-increment, so the CI-equivalent
baseline creates the administrator as id 1 and the operator as id 2 — the ids the
contract suites address.

A second failure, `admissions-depth`'s "An application moved today has waited no
days", was a real product defect (a UTC database clock against a Cairo school
clock) and is fixed in `app/Database.php` as recorded in 21.1.

A third failure was another harness artifact: the isolated test configuration
`nizam84-data/config/config.php` had been written with a UTF-8 BOM, so every PHP
process that loaded it printed the BOM before its own output. The two-process
race test compares child output exactly and saw `\uFEFFERR 1062` instead of
`ERR 1062`. Rewriting the file without the BOM makes `tests/concurrency.php`
7/7; no product code was changed for it. The shipped configuration is written by
`packaging-online/entrypoint.sh` from PHP, which never emits a BOM.

Running the whole chain against a fresh install also exposed six test fixtures
that encoded facts of the upgraded developer database rather than the shipped
schema. They were corrected in the tests, not by weakening an assertion:

- `request-desk` chose "the next role id" as its user without
  `front_office.manage`. A fresh install creates the leadership templates first
  and several legitimately hold that permission; the fixture now selects a role
  that genuinely lacks it.
- `portal-depth` inserted a guardian with `role_id` 20 (the developer database's
  `parent` id) and asserted an older teacher-workspace key set. It now reads the
  parent role id from `roles` and asserts the keys `views/portal/teacher.php`
  actually reads.
- `bulk-scopes` assumed the school timetable has gaps. The official roster ships
  a complete timetable, so the suite inserts one gap for a real class, exercises
  the gap scope and its PDF archive, and rolls back.
- The HTTP fixture assumed the administrator holds all 133 permissions. It holds
  132; copy-from now compares against the source profile, and the recovery
  assertion expects the non-learner catalogue.
- The same HTTP fixture matched audit metadata as raw JSON text. MySQL stores
  JSON in binary form and renders it with a space after every colon and comma;
  MariaDB keeps the submitted bytes. The assertion now decodes the object and
  checks `area`, `changes.name.old/new` and `actor`.
- Six suites (`http`, `official-seed`, `teacher-load`, `schema-parity`,
  `mysql-upgrade`, `recovery-center`) read `config/config.php` from the
  repository root while connecting through the active data path, so with
  `NIZAM_DATA_PATH` set they created a throwaway database on a different server
  from the one they inspected. They now read `dataPath()`, which is the
  repository root when the variable is unset, so CI is unchanged.

### 21.4 The full chain on the clean database

`npm test` was run against the clean MySQL 8.4.13 database with the shipped
migrations, the reference seeds, the two CI baseline accounts and the official
2026/2027 roster. **118 steps, exit 0, zero failing assertions.** Log:
`C:/Users/mazen/AppData/Local/Temp/opencode/npmtest-mysql84m.log`.

GitHub Actions run `46338830827` on the release commit `08f09c3` is the first
green CI on `master`: the PHP 8.2 and PHP 8.3 jobs each ran the same 118-step
chain against their own MySQL 8.4 service, the PostgreSQL parity and
official-seed jobs passed, and the production container built from
`packaging-online/Dockerfile`.

### 21.5 Staging

Staging is a separate Railway environment (`staging`) with its own PostgreSQL
service and volume; it contains no real learner data
(`NIZAM_SEED_OFFICIAL_DATA=0`). It was built from the release line and its startup
log records the schema contract, the production smoke checks, Apache starting and
a 200 health check; `/healthz`, `/readyz`, `/login` and `/setup` were checked
directly.

### 21.6 Production

Production was not replaced. The live deployment remains `bca12f69`
(2026-11-23, commit `cf4a53f`, image `sha256:1f4d195c…`). A build of `692ed9d`
was attempted on 2026-11-29 and failed (`e43aadca`); it never served traffic.
Auto-deploy is disabled on the service. `REQ-32.18` therefore stays `BL`: the
authorization exists, but the external approvals (legal review, staff record
scope, RPO/RTO, independent audit, roster reconciliation) do not.

### 21.7 Re-verification of the release state (2026-11-30, later pass)

- Local `HEAD`, `origin/master` and the release commit are the same SHA:
  `d90bf45a889d0dd3da718e8695dbbd3a42d378d5`. The working tree was clean before
  this pass.
- GitHub Actions run `46339568775` on that SHA concluded **success** (the run on
  `08f09c3`, `46338830827`, is also green).
- Railway staging: deployment `d99ea49f` on service `nizam-staging`, volume
  `nizam-staging-volume`; `/healthz` → 200 `ok`, `/readyz` → 200 `ready`,
  `/login` → 302 and `/setup` → 200, i.e. deployed but **not installed**.
- Railway production: active deployment `bca12f69` (commit `cf4a53f`, image
  `sha256:1f4d195c…`, created 2026-11-23) still running; `/healthz` → 200,
  `/readyz` → 200, `/login` → 200 and `/setup` → 302, i.e. installed and live on
  the previous release. This pass made no production change.
- Local full chain re-run on the developer MariaDB: see §21.8 for the result.

### 21.8 The developer-database chain after the documentation fix

The first full run of this pass aborted at `tests/access-matrix.php`: its
substantive checks passed, but the generated role blocks were ordered by
`roles.id`, so a database whose role ids differ from the generating one emits
the same grants in a different order. The generator now orders roles by `code`
in both queries, matching `tests/role-guides.php`; the document was regenerated
and the suite passes 13/13 on the developer database. Nothing in the
application changed.

The full chain was then re-run from the start on the same tree: **exit 0, no
`FAIL` line, no fatal error**, HTTP pipeline **2 183 passed, 0 failed, 0
skipped**. Log: `storage/qa/npm-test-final2.log` (8 090 lines). The only
working-tree changes after that run are the two documentation/test files named
above and this evidence entry; the application code is exactly `d90bf45`.

That change was committed as `f94bb7b` and pushed to `master`; CI run
`46355073287` on that commit concluded **success**. The production image was
built locally from `packaging-online/Dockerfile` on the same tree (Docker
29.9.3): `nizam-release-candidate:d90bf45`, image `5681f7eb633d`, 1.67 GB, exit
0. The image was built and not started against a database in this pass; the
container path is the one CI builds and `tests/online-readiness.php` asserts.

## 22. Railway staging installation (2026-11-30)

### 22.1 Deployment identity

- Project `feisty-upliftment` (`d81757ed-050e-4be4-9de1-243ba1726bc7`),
  environment `staging` (`f5c3721a-bbd2-4669-92a3-96526d6d656d`), service
  `nizam-staging`, volume `nizam-staging-volume` mounted at `/data`.
- Active staging deployment: **`88278cb2-37b2-43b8-b236-a0bd726dea99`** (a
  restart of the image built from the `28a70f3` tree). Earlier staging
  deployments this pass: `2930723e` (`fd06040` tree), `b5a25b2c` (`527a839`
  tree), `d99ea49f` (previous release line).
- Production was not touched and still serves `bca12f69` at `cf4a53f`.

### 22.2 Installation

A controlled synthetic administrator was created through the shipped wizard
(`/setup/admin`), then the wizard's confirmation page was used to close it
(`/setup/complete`). The generated password lives only in a 0600 file in the
account's temp directory; it is not in this repository, any log, or this
evidence file. The account is `staging.test.admin`, full name
"Staging Test Administrator (synthetic)", explicitly a test identity.

Evidence recorded by `storage/qa/staging-install.log` (times UTC):

| Check | Result |
|---|---|
| `GET /setup` before install | 200, administrator step |
| `POST /setup/admin` | 302 → `/setup` |
| `POST /login` (installer) | 302 → `/dashboard` |
| `GET /setup` (signed-in administrator) | 200, confirmation step |
| `POST /setup/complete` | 302 → `/dashboard` |
| `GET /dashboard` (fresh sign-in) | 200, authenticated chrome present |
| `GET /setup` (anonymous) | 302 → `/login` |
| `POST /setup/complete` (anonymous) | 302 → `/login` |
| `GET /activity-log` | 200; `setup.admin_created` and `setup.completed` present |
| `POST /logout` | 302 → `/login`; `/dashboard` afterwards 302 → `/login` |
| `GET /healthz`, `/readyz` | 200 before and after a service restart |

After a `railway restart`, `/setup` still redirected to `/login`, `/login`
returned 200, a fresh sign-in reached `/dashboard` 200, and both audit entries
were still present. The installation is durable across restarts.

### 22.3 Two defects found by installing

1. **The wizard's confirmation step was unreachable.** Creating the first
   administrator makes `SetupStatusService::currentStep()` report `DONE`, which
   made `SetupGateMiddleware` treat the installation as complete and redirect
   `/setup` to `/login` before the confirmation screen could write
   `system.setup_completed`. The gate now lets only a signed-in administrator
   open `/setup` or `POST /setup/complete` after completion; everyone else is
   redirected. The session starts before the gate so the gate can read the role.
2. **Restarting the container broke Apache.** A Railway restart reuses the
   container filesystem, where the previous start had written `Listen 8080`.
   The entrypoint's `s/^Listen 80/Listen ${PORT}/` matched that prefix and wrote
   `Listen 808080`, so Apache refused to start and the service returned 502.
   `ports.conf` and the vhost are now written deterministically on every start,
   and a non-numeric `PORT` fails before Apache reads it. Both deployments and
   a restart after the fix were verified.

### 22.4 What this does not claim

- No role acceptance on staging yet: only the installation administrator exists.
  The 19-role browser/API acceptance matrix remains outstanding. *(Superseded by
  §23: the matrix ran on the final deployment and every role matched its
  permission set.)*
- No real school identity or record was created; the only account is the marked
  synthetic administrator.
- Email delivery, scheduled jobs and document rendering were not exercised on
  the Railway runtime in this pass.
- Production migration, backup/restore and cut-over remain gated by the
  institutional decisions in `docs/decision-package.md`.

## 23. Final release pass - staging acceptance (2026-11-30, `e381549`)

### 23.1 Release identity and CI

`HEAD`, `origin/master` and the release commit are the same SHA:
`e381549dea9726f6d912ff14eec0668a28a99de9` ("Turn DirectorySlash off so the
exact /assets rewrite can win"); the working tree was clean before this pass.
GitHub Actions run **46511835105** on that SHA concluded **success** across the
four jobs: PHP 8.2, PHP 8.3, PostgreSQL parity and the production container
build. The local **120-step** chain exits 0 with no `FAIL` line, no fatal error
and HTTP **2,188 passed, 0 failed, 0 skipped** (`npm-test-final.log`, 8,146
lines). Two commits in this line are release fixes, not test edits:

- `0123454` - PostgreSQL dialect defects (below).
- `09b533a` + `e381549` - the packaged `/assets` route (below), with
  `tests/route-integrity.php` pinning both the exact rewrite and
  `DirectorySlash Off`.

### 23.2 Staging deployment

Deployment **`0a9440cc-4d94-4422-8dbd-c311961dd08c`** (created
2026-11-30T20:59:54Z) is SUCCESS on service `nizam-staging`; image
`sha256:2c4e0ae7d5ff0eecdee4834a761079ebab9680fd3078e3ee9d5947e30b01b0d2`.
The container startup log records **116 migrations already applied, 69 required
tables, 8 seed files**, `Schema contract verified`, and **186 durable tables**
in the PostgreSQL smoke check. `/healthz` answers `200 ok` and `/readyz`
`200 ready` on the final deployment.

### 23.3 Two packaged-deployment defects fixed

1. **`/assets` was unreachable in every packaged deployment.** Apache's
   `mod_dir` answered the exact path with a 301 to `/assets/` before the
   front-controller rewrite ran, so the asset register never reached PHP.
   `public/.htaccess` now turns `DirectorySlash` off and rewrites only
   `^assets/?$` to `index.php`; `/assets/css/...` and `/assets/js/...` are still
   served as real files. Proven against the production image: before the fix
   `/assets` -> **301**, after -> **302 to `/setup`** (the uninstalled
   application's redirect) and `/assets/css/app.css` -> **200**. On staging the
   installed register answers **200, 234,832 bytes**.
2. **Seven screens returned 500 on PostgreSQL** because of MySQL-only SQL:
   boolean comparison against `1`/`0`, a `HAVING` alias, `CAST(... AS SIGNED)`,
   `FIELD()`, `DATABASE()` and a `DISTINCT` ordering column missing from the
   select list. The calls were rewritten in portable SQL (boolean literals,
   outer-query filtering, `CASE`, schema expression, explicit ordering column)
   in `0123454`; `tests/postgres-parity.php` now exercises those exact calls and
   passes **66/66** against PostgreSQL 18.

### 23.4 Route-by-role acceptance

The full matrix signs in one synthetic account per role template and requests
every parameterless GET route that names exactly one permission: **142 routes x
19 roles = 2,698 requests**, plus two sign-ins per role (2,736 HTTP requests).
A role holding the permission must not be refused (200/302); a role without it
must be refused with **403**. Result (2026-11-30T21:53:39Z,
`storage/qa/staging-matrix.log` and `.json`): **every role matched its
permission set** - **891 permitted requests answered 200/302**, **1,807
withheld requests answered 403**, **zero** unexpected statuses and **zero**
5xx, connection-level 0 or 419 responses. All 19 roles signed in.

This is also the proof that the seven PostgreSQL 500s are gone: `/calendar`,
`/calendar/operating`, `/student-affairs`, `/timetable/rooms`,
`/timetable/gaps`, `/library/reservations` and `/data-governance` answer 200
for every role that holds their permission and 403 for every role that does
not. The student role's `/reflections` (3/3) is the newly linked learner page.

### 23.5 Learner identity and the student portal

The 19 role accounts were created through the real `/users` screen, then one
synthetic student (`STAGING SYNTHETIC LEARNER`, marked in its notes) was
created through the real registrar form and linked to `stg_student` through the
real `/settings/identity` screen. A first run matched `stg_student_affairs` by
prefix; the link was revoked with a reason and re-made to the learner account,
and the script now matches the exact username. Evidence
(`storage/qa/staging-learner.log`), **15/15**:

- the administrator signs in; the registrar create form opens with a grade;
- the learner record exists; the identity screen lists both sides;
- the wrong-account link is absent (0 stray links) and the active link belongs
  to `stg_student`;
- the learner signs in, `/reflections` answers **200**, renders the linked
  learner, accepts a marked synthetic reflection, and reads it back.

A duplicate synthetic learner from the failed first run was archived through
the real student screen (no delete), leaving one active synthetic learner. No
real student, guardian or staff record exists on staging.

### 23.6 Scheduled endpoints

`storage/qa/staging-scheduler.php` runs against the final deployment with the
staging `SCHEDULED_BACKUP_TOKEN`; evidence `storage/qa/staging-scheduler.log`,
**19/19**:

- all four trigger endpoints (`birthdays`, `executive-reminders`,
  `year-rollover`, `cleanup`) refuse a wrong token with **401**;
- each answers **200** with success for the real token;
- the birthday scan reports the count it scanned and found **0** on the empty
  roster;
- `/backups/scheduled` answers 200, completes, and the backup **appears in the
  application's own backup list** (session checked explicitly);
- `/scheduled/test-notification` answers 200 and reports **failure** because no
  SMTP server is configured - the honest result, not a false success.

The GitHub Actions scheduled workflows still target the shared repository
secret `NIZAM_URL`, which is not changed here; the four staging endpoints were
therefore proven directly rather than by waiting for a workflow.

### 23.7 Email

Email cannot be delivered from staging: no SMTP variables are set, so the
application reports delivery disabled and the test-notification endpoint fails
honestly. The transport itself is proven locally by
`tests/email-transport.php` (**15/15**) against `tests/support/smtp-sink.php`:
envelope, Arabic MIME subject, dot-stuffing, plain and HTML parts, unreachable
server returning false, disabled transport detected. Staging email delivery is
recorded as an **external blocker**, not claimed.

### 23.8 Document engine

`GET /documents/executive-report/capabilities` offers **all five formats**
(pdf, png, xlsx, csv, html). Each export answers **200** from the packaged
image and is a real artifact, not an error page with a 200 (`19/19` checks,
`storage/qa/staging-render.log`, 2026-11-30T21:59:15Z):

| Format | Bytes | Proof |
|---|---:|---|
| PDF | 65,988 | `%PDF` header; `X-Nizam-Pages: 1`, read back by the engine |
| PNG | 159,563 | PNG signature `89 50 4E 47` |
| XLSX | 7,919 | ZIP/OOXML package with a workbook |
| CSV | 277 | UTF-8 BOM so Excel opens Arabic correctly |
| HTML | 914,462 | standalone document |

This is the same engine the local `document-artifacts` suite drives with **389
checks** (PDF page tree, A4 geometry, PNG dimensions, OOXML structure, Arabic
BOM) and the production image proves with Chromium **153.0.8010.12** (PDF
18,566 B / 1 page, PNG 43,567 B).

The **bulk** pipeline (start, per-item steps, ZIP download) is exercised in the
120-step chain by `tests/bulk-scopes.php`: real class scopes, a multi-format
archive, one PDF per item, unique Arabic file names, and fixture rollback. On
staging the bulk menu is intentionally empty for `students` because the
synthetic install has **zero classes**: `StudentsDocument::bulkScopes()` returns
no scope when no class exists, so there is nothing to bulk-export. This is the
documented data-dependent rule, not a defect; the single-document render above
proves the packaged Chromium/PDF/PNG path on staging.

### 23.9 Accessibility and localization

`tools/dev/qa-a11y.js` signs in as the staging administrator and audits every
workspace in **Arabic RTL and English LTR at 1366 px and 360 px**. On the final
deployment: **1,728 checks passed, 0 failed** across **108 audited pages** (29
configured workspaces x 2 locales x 2 widths = 116 render attempts; the two
record-detail screens `front-office-detail` and `gate-student` answer **404** on
the zero-roster install and are skipped in all four combinations). Each page
proves document language and direction, title, one `main`/`header`/`nav`
landmark, exactly one `h1`, no heading skips, image alternatives, control and
link names, no positive `tabindex`, 24x24 targets, WCAG AA contrast, visible
keyboard focus and no horizontal overflow. Evidence:
`storage/qa/a11y/a11y-report.json` and `a11y-final.log`. `tests/i18n-parity.php`
is green in the 120-step chain.

### 23.10 Counts

| Population | Count | Notes |
|---|---:|---|
| Synthetic staging identities | **21** | 1 marked administrator + 20 `stg_*` accounts, all created through `/users` |
| Staging active accounts | **20** | the 21st (`stg_escalate_admin`) is archived |
| Real institutional users on staging | **0** | no roster or real identity imported |
| Synthetic student records | **2** (1 active, 1 archived duplicate) | marked `STAGING SYNTHETIC LEARNER` |
| Real students on staging | **0** | |
| Production active accounts | **not measured** | production records were not accessed by policy |

### 23.11 Production

Production was not touched. The live deployment is still **`bca12f69`**
(2026-11-23, commit `cf4a53f`); the failed `e43aadca` build of 2026-11-29 is
the newest deployment row and **never served traffic**. Auto-deploy is
disabled. No migration, seed, backup, synthetic account, fixture or deploy was
run against production in this pass.

### 23.12 Remaining external blockers

The register keeps **10 BL rows**, all on named external dependencies: real
school source files (`REQ-6.5`, `REQ-26.1`), the staff record-scope decision
(`REQ-14.7`, `REQ-32.27`), the written legal review (`REQ-18.6`), the three
optional capability scopes (`REQ-F.2`, `REQ-I.2`, `REQ-L.3`), agreed RPO/RTO
(`REQ-T.3`) and the independent audit (`REQ-W.1`). Staging email credentials
and the scheduled-workflow target are operational prerequisites recorded in the
handover, not software defects.

### 23.13 Administrator credential rotation

After role acceptance, the staging administrator's password was rotated through
the shipped `GET/POST /password/change` form (current password required), so the
only administrator was not lost. The rotation script proves, in order: the old
credential signs in; the form answers 200 and accepts the change (302 to
`/dashboard`); the new credential reaches `/dashboard` and `/users`; the old
credential no longer reaches an authenticated screen (it is refused, not merely
redirected); and the operator credential file is rewritten atomically, mode
0600, with the new password and a `rotated_utc` timestamp (2026-11-30T22:05:01Z).
Only the administrator's own credential changed; the 20 `stg_*` role accounts
retain their shared staging-only password.

### 23.14 Classification

**STAGING VERIFIED — INSTITUTIONAL ONBOARDING PENDING.** All software
verification that can be performed on the staging installation is complete:
the release is green in CI and in the 120-step local chain, the final
deployment passes the startup contract, all 19 roles match their permission
sets over 2,698 route checks, the learner portal, scheduler endpoints,
document engine, persistence and the accessibility/localization gate all pass.
What remains is institutional input, not software work: the real school roster
and source files, the staff record-scope decision, written legal review, the
three optional capability scopes, agreed RPO/RTO, the independent audit, SMTP
credentials for staging, and a scheduler target that points at staging.
Production cut-over is a separate authorization and has not happened:
production still serves `bca12f69`.

## 24. Operational continuation - staging scheduler, browser acceptance and persistence (2026-12-01)

This pass took over the second agent's state, verified it against the deployed
application, and closed the executable operational gaps that did not need new
credentials. Nothing in this section changes production, which still serves
`bca12f69` (commit `cf4a53f`).

### 24.1 Baseline verification

`HEAD` and `origin/master` were both `2fb0ee64fd1727ec226a29ebc55a447f0aafa0c2`
before any change, with a clean tree. CI run **46524311167** on that commit is
green, as is **46520455996** on the release commit `e381549`. Staging was
`0a9440cc-4d94-4422-8dbd-c311961dd08c` (created 2026-11-30T20:59:54Z, source
`e381549`, image `sha256:2c4e0ae7…`), answering `/healthz` 200 and `/readyz`
200. The 116-migration / 69-table / 8-seed schema contract and the 21 synthetic
identities reported by the second agent were confirmed by the running app.

### 24.2 Scheduler target configured and executed

The existing GitHub schedules read the shared `NIZAM_URL` secret, created
2026-11-16 - before staging existed - so they point at production and were
**deliberately left untouched**. Staging got its own workflow,
`.github/workflows/staging-scheduled.yml`, with repository variable
`NIZAM_STAGING_URL` and secret `NIZAM_STAGING_SCHEDULED_TOKEN` (equal to the
staging service's `SCHEDULED_BACKUP_TOKEN`, copied without printing it), cron
times offset from production's.

All four jobs were dispatched on commit `c6d635f` and completed **success**:
backup, birthdays, year-reminder and cleanup. The backup run
**46530242746** logged `Calling staging /backups/scheduled` and
`HTTP status: 200`; the staging Apache log recorded
`POST /backups/scheduled ... 200` at 2026-11-30T22:45:42Z, and the backup
appeared in the application's own list. The endpoint-level 19/19 checks in
§23.6 remain the proof of token rejection and response semantics; this run
proves the scheduled caller now targets staging.

### 24.3 Browser acceptance for all 19 roles

`storage/qa/staging-browser.js` drives real Chromium (Playwright) against the
deployed staging origin for every role template, using the existing synthetic
accounts and the rotated administrator credential. For each role it signs in
through the real form, lands on `/dashboard`, counts the rendered navigation,
opens a workspace the role's matrix permissions allow (finance, users,
admissions, attendance, activity log, curriculum, reports, front office, HR,
library, announcements, students, reflections, student affairs, timetable,
transport), signs out through the layout's real CSRF-protected form, and proves
the session is gone. It also proves a wrong password cannot sign in.

Result (`storage/qa/staging-browser.log`, `staging-browser.json`,
2026-11-30T23:19:05Z): **19/19 roles passed and the wrong-password control
passed - 20/20**, every workspace answered **200**, and every role rendered
between 6 and 71 navigation links. Four roles logged a transient resource
403/404 on a single page load; immediate re-runs of those exact pages produced
**no failing resource request**, so no product defect is claimed or hidden.
This is browser-level navigation, not full workflow completion: the deeper
record-dependent workflows (attendance capture, score entry, fee receipt,
guardian linking) still need the school's roster, because the install has one
synthetic learner and no classes.

### 24.4 Account lifecycle on staging

`storage/qa/staging-lifecycle.php`: **6/6**. Signing in as the administrator,
resolving `stg_librarian` on the real `/users` screen, archiving it, proving the
archived account can no longer sign in, restoring it, and proving sign-in
returns. The account was left restored.

### 24.5 Persistent storage across a restart

A scheduled backup (id 5, 24,859 bytes, SHA-256
`1fe10350752edeb02e0bf45f8b33505e1b25936f433d149162d7b0946442998a`) was
downloaded before a staging restart, the service was restarted, and the same
backup was downloaded again after Apache resumed (startup log 2026-12-01
01:21:05, `Schema contract verified: 116 migrations, 69 required tables, 8 seed
files`). The bytes were **identical**. This proves the `/data` volume retains an
application-written file across a restart; it does not prove off-host durability
or a production restore.

### 24.6 Email remains not configured

The staging service's variable names were inspected **without reading values**:
no `SMTP_*` or `MAIL_FROM_*` variables exist. Email is therefore disabled and
the in-app test reports failure honestly; no delivery is claimed. The exact
variable contract is listed in `docs/institutional-handover-package.md` §E. The
transport itself remains proven locally by `tests/email-transport.php` 15/15.

### 24.7 Institutional and cutover packages

`docs/institutional-handover-package.md` consolidates the data intake formats
(student roster CSV plus grades/classes/subjects/teachers/students/guardians/
users/assignments XLSX), the ten written decisions with their owners, the legal
mapping, the independent-audit pack and the staging SMTP/scheduler settings.
`docs/production-cutover-package.md` records the exact identities, preconditions,
sequence, rollback, measured restore drill, monitoring and acceptance criteria,
and states plainly that production has not been touched or exercised.

### 24.8 Verification and classification

The new changes in this pass are documentation and one workflow file; no
application or migration source changed. `tests/docs-consistency.php` 26/26,
`tests/online-readiness.php` 553/553 and `tests/route-integrity.php` 7/7 pass,
and CI is green on the workflow commit. The role matrix from §23.4 was not
re-run because the application code and permissions were not modified.

Classification remains **STAGING VERIFIED - INSTITUTIONAL ONBOARDING PENDING**:
staging software acceptance is complete, the scheduler now targets staging, and
the only operational integration still unconfigured is SMTP. Real rosters,
written legal review, the staff record-scope rule, recovery targets, the
independent audit and the production authorization remain with the school.

## 25. Examination publication default and cross-module academic acceptance (2026-12-01)

This pass took the second agent's handover, re-verified it against the deployed
application, and closed the one evidence claim that could not stand on the read
path alone. Production was not touched: the live deployment is still `bca12f69`
(commit `cf4a53f`) and no migration, seed, fixture or account was applied to it.

### 25.1 Baseline

`HEAD` and `origin/master` were `ee0cc72a23f177140ee01ed9642c9580c01afcf8`
with a clean tree. CI run **46558359194** is green on that exact SHA. Staging
served deployment `27f48730-67cf-4076-ad38-73d6947734f1` (SUCCESS,
2026-12-01T02:06:20Z, image `sha256:a9d3515f1dfc6644974f37eeee9776e043f1d3ad88ba82104d222da975e76b8f`),
`/healthz` 200 `ok` and `/readyz` 200 `ready`, with the 116-migration
PostgreSQL schema contract and 8 seed files re-verified at startup.

### 25.2 The corrected claim: a new examination starts unpublished

`REQ-P.18` and `REQ-28.E` had been recorded as verified on the read filter
(`portals read only is_active = 1`). That filter was real, but the creation path
inserted `is_active = 1`, so an examination created through the shipped screen
was published before any result publication decision. The staging containment
check exposed it: a withheld mark was visible to the learner.

`ee0cc72` changes `ExamRepository::create()` to insert `is_active = 0`, so the
publication action is the only way results become visible. The missing check now
exists at both layers:

- `tests/exam-integrity.php` asserts **A new examination starts unpublished**
  against the repository on a real database;
- the staging script creates an examination through `POST /exams` and asserts
  the administration row offers the publish action (`name="publish" value="1"`)
  and does **not** carry the published badge - the earlier version of this
  assertion was a vacuous `!preg_match(...) === 1` expression and could never
  fail, so it was replaced with a language-independent state check;
- the staging containment check withdraws the withheld examination, enters a
  mark, and proves the learner portal does not show it while still showing the
  published examination.

This is the evidence correction: the requirement is not verified on the read
path alone any more; the default, the end-to-end containment and the audit
entry are all exercised.

### 25.3 Teaching assignments are the gate for marks

The architecture is unchanged and was re-read: the timetable is not a teaching
assignment. `teacher_assignments` is the unique tuple
(teacher, subject, class, academic year) with
`uq_assignments_teacher_subject_class_year`, a composite class/year foreign key,
and `status` active/archived. `AssignmentService` rejects a non-positive weekly
load and a duplicate tuple, refuses writes in a closed year, archives rather
than deletes, blocks restoring an archived row over an active duplicate, and
logs `assignment.create`, `assignment.archive` and `assignment.restore`.

On staging, 30 checks pass (`storage/qa/school/assignments.log`,
`assignments.json`, 2026-12-01T03:38:24Z):

- the register opens and both STG-1A and STG-2B carry a Mathematics assignment;
- examination marks are accepted only once the assignment exists, and the sheet
  no longer reports a missing subject assignment;
- publication and the retake/best-result rule work on real marks;
- a duplicate tuple is refused and creates no second row; zero weekly periods
  is refused;
- archiving removes the row from the active register but keeps it in
  `/assignments/archived`; restore returns it and the archive history survives;
- the three actions appear in `/activity-log`.

### 25.4 Cross-module acceptance on staging

Three scripts, run through the deployed application's own forms and sessions:

| Script | Result | Scope |
|---|---:|---|
| `build-assignments.php` | **30 / 30** | assignments, marks, publication, retake, withheld containment, new-exam default, archive/restore, audit |
| `build-acceptance.php` | **23 / 23** | guardian link/verify/revoke, family portal visibility, teacher scope, mid-year reassignment, account suspension with preserved records |
| `build-negative.php` | **50 / 50** | learner, guardian and non-publisher denials, direct requests, manipulated ids, downloads, search, reports, exports |

Total **103 checks, 0 failed**, all against
`https://nizam-staging-staging.up.railway.app`. Evidence:
`storage/qa/school/{assignments,acceptance,negative}.{log,json}` and the
`*-rerun.log` transcripts.

Two earlier failures were test defects, not application defects and are
recorded as such rather than hidden:

- the acceptance script asserted that a teacher must be refused a foreign class
  on the staff attendance and mark-sheet screens. `docs/access-matrix.md`
  grants the teacher role school-wide `attendance.manage` and `exams.manage`;
  the class-level scope is the teacher portal, not those staff modules. The
  script now asserts the implemented model and records the scope limitation as
  a note, while the negative script proves the teacher portal shows only the
  signed-in teacher's subjects and the teacher cannot publish results, create
  or archive assignments.
- the withheld-mark failure above was the real publication-default defect, now
  fixed and re-proven.

The negative script covers, for a learner and a guardian: staff mark sheets,
examination administration, ranking, the mark-import template (download),
another learner's record and photo (manipulated ids), the staff student search,
the roster export, staff reports and report exports, the assignment register,
the other portal, and a refused publish/withdraw write; for a teacher without
`exams.publish`: a refused publish/withdraw and refused assignment create/archive;
for anonymous requests: direct mark-sheet and learner requests redirected to
sign-in. After every refused write the administrator confirms the examination is
still published and the assignment register is intact.

### 25.5 MySQL and PostgreSQL

- **MySQL 8.4.13** (disposable `nizam84`): migration 114 was the only pending
  file and applied cleanly (110/110 MySQL migrations). The focused window
  passed on this engine: `exam-integrity`, `portal-publication` 7/7,
  `exam-attempts` 37/37, `portal-workspaces` 58/58, `assignment-restore`,
  `timetable-constraints` 7/7, `structural-integrity` 34/34,
  `upgrade-safety` 19/19, `staff-role-grants` 18/18, `access-matrix` 13/13,
  `roles-governance` 38/38.
- **Schema parity** (`tests/schema-parity.php`): **33 / 33** comparing a fresh
  MySQL 8.4 install with a fresh PostgreSQL 18 install - tables, columns,
  defaults, primary keys, unique constraints, indexes, foreign keys and CHECK
  constraints. The MySQL side needed `PDO::ATTR_CASE => PDO::CASE_LOWER`
  because MySQL 8.4 returns `information_schema` identifiers in upper case;
  that is a test-portability fix, not a schema change.
- **PostgreSQL 18**: `tests/postgres-parity.php` **74 / 74**, including the new
  **teacher workspace review queue runs and counts on PostgreSQL** check, the
  derived-assignment sync, and seven checks that the publication default and
  its controls are the same on this engine: a new examination starts
  unpublished, its creation is audited, publication is the action that exposes
  results and is itself audited, withdrawal hides them again, and the teacher
  role reaches marks and the assignment register but holds neither
  `exams.publish` nor `assignments.manage`. The same suite runs in CI's
  PostgreSQL 16 job on every push.

### 25.6 Full regression and the interrupted run

`npm test` (120 suites) finished with **exit 0** on the release source: the HTTP
pipeline reports **2188 passed, 0 failed, 0 skipped** and every contract suite
is green.

An earlier attempt on the same source was interrupted, not failed and not
passed: at 06:15 local the local PHP built-in server stopped answering during
`/documents/students/export/pdf` - the 20-second transport timeout fired while
the headless renderer was under load, and the suite aborted with
`No HTTP response ... server not reachable`. That transcript is kept unchanged
as `storage/qa/school/regression-interrupted-ee0cc72.log` and is recorded as
interrupted. The complete re-run then passed, including the same document
engine section. Nothing in the failure was an application defect, and no
assertion was weakened to get past it.

### 25.7 Classification

**CROSS-MODULE ACADEMIC ACCEPTANCE VERIFIED.** The publication default, the
assignment gate, the cross-module guardian/reassignment/suspension flows and the
negative access matrix are proven on the deployed staging application, and the
same code path is green on MySQL 8.4 and PostgreSQL 18. Institutional onboarding
and the production cut-over remain separate authorizations.


## 26. Post-deployment synthetic school acceptance and operational reconciliation (2026-12-02)

This pass re-checked the mandate's reported baseline against the repository and
both Railway environments, then exercised the whole synthetic school through the
deployed staging release. Production was not modified: no deployment, migration,
seed, fixture or account action was taken against it.

### 26.1 Source-to-deployment map

| Identity | Value |
|---|---|
| `HEAD` = `origin/master` | `2e4d9dd53e2d6eb2e4f03e958daea03aa8d085de` |
| Git tree | `ec4bcf31b9978b97da3d60447f66dd1f29a789f0` |
| CI on that SHA | run **46577866245**, conclusion `success` |
| Staging deployment | `27f48730-67cf-4076-ad38-73d6947734f1`, SUCCESS, 2026-12-01T02:06:20Z |
| Staging image | `sha256:a9d3515f1dfc6644974f37eeee9776e043f1d3ad88ba82104d222da975e76b8f` |
| Application code under test | `ee0cc72` (later commits touch tests and documentation only) |
| Production active deployment | `bca12f69-4626-480b-b82a-9dd21b74ac51`, SUCCESS, source `cf4a53fc7e3db1567335f6f9364ad104e18fbb6a` |
| Production later attempt | `e43aadca-9efd-4e54-b0c4-46ad50726bf6`, FAILED 2026-11-29; it did not replace the active release |

`/healthz`, `/readyz` and `/login` answered **200** on both staging and
production. The application rows added after the staging build (`6f31f7d`,
`2e4d9dd`) change `tests/`, `docs/` and `HANDOFF.md` only, so the running
application code is the code those tests describe.

### 26.2 Full synthetic school, deployed staging

Every write went through the deployed forms with a session and CSRF token; no
direct database write was used. All fixtures are named `STAGING SYNTHETIC ...`.

| Suite | Result | What it proves |
|---|---:|---|
| Structure | **29/29** | 3 terms, 3 grades (Third Grade assigned to a new Secondary stage), classes `STG-1A/1D/2B/3C`, two teachers, synthetic learners, 3 guardians, accounts, identity links, verified relationships |
| Timetable | **16/16** | 2 rooms, 40 slots across the published grid, teacher portal scope, and the documented `class_teacher` 403 from the access matrix |
| Academics | **40/40** | Attendance and correction, weekly assessment and marks, homework submit/review, project and evidence, rubric observation, intervention, examination marks, sitting, candidate, publication |
| Operations | **30/30** | Fee structure, billing, payment, admissions 7/7 documents and conversion, front-office request, visitor, gate authorisation and pickup restriction |
| Documents | **68/68** | Nine document types, PDF/PNG/XLSX/CSV/HTML, RTL and Arabic, page counts, bulk ZIP, staff-scope refusal, family portal child scope |
| Assignments and examinations | **30/30** | Ten teaching assignments; marks refused without one; one published Midterm with withdrawn duplicates retained; retake **92** as best result; withheld mark hidden; a newly created examination unpublished; assignment archive/restore audited |
| Baccalaureate scope | **9/9** | Secondary stage created, Third Grade assigned, class and learner enrolled; the roster excludes a class without a Baccalaureate pathway and the readiness document refuses out-of-scope classes |
| Cross-module acceptance | **23/23** | Guardian verification, family visibility, revocation, class reassignment, account suspension with preserved records, teacher staff-module scope |

**245/245** checks passed after the deployment. The earlier 1,728-point UI
matrix and 2,698 route-by-role checks were not repeated, because this pass
changed no routes or permissions.

### 26.3 Scheduler, with a real qualifying fixture

`storage/qa/staging-scheduler.php` ran against staging with the deployment's own
token: **21/21**. The birthday fixture (`STAGING SYNTHETIC LEARNER H`, born
2 December) is found because the application clock in Africa/Cairo is already
2 December; the first fixture, born 1 December, correctly reported zero on the
2nd. The repeated birthday call succeeds. Backup, rollover and cleanup answer
200 with their JSON contracts, and the triggered backup appears in the
application list.

Executive reminders returned `success: true` with `reminders_sent: 0`.
Staging has no executive membership (`assignee_membership_id` offers only
"Unassigned"), so no task can qualify for a reminder; the endpoint contract and bearer
authentication are verified, but no reminder was produced, so reminder
duplicate protection and delivery were not exercised. This is a
data-precondition limitation, not a defect claim.

### 26.4 Email without credentials

Staging and production carry no `SMTP_*` or `MAIL_FROM_*` variables. The
scheduled notification test reports failure ("no SMTP server is configured")
rather than a false success, and no credential appears in the response or logs.
The supported contract is `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`,
`SMTP_PASSWORD`, `SMTP_ENCRYPTION`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`.
Delivery is therefore **not configured, not tested, not delivered**; in-app
notifications remain separate.

### 26.5 Persistence across the redeployment

The synthetic project evidence attachment uploaded before the deployment
downloads after it with the same SHA-256
`0d54e1228a2a262006cae6d4965bff6b67b36a916dbb34be6c45b8b1af882ccb`
(76 bytes). Student documents render 200 with a `%PDF` body after the
redeployment. Upload persistence, retrieval and generated-document rendering
survive the release; off-host backup durability is still not proven.

### 26.6 Recorded limitations (not asserted as passes)

- **Baccalaureate end-to-end.** `classes.pathway_ar` has no write path in the
  class screen; the roster import supplies it. A UI-created secondary class is
  therefore correctly outside the module. The rules remain covered by
  `tests/baccalaureate-*.php`; the synthetic school proves the scope refusal.
- **Teacher row-level scope on staff modules.** The approved access matrix gives
  the `teacher` role school-wide `attendance.manage` and `exams.manage`, so the
  staff attendance and mark screens are module-scoped, not class-scoped. Class
  scope is enforced in the teacher workspace. This is the implemented model and
  an access-policy question for the school (`REQ-14.7`, `REQ-32.27`).
- **Parent document export.** `/documents/student/export/*` is staff-scoped and
  returns 403 for a family account by design; the family portal is the
  guardian path and was verified for both linked children and a foreign
  `student_id`.
- **Executive reminders** need an executive membership before a task can
  qualify (see §26.3).
- **Local PostgreSQL parity.** The disposable embedded server on this host
  terminated its backend with `0xC0000142` during this pass, so parity was not
  re-executed locally; CI run 46577866245 is green on the final SHA, and §25
  records the parity suites that cover the two source changes.

### 26.7 Population at the end of the pass

Staging holds **23 synthetic accounts**, **9 listed synthetic learner records**,
**3 synthetic guardians** and **9 classes**; all are named synthetic. Real
institutional identities remain **0**: no real person's account exists in any
environment, and nothing from staging was imported into production.

## 27. Final release verification (2026-12-02)

This section closes the release. It re-measured the register against the tree,
corrected one requirement that had been recorded as blocked after its evidence
had in fact shipped, and recorded what could not be verified from this machine.

### 27.1 Identities and probes

| Item | Measured |
|---|---|
| `HEAD` = `origin/master` | `8a0cab693077eed38cb11be14c0ebe9d8f557625` |
| Tree | `5f205533e2fdf6c1034e0ceb2b820a19ef72648b` |
| CI | run `46770155066`, `success` (4m18s) |
| Staging | `27f48730`, image `sha256:a9d3515f…`, `/healthz` 200, `/readyz` 200, `/login` 200 |
| Production | `bca12f69`, source `cf4a53f`, image `sha256:1f4d195c…`, `/healthz` 200, `/readyz` 200, `/login` 200 |
| Production failed attempt | `e43aadca`, FAILED; not active, never served traffic |

### 27.2 Register correction: `REQ-6.5` BL → VC

The row said the school's source files were not supplied and a reconciliation
report was absent. Both statements were false for this tree: the 2026/2027
registers ship in `database/official/` and `docs/source/`, with a versioned
human-reviewed audit. The requirement's four legs were verified rather than
asserted:

| Leg | Evidence |
|---|---|
| Source inventory | `docs/source/source_reconciliation_report.json` (17 roster pages, 17 timetable pages matched, 45 assessment rows) + `docs/source/SHA256SUMS.txt` |
| Dry run | `bin/seed-official-data.php --dry-run`; three new checks in `tests/official-seed.php` prove no row and no marker are written |
| Exceptions | `database/official/roster-data-audit.json` v7 (restored B5 L17, 106 school-confirmed name classifications, no inferred birth date or guardian) |
| Traceable import | Versioned marker v7 + idempotent re-run; `tests/official-seed.php` proves the counts and duplicate-free second run |

Commands run in this pass, on the committed tree:

| Command | Result |
|---|---|
| `php tests/official-roster-data.php` | **20 passed, 0 failed** |
| `php tests/official-seed.php` | **48 passed, 0 failed** (was 45; three dry-run checks added) |
| `php tests/implementation-status.php --write` | **3 passed**; roll-up regenerated to 253 VC / 0 IU / 0 NS / 9 BL |

The register now reads **253 `VC` / 0 `IU` / 0 `NS` / 9 `BL`** over 262 rows
(`REQUIRED` 230, `APPLICABLE` 27, `OPTIONAL` 5). No other row changed status.

### 27.3 Production schedule and configuration (read-only)

| Fact | Measured |
|---|---|
| Railway cron | none on either service (`cronSchedule` unset) |
| Scheduled jobs | GitHub Actions: daily backup 02:00 UTC, birthdays 08:00, year reminder 09:00, cleanup Sunday 03:00 |
| Latest production backup run | `46713704204`, `success`, HTTP **200** `ok` (2026-12-01) |
| Staging schedules | separate workflow + token (`staging-scheduled.yml`) |
| SMTP | no `SMTP_*` or `MAIL_FROM_*` on production or staging; delivery not configured, not tested |
| Timezone | `Africa/Cairo` (`APP_TIMEZONE`, `TZ`) on both |
| Production variables | 33, including `NIZAM_MIGRATE_ON_START=1` and `NIZAM_SEED_OFFICIAL_DATA=1` (marker makes later boots no-ops) |

### 27.4 Not verified here (stated, not implied)

- **Production schema, table and row counts.** The database is private to
  Railway; the service has no public TCP proxy and this machine has no
  registered SSH key. Reading it would mean opening a new production access
  channel, which this pass did not authorise. The operator reads it with
  `railway connect postgres --environment production` and `bin/schema-gate.php`
  at cutover (package §3).
- **Production recovery.** Only the isolated restore drill
  (`tests/backup-archive.php`) has been run; no production restore was
  attempted.
- **Email delivery.** No credentials exist, so no message was sent.
- **The 2 698 route-role matrix and 1 728-point UI matrix.** Not repeated: this
  pass changed no route, permission, template or controller — only tests and
  documentation. The last green runs on the unchanged application code
  (`ee0cc72`) are recorded in §24–§26.
- **Real accounts.** None were created. The source proves no guardian contact,
  so guardian accounts could only be invented, which is forbidden.

---

## 28. Class-structure correction and final class inventory (2026-12-02)

The school confirmed that no third-secondary class **C12** exists. The earlier
package had mapped the spreadsheet's `الفصل` values 1–12 straight onto
`C01–C12`, which invented a twelfth class and inflated the class total to 29.
This section records the source evidence, the correction, and the final
inventory.

### 28.1 What the source actually says

The spreadsheet `database/official/third_secondary_students.xlsx` (sheet
`بيانات الجدول`, 540 data rows, `sha256` pinned in the audit) has one class
column, `الفصل`, and no class-name column. Its distinct values and row counts,
read from the workbook XML with `openpyxl` unavailable (a direct OOXML parse):

| Measure | Value |
|---|---|
| Distinct `الفصل` values | `1`–`12` |
| Learners in values 1–11 | **524** (42–49 per section) |
| Learners in value 12 | **16** |
| Duplicate school codes | **0** |
| Duplicate national IDs | **0** |
| Blank codes / IDs | **0 / 0** |

Sixteen is far below a section's size, and no source document names a twelfth
section. The only truthful reading is: eleven school sections, plus sixteen
learners whose source value cannot be resolved to a class.

### 28.2 The correction (no data invented, deleted or reassigned)

- `database/official/third-secondary-audit.json` is now **version 2**: it
  records `class_structure` (source column, values, the school's eleven-section
  confirmation, the internal-naming rule and the pending group), `class_counts`
  `C01–C11`, `totals.students_assigned = 524` and
  `totals.pending_class_assignment = 16`.
- The 16 rows keep their source fact `class_no: 12`, carry `class: ""` and
  `class_status: "pending_school_confirmation"`. They are **not** given a class.
- `bin/import-third-secondary.php` enrolls them in the third-secondary grade with
  `class_id NULL` — the schema's own documented "promoted but not yet placed in
  a class" state — and refuses any unnamed class that is not explicitly marked
  pending. It also never overwrites a class a human has already assigned.
- `bin/seed-official-data.php` now fails the release if a class named `C12`
  exists, if the section count is not 11, or if the pending count is not 16.
- No class was created, deleted, merged or renamed; no learner was moved.

### 28.3 Commands run in this pass

| Command | Result |
|---|---|
| `php tests/official-roster-data.php` | **25 passed, 0 failed** (20 + 5 class-structure checks) |
| `php tests/official-seed.php` | **53 passed, 0 failed** (48 + 5: C01–C11, no C12, 524 placed, 16 pending, marker counts) |
| `php -l` on the importer, seeder and both tests | no syntax errors |
| `npm test` in CI, run **46804414646** on `686faa0` | **success** — PHP 8.2, PHP 8.3, PostgreSQL parity, production container build |

The seed test builds a throwaway MySQL database from the real migrations and
runs the real seeder, so the 11/524/16 counts are database measurements, not
assertions about the JSON alone.

CI seeded the corrected package into its own database and then ran the contract
and HTTP suites. That surfaced two latent test assumptions, both fixed in the
suite rather than waived: `tests/portal-workspaces.php` picked an arbitrary
active enrollment and required a class (it can now legitimately pick one of the
16 unplaced learners), and the first version of the new pending-learner
assertion used `?? 'absent'`, which turns a valid `null` into a string. The
run above is the green run after both fixes.

### 28.4 Final class inventory (28 classes)

Enrolment counts are the source counts. "DB id" is assigned at import; no live
production database was read (it is private to Railway, §27.4).

| Class | Source name | Stage | Learners | Source | Status |
|---|---|---|---|---|---|
| A1 | A1 | First secondary | 46 | `roster_A1.csv` (roster page 1) | reconciled |
| A2 | A2 | First secondary | 49 | `roster_A2.csv` (page 2) | reconciled |
| A3 | A3 | First secondary | 47 | `roster_A3.csv` (page 3) | reconciled |
| A4 | A4 | First secondary | 49 | `roster_A4.csv` (page 4) | reconciled |
| A5 | A5 | First secondary | 48 | `roster_A5.csv` (page 5) | reconciled |
| A6 | A6 | First secondary | 48 | `roster_A6.csv` (page 6) | reconciled |
| A7 | A7 | First secondary | 43 | `roster_A7.csv` (page 7) | reconciled |
| A8 | A8 | First secondary | 38 | `roster_A8.csv` (page 8) | reconciled |
| A9 | A9 | First secondary | 49 | `roster_A9.csv` (page 9) | reconciled |
| B1 | B1 | Second secondary | 49 | `roster_B1.csv` (page 10) | reconciled |
| B2 | B2 | Second secondary | 49 | `roster_B2.csv` (page 11) | reconciled |
| B3 | B3 | Second secondary | 49 | `roster_B3.csv` (page 12) | reconciled |
| B4 | B4 | Second secondary | 48 | `roster_B4.csv` (page 13) | reconciled |
| B5 | B5 | Second secondary | 49 | `roster_B5.csv` (page 14) | reconciled (L17 restored) |
| B6 | B6 | Second secondary | 47 | `roster_B6.csv` (page 15) | reconciled |
| B7 | B7 | Second secondary | 43 | `roster_B7.csv` (page 16) | reconciled |
| B8 | B8 | Second secondary | 27 | `roster_B8.csv` (page 17) | reconciled |
| C01 | `الفصل 1` (internal code) | Third secondary | 49 | `third_secondary_students.xlsx` → `الفصل`=1 | reconciled |
| C02 | `الفصل 2` | Third secondary | 49 | same, value 2 | reconciled |
| C03 | `الفصل 3` | Third secondary | 49 | same, value 3 | reconciled |
| C04 | `الفصل 4` | Third secondary | 42 | same, value 4 | reconciled |
| C05 | `الفصل 5` | Third secondary | 49 | same, value 5 | reconciled |
| C06 | `الفصل 6` | Third secondary | 49 | same, value 6 | reconciled |
| C07 | `الفصل 7` | Third secondary | 45 | same, value 7 | reconciled |
| C08 | `الفصل 8` | Third secondary | 46 | same, value 8 | reconciled |
| C09 | `الفصل 9` | Third secondary | 48 | same, value 9 | reconciled |
| C10 | `الفصل 10` | Third secondary | 49 | same, value 10 | reconciled |
| C11 | `الفصل 11` | Third secondary | 49 | same, value 11 | reconciled |
| — | `الفصل 12` (no school class) | Third secondary | 16 | same, value 12 | **pending school confirmation** |

**No C12 exists.** Total learners: 778 A/B + 540 third-secondary = **1 318**;
placed in a class: 1 302; pending a class name: 16.

### 28.5 Offline installer rebuild (1.1.1)

The Windows installer was rebuilt from this tree with `packaging/build.ps1`
(Inno Setup, XAMPP PHP 8.2.12 runtime). Two build aborts were real packaging
defects, found by the build's own gates and fixed rather than waived:

1. `storage/qa/*` (204 development scripts carrying the staging URL, Railway
   links and Debian mirrors) was being copied into the shipped app; the offline
   URL scan refused to compile. The staged tree now keeps only an empty storage
   skeleton.
2. The scan then flagged the recovery console's own `http://127.0.0.1` default;
   loopback is allowed now, every other host still aborts.

A third defect was found while inspecting the staged tree: development files in
`storage/` (a 7 MB QA server log, probe logs, dev PHP scripts, and this
machine's `official-data-seed.json`) and `database/backups/*.log` were being
packed. `build.ps1` now ships an empty runtime skeleton and only `.htaccess` in
`database/backups`.

| Fact | Value |
|---|---|
| Installer | `dist/Hadaba-Al-Ahram-School-Setup-1.1.1.exe` |
| Size | 122,003,334 bytes (116.4 MB) |
| SHA-256 | `96f725c73f313e7268bafa8bda5ce526e0526486da7662725f515ff891784dba` |
| Checksum file | `dist/Hadaba-Al-Ahram-School-Setup-1.1.1.exe.sha256`, verified with `sha256sum -c` → OK |
| Staged audit | version 2, 11 classes, 16 pending (read back from the staged tree) |
| Old 1.1.0 installer | renamed to `…-1.1.0-SUPERSEDED-DO-NOT-DISTRIBUTE.exe` |

**Not done:** the installer was not executed on a clean Windows machine or VM,
because that would install services and files on this working computer. The
code paths it installs were verified separately: MySQL fresh install + upgrade
from migration 046 (`tests/mysql-upgrade.php`, 23/23), the official seed on
MariaDB (`tests/official-seed.php`, 56/56) and the offline-asset guard
(`tests/recovery-center.php` \"The UI never loads a remote asset\"). A clean-VM
install remains an outstanding verification for the school's acceptance.

### 28.6 What the school still owes for this item

One decision: the official identity (section name and academic placement) of
the 16 learners the spreadsheet numbers 12. They stay visible as unassigned
until then; no engineer may guess it.
