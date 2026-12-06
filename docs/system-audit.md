# Nizam — system audit and professional-readiness report

**Scope:** the whole application, not one module.
**Environment audited:** the offline PHP 8.2 / MariaDB 10.4 XAMPP installation in this repository.
**Method:** read the real route table, controllers, views, migrations and tests; run the automated suites; open the built application in a real Chromium session for the screens recorded in §5; record what was proven and what was not.

This document deliberately separates three things that are easy to confuse:

1. **Verified** — an automated check proves it in this repository, or a named screen was inspected at named widths.
2. **Implemented, not visually verified** — the code path works under the HTTP suite, but no screenshot or browser review of that screen was made.
3. **Missing** — a required capability that has no implementation.

Nothing is marked complete on the strength of a page loading.

---

## 1. Measured surface

The table is generated from the live tree and database by
`tests/docs-consistency.php`; the canonical inventory lives in
`docs/developer_guide.md`. Do not edit these numbers by hand: run
`php tests/docs-consistency.php --write`.

<!-- inventory:start -->
| Measure | Value |
| --- | --- |
| Controllers | 104 |
| Repositories | 92 |
| Services | 156 |
| View templates | 279 |
| Test suites | 142 |
| GET routes | 284 |
| POST routes | 451 |
| Registered routes | 735 |
| Sidebar destinations | 74 |
| Roles | 20 |
| Permissions | 137 |
| Permission modules | 41 |
| MySQL migration files | 118 (highest 124; intentional gaps 037, 038, 039, 040, 060, 061, 118, 123) |
| PostgreSQL migration files | 126 (001-124) |
| Base tables | 198 |
| Language keys (per locale) | 7413 |
<!-- inventory:end -->

`tests/route-integrity.php` additionally asserts that each of the registered
handlers resolves to a real controller method (590/590) and that each
controller-rendered view has a template (207/207). `tests/http/run.php` is the
current end-to-end figure: **1 894 assertions, 0 failed, 0 skipped**.

---

## 2. Module inventory and status

**Status key:** ✅ verified by automated tests and, where named, visually reviewed · 🟡 implemented and exercised over HTTP, screen not visually reviewed · ❌ missing.

