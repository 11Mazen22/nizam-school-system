# Mission center — the unified task system (2026-12-05)

**Scope:** mandate §10 (NIZAM Personal Mission Center), on branch
`nizam/unified-platform-20261205`. No schema change, no migration, no
deployment, no production access.

## 1. The initial gap

The platform already had role portals (`/portal/student`, `/portal/teacher`,
`/portal/family`, `/student-affairs`, `/finance`, `/exams/administration`) and a
handful of ad-hoc dashboard alerts. There was **no single destination** that
answered "what needs me now?" across a person's roles, and no shared contract
for a mission's source, priority, deadline or completion state.

A first pass added `GET /missions`. It passed its own suite but, on audit, had
real engineering defects:

| Defect found in the first pass | Why it mattered |
|---|---|
| A hard `85%` attendance threshold | The school's own attendance rule lives in `attendance_policy_rules` (migration 108) and is resolved per learner, grade, track and date with approved overrides. `85` was an invented policy. |
| Teacher review missions marked overdue unconditionally | `overdue` was passed as `true` for every review row instead of being derived from the deadline. |
| Guardian projection was N+1 | One homework query per child on every page load. |
| No failure isolation | Any repository error replaced the whole page with "nothing needs you" — a false empty state. |
| No `status`, `type` or `entity` in the contract | The UI could not group or verify a mission, and no client could tell what record produced it. |
| No status sections, no partial-failure state | A flat list and an empty state that could lie. |
| `tests/missions.php` absent from `npm test` | The feature's suite was never run by the project's own gate. |
| `hr.manage` gated a page that requires `hr.view` | A manage-only account would get a refused destination. |

## 2. What was built

| File | Purpose |
|---|---|
| `app/services/MissionService.php` | Projects open work from the modules that own each record, gated by the permission the destination route enforces. |
| `app/controllers/MissionController.php` | Read-only `GET /missions` for the signed-in account and active academic year. |
| `views/missions/index.php` | Bilingual summary, three status sections, mission cards with a clear action. |
| `public/index.php` | `GET /missions` behind `requiresAuth()`. |
| `app/helpers/functions.php` | Sidebar entry `nav.missions`. |
| `lang/en.php`, `lang/ar.php` | Complete `missions.*` namespace in both locales (including status, priority and partial-failure keys). |
| `app/repositories/HomeworkRepository.php` | `pendingForStudents()` — one batched statement for all of a guardian's children. |
| `tests/missions.php` | Contract, determinism, permission, identity and completion suite. |
| `tests/missions-performance.php` | Measured statement count and latency per account. |

## 3. What was hardened in this completion pass

- **Attendance follows the school's rule, not a constant.** The learner mission
  calls `AttendancePolicyEngine::evaluate()`. It appears only when a rule is
  configured for that learner and that learner is below it. An advisory
  (unapproved) rule is labelled provisional; an enforced rule states the
  threshold and the counted/attended days. With no rule configured, no
  attendance mission exists.
- **One priority model.** `MissionService::priorityFor()` is the single rule:
  recovery is critical; overdue or due today/tomorrow is high; everything else
  is normal. It is a pure static method and is asserted without a database.
- **One status model.** `overdue` | `due_soon` (≤ 3 days) | `upcoming` |
  `action_required` (no deadline), derived from the mission's own due date and
  the supplied reference date.
- **A stable contract** — `id`, `role`, `source`, `type`, `status`, `title`,
  `description`, `url`, `action`, `icon`, `priority`, `due`, `overdue`,
  `entity{kind,id,...}`. Personal missions carry the owning learner in
  `entity.student`.
- **Deterministic ids** that include the context that distinguishes them:
  `homework:student:{student}:{assignment}`,
  `homework:guardian:{student}`, `attendance:class:{class}:{date}`,
  `attendance:school:{date}`, `homework:review:{assignment}`,
  `recovery:queue`, `admissions:pending`, `hr:pending`, `finance:unpaid`.
- **Business-rule guards** on learner homework: closed assignments are history,
  drafts never appear, submitted/late/excused work is no longer a mission, and
  an assignment set for a later day is not yet actionable.
- **Destination permissions match reality**: teacher review needs
  `homework.view` + `homework.manage`; attendance needs `attendance.view` +
  `attendance.manage` and the attendance module; HR needs `hr.view` +
  `hr.manage`; admissions and finance include their module gate.
- **Guardians** are resolved only through `GuardianRepository::forUser()` and a
  verified, unrevoked `student_guardians` row; children are deduplicated across
  multiple guardian identities and counted in one batched query.
- **Finance** is gated on the authoritative `total_outstanding > 0`, not on a
  status label alone.
- **Partial failure is explicit.** Each section (student, teacher, guardian,
  office) is isolated. A failing section is reported in `failed`, the summary
  carries `partial`, the page shows a warning naming the affected role, and an
  empty list under failure is not presented as "nothing needs you". The error
  log records the message only — never SQL, records or a stack.
- Consistent sorting (overdue → priority → deadline → id) so two loads cannot
  reorder equal rows.

## 4. Mission sources and business rules

- **Student** — published homework not handed in (submitted/late/excused
  excluded, drafts and closed excluded, future assignments excluded); overdue
  escalates to high. Attendance follow-up only against a configured rule.
- **Teacher** — homework past its due date with unreviewed submissions, limited
  to the teacher's own assignments; today's unrecorded attendance for the
  teacher's own classes, only on a school day, only with the attendance
  permission and module.
- **Guardian** — pending homework for each verified, unrevoked child only;
  earliest due date drives overdue/priority.