| Area | Real screens / routes | Persistence | Status |
|---|---|---|---|
| Setup wizard, admin recovery | `/setup/*`, `/setup/recover-admin` | `schools`, `users`, settings | ✅ |
| Authentication, MFA, lockout | `/login`, `/login/mfa`, `/mfa/*` | sessions, `users`, `user_mfa` | ✅ |
| Dashboard | `/dashboard` | live aggregates | ✅ |
| Academic years | `/academic-years/*` | `academic_years` | ✅ |
| Grades / subjects / classes | `/grades`, `/subjects`, `/classes`, class academic overview | real CRUD + archive; assessment coverage | ✅ |
| Students | directory, profile, form, archive, reassign, promotion + undo, export | `students`, `student_enrollments`, `assessment_scores` | ✅ |
| Roster import & verification | `/students/import/roster/*`, `/students/verification/*` | `import_batches`, provenance | ✅ |
| Guardians / family | `/guardians/*`, student link/unlink | `guardians` | ✅ |
| Teachers | directory, profile, form, photo, archive | `teachers` | ✅ |
| Teaching assignments & workload | `/assignments/*`, `/assignments/workload` | `teacher_assignments` | ✅ |
| Attendance | `/attendance`, `/attendance/report` | `attendance_records` | ✅ |
| Exams, scores, ranking, report card | `/exams/*` incl. score import | `exams`, `exam_scores` | ✅ |
| Timetable, clashes, gaps, cover, rooms | `/timetable/*` | `timetables`, `lesson_covers`, room map | ✅ |
| Admissions, finance, HR, transport, library | `/admissions`, `/finance`, `/hr`, `/transport`, `/library` | own tables, module-gated | ✅ |
| Welfare (discipline, health) | `/welfare/discipline`, `/welfare/health` | `welfare`, health records | ✅ |
| Support plans | `/interventions/*` | `intervention_plans`, `intervention_updates` | ✅ |
| Portals | `/portal/teacher`, `/portal/family`, `/portal/student` | identity-scoped reads; student timetable and learning card | ✅ |
| Reports | `/reports/{key}` + export — 7 reports incl. weekly assessment coverage | live queries; assessment report reads `WeeklyAssessmentService` | ✅ |
| Document Engine | `/documents/{key}` (+ bulk) | 20 document types, review tab, PDF/PNG/CSV/XLSX/ZIP/HTML | ✅ |
| Print pipeline | every printable screen | review modal, page count, signatures, watermark, compact, zoom | ✅ |
| Notifications | `/notifications`, `/notifications/api` | notification centre | ✅ |
| Activity log | `/activity-log` | `activity_logs`, scoped | ✅ |
| Users, settings, module gates, role governance | `/users`, `/settings/*`, `/settings/roles` | roles/permissions/settings; permission matrix, create/copy-from | ✅ |
| Backups | `/backups`, `/backups/scheduled` | checksummed snapshots | ✅ |
| Executive Office | 69 routes: memberships, tasks, decisions, meetings, requests, correspondence, documents, delegations, approvals, follow-up, calendar, reports, setup, org chart, audit viewer | migrations 047/048 | ✅ |
| Weekly assessment distribution | `/assessments` | `assessment_schedules` (official A1–A9 import) | ✅ read-only |
| Weekly assessment recording | `/assessments/weekly/*` | `assessments`, `assessment_scores`, audit trail | ✅ |
| Homework | `/homework/*` incl. attachments, publish/close/review | `homework_assignments`, `homework_submissions`, `homework_attachments` | ✅ |
| Rubrics | `/rubrics/*` | rubric model and evaluation | ✅ |
| Projects | `/projects/*` — teams, milestones, progress, evidence, evaluation | `projects`, project tables | ✅ |
| Unified school calendar | `/calendar` | calendar events across modules | ✅ |
| Baccalaureate readiness | `/baccalaureate`, `/baccalaureate/{id}` | versioned policy + recorded evidence; no duplicate ledger | ✅ |
| Archive / retention | per-module archive only | — | ❌ |
| Per-user notification preferences | shared notification centre only | — | ❌ |
| Executive correspondence/task file attachments | documents can be linked, files cannot be attached | — | ❌ |

---

## 3. How the academic record fits together

The layer added in this programme deliberately has **one source per fact**:

```
assessment_schedules   official distribution (imported source text, read-only)
        │
        ▼
assessments            one recorded assessment
  academic_year · term · class · subject · teacher
  type: weekly | monthly | classroom | project
  date · school week · maximum score · learning outcomes
        │
        ▼
assessment_scores      one row per student
  scored | absent | excused | missing | exempt
  score (only when scored) · feedback
```

Alongside it:

- `homework_assignments` / `homework_submissions` / `homework_attachments`
  hold the homework lifecycle and evidence. Completion is not a mark.
- Rubric-scored projects hold teams, milestones, progress, evidence and
  evaluation; project scoring can feed the project component.
- `intervention_plans` / `intervention_updates` point at evidence and never
  rewrite it.
- `BaccalaureateReadinessService` reads assessments, homework and projects. It
  does not keep a second completion ledger and does not compute a subject grade.

Enforced invariants:

- one assessment per `(year, class, subject, type, date)`;
- a score sheet can only write students enrolled in that class for that year (a forged student id is refused);
- a score must be numeric and within `0 … maximum`;
- the school week is derived from the covering `academic_terms` row when one exists, otherwise left empty rather than guessed;
- the teacher is taken from the existing timetable assignment, not retyped;
- absence is a decision, not a zero: only `scored` rows enter an average;
- a refused save changes nothing (validation before write, one transaction).