- **Administration** — recovery requests awaiting an identity check
  (`pending` + `verified`), admissions in `application`/`review`, staff leave
  in `pending`, and classes with no attendance today on a school day.
- **Finance** — invoices with a non-zero outstanding balance in the active year.

Missions are **derived, never stored**. Completing the underlying work removes
the mission on the next load; there is no second to-do table to drift.

## 5. Permission boundaries

Identity is always the session (`$_SESSION['user_id']`) resolved through the
account's linked person records. No mission generator reads a user, student,
guardian or role id from the request. Every generator is gated by the
permission its destination route enforces, and the destination route enforces
its own guard independently. `GET /missions` itself requires authentication
only; every row it contains is authorised twice.

Verified negative cases (in `tests/missions.php`):
- a permission-less session produces **no** mission at all;
- `portal.student`, `portal.teacher`, `portal.family`, `users.manage`,
  `admissions.view`, `hr.manage`, `finance.view` and `attendance.manage` each
  unlock only their own sources — a finance-only session cannot see homework;
- a learner's homework mission belongs to that account's linked learner;
- a guardian's mission belongs to a verified child of that account.

## 6. Role coverage

The database has 20 roles. Mission coverage is deliberately by responsibility,
not by role name:

| Role family | Sources | Result when nothing is open |
|---|---|---|
| Student | homework, policy-based attendance | empty (expected) |
| Teacher | own homework review, own class attendance | empty (expected) |
| Guardian | verified children's homework | empty (expected) |
| Administrator | recovery, admissions, HR, school attendance | empty (expected) |
| Finance | outstanding invoices | empty (expected) |

Every other role (registrar, librarian, nurse, transport, welfare, security,
… ) has no queued record that this projection owns, so its center is correctly
empty. No responsibilities were invented to populate it. Where such a role
later gains an owned queue, it is one generator away.

## 7. Measured performance

`php tests/missions-performance.php`, MySQL session statement counter, 5 runs
per account, current dev dataset (7 active accounts, no learner records yet):

| Metric | Result |
|---|---|
| SQL statements per account | 13–14 (target ≤ 60) |
| Median wall clock | 7.0–9.3 ms |
| p95 / worst | 28.0 ms (target ≤ 500 ms) |

The guardian projection was the only N+1 shape and is now one statement. No
index or migration was added: no query was measured as needing one, and the
existing indexes already cover the scoped predicates. The numbers are for the
small dev dataset; they are a floor, not a load test for a full school.

## 8. Tests and gates (all run in this tree)

| Check | Result |
|---|---|
| `php tests/missions.php` | **118 passed, 0 failed, 0 skipped** |
| `php tests/missions-performance.php` | **2 passed, 0 failed** |
| `php tests/http/run.php` | **2243 passed, 0 failed, 0 skipped** |
| `php tests/route-integrity.php` | **7 passed** |
| `php tests/architecture-contract.php` | **16 passed** |
| `php tests/access-matrix.php` | **14 passed** |
| `php tests/i18n-parity.php` | **5 passed** |
| `php tests/dead-actions.php` | **10 passed** |
| `php tests/docs-consistency.php` | **26 passed** (after `--write`) |

The mission suite covers: full contract shape; local destinations; status and
overdue consistency against a fixed reference date (`2026-12-05`, not the wall
clock); unique and stable ids; summary/role totals; the permission matrix; the
learner and guardian identity scoping; permission-less emptiness; and the
completion transition — a rolled-back fixture inserts a published past-due
assignment (mission appears), a future assignment (no mission), then records
submission (mission disappears) with the database restored.

## 9. Browser acceptance

Performed in the running application (PHP built-in server, real Chromium
session, signed in as the administrator), against disposable fixtures created
and then removed from the dev database.

- **Arabic, desktop (RTL):** full right-to-left page, sidebar on the right,
  summary cards ordered right-to-left, correct Arabic terminology.
- **English, desktop (LTR):** mirrored layout, labels fit, actions on the
  correct edge.
- **Mobile web (390 px):** summary cards stack; `document` scroll width 381 px
  against a 390 px viewport — no horizontal overflow.
- **Mixed priorities:** 3 open / 1 overdue / 2 high / 1 due soon across three
  sections (overdue, due soon, other) with the correct badges.
- **Completion loop:** opened the overdue mission → student portal → submitted
  the homework → returned to `/missions`; the mission was gone and the counters
  became 2 / 0 / 1 / 1.
- **Empty state:** after removing the fixtures, zeros and the "nothing needs
  you" explanation, with the note that missions come from live records.
- **Anonymous access:** `GET /missions` → 302 `/login`.

Screenshots: `docs/release/screenshots/mission-center/`
(`ar-desktop.png`, `en-desktop.png`, `en-mobile.png`,
`ar-after-completion.png`, `ar-empty.png`).

Not performed: signed-in browser sessions as a plain student, teacher or
guardian. This dev database contains only the administrator and identity
fixtures — no learner/teacher/guardian login with a known credential exists.
Those role paths are covered by the service-level identity and permission
assertions in `tests/missions.php` and by the 2,243-assertion HTTP suite, not
by a browser session. Stating otherwise would be a false completion claim.

## 10. Limits and dependencies

- No staging or production deployment in this pass; both are unchanged.
- The performance figures are for the current dev dataset, not a loaded school.
- Attendance missions remain invisible until the school records a rule in
  `/attendance/policy`; that is deliberate policy behaviour, not a gap.
- Mission data depends on the owning modules having real records.
- External blockers are unchanged: production cutover authorization, scheduled
  backup token, mass-provisioning authorization, 16 unplaced learners, Play
  store/keystore/Firebase, SMTP, school DNS/LAN and a privacy-policy URL.