### 3.1 Weekly assessment recording and correction

`/assessments` shows the official A1–A9 **distribution**; `/assessments/weekly`
records what actually happened. The list shows entry state (`3 / 42`), the form
creates one slot, and the score sheet records one outcome per enrolled student.

Correction (`/{id}/edit`) changes the maximum, title, outcomes and notes; class,
subject, type and date stay fixed because they decide which roster owns the
results. The maximum cannot drop below a recorded score. A mistaken assessment
is **cancelled** with a written reason, never deleted: the row keeps its
`cancelled` status and every result stays readable. Every change is audited
after commit:

- `assessment.create` — class, subject, type, date, maximum;
- `assessment.update` — only changed fields, with `from`/`to`;
- `assessment.scores` — every changed student with before/after state;
- `assessment.cancel` — the written reason and the previous state.

Because entries are written after commit, a rolled-back or refused save leaves
no misleading log line.

### 3.2 Where the recorded data is visible

- **Student profile** — *Weekly assessment results* card (gated on
  `exams.view`): recent outcomes, summary counts and average percentage.
- **Class academic overview** (`/classes/{id}`) — enrolment, capacity,
  staffing, per-subject assessment coverage and recent assessments with links
  to the score sheets.
- **Weekly Assessment Coverage report** (`/reports/weekly-assessments`) — per
  class for a year or per subject for one class, print/PDF/Excel. It calls
  `WeeklyAssessmentService::forClass()` instead of rebuilding the aggregate, so
  the report and the class page are two views of one computation, and the suite
  asserts cell-by-cell equality in both locales.
- **Baccalaureate readiness** — the same recorded outcomes are read by the
  policy engine (§3.5).

### 3.3 Homework

Draft → published → closed. A draft is invisible to the class and cannot be
reviewed. Closing stops new expectations but still accepts corrections and
keeps every outcome. The review screen lists the real enrolment for the class
and year; a removed student is still displayed with their recorded state.
Totals are computed once in `HomeworkService::summarise()` (reviewed ÷ roster,
average over scored work only), and the score sheet, list, profile and tests
read that same figure. Overdue is an alert only when published work has
unrecorded students; it stops the moment the last outcome is entered.
Attachments are stored outside the web root and downloaded through a
permission-checked controller; an attachment can be tied to a student or left
unmatched and visible as such. Homework completion never feeds a subject grade.

### 3.4 Interventions

`intervention_plans` turns an at-risk observation into responsibility: student,
concern area, observed evidence, baseline, target, owner, start and review
date. `intervention_updates` is an append-only follow-up log. One open plan per
student/subject/concern is allowed; a second is refused, and a new plan after
closure is history rather than a duplicate. Overdue reviews are visible in the
list, the plan and the summary from one service computation, and an idempotent
sweep creates exactly one notification per overdue plan/review date, resolves it
when the condition clears and revives that row rather than stacking another.
Plans point at evidence; they never write to attendance, assessments, homework
or behaviour.

### 3.5 Baccalaureate readiness (versioned policy)

`database/official/academic-rules.json` is version 2. It carries four pathways,
Grade 2 subject choices, Grade 3 specialisations, configurable component
weights, and track `match` lists used when
`student_enrollments.academic_track` is blank but `classes.pathway_ar` names
the pathway (the real school's case). `AcademicRulesService` is the only reader
of that file: `pathways()`, `pathwayForLabel()`, `trackForPathwayLabel()`,
`pathwayName()`, `yearWorkRules()`.

`BaccalaureateReadinessService` derives requirements strictly from the
**weighted** components in the active policy:

- an unweighted component is never invented as a requirement;
- a weighted component with no evidence source is surfaced as a policy gap and
  keeps eligibility `pending`;
- eligibility is `not_applicable` (year work disabled/general track), `pending`,
  `eligible` or `not_eligible`; a known shortfall outranks an unknown one;
- 60 % is a **completion threshold**, not a subject mark;
- class-level expectations are computed once per class, not per student.

The screens explain every requirement per student, show recorded outcomes and
staff evidence notes, and carry the shared review/print control. The
`baccalaureate-readiness` document prints a portrait student report or a
landscape class roster; bulk export is scoped per class.

**Committed policy.** The package follows Egyptian Ministerial Decree No. 150
of 2026, Article 8, and weights six components:

| Component | Weight | Evidence source |
|---|---|---|
| Student project | 15 % | `projects` + final `project_evaluations` |
| Weekly assessment | 20 % | `assessments` type `weekly` |
| Homework and classwork | 15 % | `homework_assignments`/`homework_submissions` + `assessments` type `classroom` |
| Behaviour and attendance | 10 % | `attendance_records` (attended statuses from the policy) |
| First monthly assessment | 20 % | `assessments` type `monthly`, first calendar month with a round |
| Second monthly assessment | 20 % | `assessments` type `monthly`, second calendar month with a round |

The final examination is deliberately **not** a year-work component: it is a
separate result, and the readiness engine never reads it. The two monthly
assessments stay separate components, keyed by the calendar month of the
recorded assessment date; later monthly rounds remain recorded evidence but do
not create extra requirements.

**Single engine.** `BaccalaureateReadinessService` is the only year-work
calculation engine. The former `YearWorkService`/`YearWorkRepository` pair was
an unwired second engine with a stale category model and has been removed; the
legacy `year_work_entries` table remains in the PostgreSQL schema for
migration-history compatibility but nothing reads or writes it. The policy
package, the roster, the student explanation, the document and the tests all
read the same six-component weights.

### 3.6 Roles, portals and the print pipeline

- **Role governance** (`/settings/roles`, `settings.manage`) is a first-class
  Settings screen: the full permission catalogue grouped by module, a matrix per
  role, role creation with optional copy-from, and the Administrator role always
  retaining the catalogue. `RoleController::update` reads
  `postArray('permissions')` because `Request::post()` returns null for arrays.
- **Portals** are hard-scoped by identity: teacher by code/e-mail, student by
  `student_code = username`, guardian by `guardians.user_id`. Only
  `users.manage` holders get an identity switcher. A missing linked profile is
  an explicit empty state.
- **Print review** is the only path to the browser dialog. The review tab
  exposes page count, A4 preview, signatures, watermark, compact mode and zoom;
  fit-to-width waits for `state.preview.ready` and measures `offsetWidth`.
  Export formats are permission-checked server-side and are fetched through
  `/documents/{key}/export/{format}`.

---

## 4. Verification evidence

| Check | Result |
|---|---|
| `php tests/http/run.php` | **1 894 passed, 0 failed, 0 skipped** |
| `php tests/executive-office.php` | **101 passed, 0 failed** |
| `php tests/export-platform.php` | **60 passed, 0 failed** |
| `php tests/document-engine-contract.php` | **42 passed, 0 failed** (20 registered document types) |
| `php tests/roles-governance.php` | **29 passed, 0 failed** |
| `php tests/baccalaureate-readiness.php` | **50 passed, 0 failed** |
| `php tests/weekly-assessments.php` | **76 passed, 0 failed** |
| `php tests/homework.php` | **92 passed, 0 failed** |
| `php tests/rubrics.php` | **62 passed, 0 failed** |
| `php tests/projects.php` | **68 passed, 0 failed** |
| `php tests/calendar.php` | **60 passed, 0 failed** |
| `php tests/interventions.php` | **90 passed, 0 failed** |
| `php tests/academic-rules-engine.php` | **25 passed, 0 failed** |
| `php tests/i18n-parity.php` | **5 passed, 0 failed** (5 809 keys per locale) |
| `php tests/schema-parity.php` | **32 passed, 0 failed** |
| `php tests/online-readiness.php` | **322 passed, 0 failed** |
| `php tests/route-integrity.php` | **6 passed, 0 failed** (590 handlers, 207 views) |
| `php tests/postgres-parity.php` | **60 passed, 0 failed** |
| `php tests/postgres-upgrade.php` | **59 passed, 0 failed** |
| `php tests/postgres-workflows.php` | **71 passed, 0 failed** |
| `php tests/pg-modules-smoke.php` | **96 passed, 0 failed** |
| `php tests/redesign-checks.php` | all checks passed |
| `npm test` (full chain) | **exit 0 — every suite green** |

Service suites that create rows do so inside a transaction that is rolled back.
The HTTP suite builds its own disposable database, drives real forms and follows
redirects, then keeps that database for inspection. It does not point at `nizam`.

---

## 5. Visual and browser review performed

| Surface | Widths | Locales | Result |
|---|---|---|---|
| Shared top bar and shell | 360, 390, 768, 1024, 1366, 1920 | Arabic + English | No document-level horizontal overflow; no title/breadcrumb clipping except the longest single Arabic word at 360 px, which ellipsises while the document still fits |
| Executive navigation (15 routes) | 1366, 1920 | Arabic + English | Five stable groups, contextual tabs, no clipped or overflowing sub-navigation |
| `/baccalaureate` populated roster | 360, 768, 1024, 1366, 1920 | Arabic + English | One `h1`, no document overflow, table stacks at 360 px, no PHP diagnostics |
| `/baccalaureate/{id}` populated explanation | 360, 768, 1024, 1366, 1920 | Arabic + English | One `h1`, no table overflow at any width |
| Print review — student portrait | 1366 | Arabic | Review tab opens with a one-page A4 preview; export buttons produce PDF, PNG, XLSX, CSV and HTML with correct content types |
| Print review — class landscape | 1366 | Arabic | Landscape roster for the selected class; PDF/CSV/XLSX/ZIP all return their real content types |

The populated readiness screens used a **temporary fixture** in the disposable
database `nizam_http_test_dcfa959d` (four Baccalaureate classes, ten students,
weekly/monthly/classroom assessments, homework, scores). The fixture was
removed afterwards. The real `nizam` database was never written by a fixture;
only read counts were taken.

The **six-component Article 8 policy** was re-checked on the same throwaway
build at 360, 768, 1024, 1366 and 1920 px in Arabic and English, on
`/baccalaureate` and `/baccalaureate/2`: one `h1`, no document-level horizontal
overflow, the table wrapper does not overflow (334/334 px Arabic and 325/325 px
English at 360 px), all six policy badges plus the 60 % threshold render in
order, six student component cards render, and no PHP diagnostics appear. The
class's grade/pathway was temporarily set to a Baccalaureate pathway to
populate the screen and then restored to its original values; nothing was
written to `nizam`.

The remaining screens are HTTP-verified but not screenshot-reviewed at these
widths. That distinction is deliberate.

---

## 6. Remaining gaps

### Blocking a claim of complete school operating system

1. **Archive / retention rules.** Only per-module archive flags exist; there is
   no school-wide retention policy or archive browser.
2. **Executive attachments.** Documents can be linked to correspondence and
   tasks, but files cannot be attached to them.

### High

3. **Per-user notification preferences.** The shared notification centre
   supports categories, not a per-user matrix.
4. **Configurable automation builder.** Deadline reminders and fixed lifecycle
   transitions exist; arbitrary automation rules do not.
5. **Full visual coverage.** The screens named in §5 were reviewed; the rest of
   the application has automated HTTP coverage only.

---

## 7. What was **not** verified

- **Every screen at every width.** Only the surfaces in §5 were screenshot-
  reviewed. The rest was not.
- **A human click-through of every action.** The HTTP suite drives forms and
  redirects; it is not a human browsing session.
- **Offline network isolation for the new screens.** They introduce no external
  request, but that is reasoned from the code, not measured by disabling the
  network.
- **PostgreSQL end-to-end for every new screen.** The schema mirror and parity
  suites pass; the HTTP suite runs on MySQL/MariaDB.
- **Deployment, package rebuild, commit or push.** None was performed.

---

## 8. Readiness verdict

Nizam now has a coherent operating core: people and structure, attendance,
examinations, timetables and cover, admissions, finance and billing, HR,
transport, library, welfare and support plans, the Executive Office with
documents/delegations/org chart/audit, the academic record (assessments,
homework with attachments, rubrics, projects, calendar), role governance,
scoped portals, reports, a single print-review pipeline, backups, notifications
and audit. The automated evidence is **1 894 HTTP assertions plus the service,
schema, i18n, document, authorization, design and readiness suites listed in
§4**, all green.

It is **not** honest to call it a finished whole-school operating system yet:

- the Baccalaureate weighting question is open;
- school-wide archive/retention is absent;
- Executive correspondence/tasks cannot take file attachments;
- notification preferences and a general automation builder are absent;
- most screens have automated coverage without a screenshot pass at every
  width.

> Nizam is production-capable for the workflows it implements and has a real,
> verifiable academic and governance core. The remaining items above are known,
> scoped and not disguised as done.

---

## 9. Account recovery addendum — 2026-11-26

This addendum records the recovery work added after the measurements in §1–§8.
The earlier numbers are left as the audit-time baseline; they are not silently
rewritten.

### 9.1 What exists now

- In-application recovery: `/recover` (Recovery Card, username reveal, password
  reset, one-time replacement card), `/setup/recover-admin` (60-minute operator
  code), `/password/change` (forced or voluntary), and card issue/revoke under
  `/users`.
- Standalone **Admin Recovery Center** under `resources/recovery-center/`:
  its own loopback web app, installer, restricted grants, readiness check,
  owner CLI, tests, documentation, and reproducible ZIP build.
- Migrations 065 and 066 in both MySQL and PostgreSQL trees; the PG manifest
  lists 066.
- Shared card format and password policy, parity-tested between the
  application and the standalone kit.

### 9.2 Evidence added

| Check | Result |
| --- | --- |
| `php tests/account-recovery.php` | 37 named checks, PASS |
| `php resources/recovery-center/tests/run.php` | 86 passed, 0 failed |
| `php tests/recovery-center.php` | 41 passed, 0 failed |
| `php tests/schema-parity.php` | 32 passed, 0 failed |
| `php tests/postgres-parity.php` | 60 passed, 0 failed |
| `php tests/roles-governance.php` | 29 passed, 0 failed |
| `php tests/i18n-parity.php` | 5 passed, 0 failed |
| Recovery visual matrix | 50 screenshots, 5 widths × AR/EN, 0 overflow, 0 console/page errors |
| Recovery Center build | `dist/NizamRecoveryCenter-1.0.0`, 51 checksums recomputed, 0 mismatches |

### 9.3 What is still required before it is live

- Apply migration **066** to the school database (the live `nizam` database
  does not have it yet). The in-app card flow works on 065 alone; the
  standalone Center needs 066.
- Update the installed program at `C:\Program Files\Hadaba Al-Ahram School`;
  it predates `/recover`, cards, and the Center.
- Install the Center on the owner's computer, copy the site code, print cards,
  and rehearse a reset on a test account.
- PostgreSQL Center execution and a real power-loss test are not yet verified.
  See `RECOVERY_IMPLEMENTATION_STATUS.md` §7.

### 9.4 Verdict for recovery

The recovery subsystem is **functionally complete and test-backed in the
working tree**. It is not deployed, not committed, and not live on the installed
copy. No claim is made that the production database already has 066.

> The three recovery paths are deliberately distinct: a Recovery Card
> (`NZM-…`) for `/recover` and the standalone Center, a 20-character operator
> code for `/setup/recover-admin`, and the owner CLI that issues that code.
> Mixing them produces the “no active code” message that started this pass.
