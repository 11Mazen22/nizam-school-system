# Platform evolution — mobile families, teacher intelligence and multi-school tenancy

**Date:** 2026-12-03
**Scope:** migration 116, the mobile family portal, the teacher attention workspace, the platform console and the per-school module registry.
**Evidence:** commands in §8 were run against this working tree and the live development database. Claims that were not verified are listed in §9, not implied.

---

## 1. What changed

| Initiative | Delivered |
|---|---|
| Mobile parent experience | A rebuilt `/portal/family` reading surface for phones: child switcher, attendance ring, exam/homework/fee metrics, announcements, subject bars, attendance strip, homework, results, invoices and notifications, with a fixed four-item bottom bar. |
| Teacher intelligence | Rule-based attention statuses with the recorded numbers behind each signal, suggested teaching actions, a learner detail page, private observations and follow-up tracking. |
| Multi-school foundation | `schools` registry, `school_id` on every tenant root, session-resolved tenancy, a separate platform operator role, school provisioning, per-school module activation, a platform console and an audited audit trail. |

No SMS, WhatsApp or paid messaging was added.

---

## 2. Tenancy architecture

### 2.1 Shared schema, tenant root columns

Nizam keeps one schema and puts `school_id` on the entities that own school data:

`academic_years`, `grades`, `subjects`, `classes`, `students`, `teachers`, `guardians`, `announcements`, `settings`, plus `users.school_id`.

Child records (enrollments, scores, attendance, invoices, timetable slots) are reached through those roots. This was chosen over duplicating `school_id` onto every one of the ~180 child tables because every existing repository already loads a root row before it reads a child.

**Honest boundary:** the root tables and every new surface are enforced in SQL. Legacy child-table queries rely on the scoped root lookup that precedes them. A full column-per-table retrofit is not claimed.

### 2.2 Resolution and enforcement

- `App\Services\TenantContext` is the only source of the active school. It is populated from the signed-in `users` row by `TenantMiddleware` on every request, never from a URL, header or form field.
- The middleware also re-checks `schools.status`: a suspended school's session is destroyed and the user is sent to `/login`. Accounts are not mass-disabled, so reactivation does not revive accounts an administrator had switched off.
- A platform operator has `school_id = NULL`. Tenant-scoped repositories therefore have nothing to resolve, and platform screens cannot open student, result or finance records.
- Repositories that list or find roots (`StudentRepository`, `TeacherRepository`, `GuardianRepository`, `ClassRepository`, `SubjectRepository`, `GradeRepository`, `AcademicYearRepository`, `settings`, `users`) filter by `TenantContext::schoolId()`.
- `users.update()` and `users.setActive()` are scoped to the caller's school, so an id in a form is not permission to edit another tenant's account.

### 2.3 Deployment gate (shared multi-school is opt-in)

The shared platform console, provisioning and `bin/create-platform-admin.php`
are **unreachable by default**. `TenantContext::multiSchoolEnabled()` is false
unless the server sets `NIZAM_MULTI_SCHOOL=1`; while closed, `/platform*`
returns 404, `PlatformService::provision()` refuses, and the operator CLI exits
with an explanation. A normal school installation therefore runs the proven
isolated-school model and carries no exposed platform surface.

Enabling the gate is a deployment decision, not a configuration toggle for
school administrators. Set it only after the cross-tenant query audit for that
deployment covers every legacy child-table path listed in §9. The gate exists
because root-scoped enforcement alone is not sufficient evidence of universal
tenant isolation; `tests/platform-gate.php` proves the closed default.

### 2.4 Platform operator

Migration 116 creates the `platform_admin` role with exactly two permissions:

- `platform.manage`
- `platform.schools.view`

It holds no student, guardian, finance or examination permission. Create the first operator from the server shell:

```bash
php bin/create-platform-admin.php --username operator --name "Platform Operator"
php bin/create-platform-admin.php --list
```

The account starts pending. The script prints a single-use activation code exactly once; give it to the operator, who redeems it at `/activate` and chooses a password only they know. The script never accepts, prints or stores a password of its own choosing. Every operator creation is written to `platform_audit_events`.

### 2.4 Provisioning

`PlatformService::provision()` registers the school, copies the installation's settings as the new school's defaults, seeds the module catalog state, creates the first school administrator with the ordinary `admin` role, marks the school active and writes an audit event — **in one transaction**.

Validation covers name, Arabic name, slug format and uniqueness, administrator name, username format and uniqueness, optional e-mail, and locale. A refused request leaves no school, no user and no settings rows. The first administrator is created pending and receives a one-time activation code; they choose their own password. This is tested in §8.

### 2.5 School status and identity

`/platform/schools/{id}` shows the registry identity, population counts and every module with its dependency list. Operators can:

- edit name, Arabic name, slug and default locale (`school.updated` audit event);
- suspend or reactivate the school (`school.status` audit event);
- enable or disable a non-core module (`school.module` audit event).

---

## 3. Per-school module activation

- `installed_modules` remains the platform catalog.
- `school_modules (school_id, module_key, is_enabled)` is the school's entitlement; a missing row inherits the catalog default.
- `ModuleManager::isEnabled()` resolves through `TenantContext`; `ModuleManager::forSchool($id)` is the explicit platform-console override.
- `ModuleGateMiddleware` still denies the route and the navigation still hides the entry, so a disabled module is not reachable by direct URL.
- Enabling checks `DEPENDENCIES`; disabling refuses a core module and refuses a module that enabled dependants still need.
- The dependency list now includes `analytics` (depends on `core`, `people`, `academics`).

Module state is read from the database on each request (cached per school within the request), so a platform change takes effect without a restart.

---

## 4. Mobile family portal

`/portal/family` is a dedicated reading surface, not a compressed admin table. It is scoped under `.n-family`; no administration screen inherits its styles.

**Structure**

1. Child switcher (only when the family has more than one child) — horizontal, touch-sized, with each child's attendance rate.
2. Hero card — child name, class, code, attendance ring and four metrics (exam average, homework completion, outstanding balance, active projects).
3. Quick actions — results, attendance, homework, fees.
4. Announcements — school, guardian and the child's class audience, urgent/important prioritised.
5. Subject performance — bars per subject from scored weekly assessments and published exam scores. A subject with no result stays absent; it is never shown as zero.
6. Attendance — recorded counts and the last 14 recorded days, plus recent non-present events. The legend states that these are the school's records.
7. Homework, results, invoices, notifications, and the baccalaureate readiness block where it applies.
8. Fixed bottom navigation on phones; hidden at desktop widths where the page becomes a two-column layout.

**Security**

- The controller builds `$guardians` from `GuardianRepository::forUser()` (or the administrator's explicit selector) and `$children` from verified, non-revoked `student_guardians` links only.
- A `student_id` or `guardian_id` in the query string is accepted only if it is already in that allowed set. An unrelated id is ignored, never fetched.
- The portal is read-only apart from the existing learner homework submission path.
- Output is escaped with `e()`; all SQL uses bound parameters.

**Responsive and RTL**

Logical CSS properties (`margin-inline-start`, `inset-inline`, `border-inline-start`) keep the layout correct in Arabic RTL and English LTR. The bottom bar respects `env(safe-area-inset-bottom)`, targets are at least 44px, and `prefers-reduced-motion` disables the ring/chip transitions.

---

## 5. Teacher intelligence

### 5.1 Statuses and evidence

`TeacherInsightService` recomputes one of five statuses on every read:

| Status | Meaning |
|---|---|
| `needs_attention` | A high-confidence signal, or at least two independent signals. |
| `monitor` | A weaker signal worth watching. |
| `improving` | Average improved by at least 10 points and is now at least 60%. |
| `excellent` | Average at least 85%, no decline, no missing homework, attendance at least 95% where recorded. |
| `on_track` | No signal met. |

Guardrails:

- An academic judgement needs at least **two** scored assessments.
- A decline needs at least **four** assessments to compare a recent window with the earlier history.
- A subject-specific signal needs at least two scored assessments in that subject.
- Attendance needs at least five recorded days.
- No diagnosis, no family circumstances, no learning-disability language.

Every reason carries `code`, `high` and the `params` used: average, assessment count, threshold, subject, attendance rate, absence count or missing-homework count. The detail screen renders those parameters, so a teacher can check the claim against the record.

### 5.2 Suggested actions

Actions are stable keys (`action_reteach`, `action_practice`, `action_review_recent`, `action_monitor_next`, `action_subject_practice`, `action_attendance_follow_up`, `action_monitor_attendance`, `action_catch_up`, `action_recognise`, `action_reinforce`, `action_continue`) translated in both languages. They are suggestions for a teaching step, not automated decisions.

### 5.3 Thresholds

Stored as school settings and read through `SettingsService`:

| Setting | Default |
|---|---|
| `analytics.attention_average` | 50 |
| `analytics.monitor_average` | 60 |
| `analytics.decline_points` | 15 |
| `analytics.monitor_decline_points` | 8 |
| `analytics.attendance_floor` | 80 |
| `analytics.monitor_attendance` | 88 |
| `analytics.missing_homework` | 3 |
| Recent window | 3 assessments (fixed) |
| Minimum scored | 2 assessments (fixed) |

### 5.4 Class boundary

`/portal/teacher` resolves the teacher from the signed-in account, or from an administrator's explicit `teacher_id`. `/portal/teacher/student/{id}` calls `studentInsight()`, which returns `null` unless the learner is in that teacher's roster for the active year. A learner id in the URL is never trusted on its own.

### 5.5 Private observations

- Stored in `teacher_observations`, tenant-scoped and linked to year, teacher and learner.
- Categories: academic, attendance, engagement, wellbeing, positive.
- Fields: observation, action taken, follow-up date, outcome, status (`open`, `monitoring`, `closed`).
- Only the teacher who opened a note can update its follow-up; another teacher receives `not_authorised`.
- The family portal never reads this table. The audit trail records creation and follow-up updates.
- A teacher sees the learner's timeline, including notes by colleagues, but can only edit their own.

---

## 6. Database changes (migration 116)

MySQL `database/migrations/116_multi_school_platform.sql` and PostgreSQL `database/migrations-pg/116_multi_school_platform.sql`.

Added:

- `schools.slug`, `status` (`provisioning|active|suspended`), `settings`, `provisioned_at`.
- `users.school_id` (nullable, FK), `users.is_platform_admin`.
- `school_id` on `academic_years`, `grades`, `subjects`, `classes`, `students`, `teachers`, `guardians`, `announcements`, `settings`.
- Per-school unique keys: `(school_id, code)` for subjects, `(school_id, student_code)` for students, `(school_id, teacher_code)` for teachers, `(school_id, setting_key)` for settings.
- `school_modules` with FKs to `schools`, `installed_modules.module_key` and `users`.
- `platform_audit_events` (append-only operator history).
- `teacher_observations`.
- Permissions `platform.manage`, `platform.schools.view`, `teacher.insights.view`, `teacher.observations.manage`.
- Role `platform_admin` and teacher/admin grants for the two teacher permissions.

### 6.1 Backfill

Every existing row belongs to the installation's first school. The migration sets `users.school_id = 1` and relies on the `DEFAULT 1` on each new root column. It does not copy, move or delete any school record. `schools.slug` is set to `hadaba-al-ahram` for school 1; `school_modules` is copied from the global catalog.

This was executed on the development database: 1318 students, 38 teachers and all users remained assigned to school 1, and 16 module rows were seeded.

### 6.2 Backup and rollback

Before applying migration 116 a dump was written to `database/backups/pre-116-multi-school-<timestamp>.sql` with `mysqldump --single-transaction --routines --triggers`.

Rollback is restore-based, not a down-migration:

1. Stop the application.
2. Restore the dump above into the same database.
3. Remove the `116_multi_school_platform.sql` row from `migrations` only if the restore did not include it.
4. Re-run `/readyz` and `php database/migrate.php --status`.

The migration is additive except for the four unique-key replacements. Restoring the dump is the safe reversal because the new tables may already hold observations and audit events that a naive `DROP COLUMN` would silently discard.

---

## 7. Migration and deployment instructions

### Offline (XAMPP/Windows)

```bash
php database/migrate.php
php bin/create-platform-admin.php --list      # optional: confirm an operator exists
```

Then open `/platform` as the platform operator. Do not run the platform console against a school account.

### Online (Railway/PostgreSQL)

1. Take a database backup through the existing backup tooling.
2. Apply migrations with the deployment entrypoint (`packaging-online/entrypoint.sh`) or `php database/migrate-pg.php`.
3. Confirm `/readyz` returns 200.
4. Create the platform operator once, from a shell with database access, using `bin/create-platform-admin.php`.
5. Confirm a school account still sees only its own students, and a platform account is refused on `/students`.

The PostgreSQL twin is registered in `database/migrations-pg/manifest.json`; `tests/online-readiness.php` compares the manifest with the files and the live schema.

---

## 8. Verification performed

| Check | Command | Result |
|---|---|---|
| PHP syntax of every changed file | `php -l` over the changed tree | PASS |
| Platform, tenancy, teacher intelligence and guardian scope | `php tests/platform-evolution.php` | **PASS** — both groups |
| Portal composition and query budgets | `php tests/portal-workspaces.php` | **63 passed, 0 failed** (teacher workspace measured 8 SELECTs) |
| Portal depth and revocation | `php tests/portal-depth.php` | PASS |
| Operational module invariants (fixture updated for `school_id`) | `php tests/module-integrity.php` | PASS |
| Live UI, family portal, teacher dashboard, learner detail, platform registry and module toggle | PHP built-in server on `127.0.0.1:8899`, real sign-in, CSRF-protected POSTs | 200/302 as expected; no PHP warnings in the server log |
| Tenant denial | platform account on `/students` and `/portal/family` | 403 |
| Platform provisioning and cleanup | `php tests/platform-evolution.php` | one school added; duplicate slug/username left none; QA rows removed |
| Migration 116 | `php database/migrate.php` | applied; 1318 students and 38 teachers backfilled to school 1 |

The UI pass created a temporary administrator, guardian and links, exercised the pages and the observation POST, then removed those rows and stopped the server. The platform test created one uniquely named QA school and removed it, including modules, settings, users and audit rows.

`tests/platform-evolution.php` covers:

- three synthetic learners with low, high and declining marks — statuses, averages, change, reason codes and reproducible evidence;
- a learner outside the teacher's class returning `null`;
- observation creation, cross-teacher refusal and follow-up closure;
- two guardians linked to overlapping children, each seeing only their own;
- provisioning atomicity, duplicate refusal, per-school settings isolation, per-school modules and dependency refusal, tenant-scoped student reads, suspend/reactivate, and the platform role's permission boundary.

### Query budget

The teacher workspace stays at 8 SELECTs. The attention pass is deliberately computed beside the workspace in `PortalController::teacher`, not inside `PortalService::teacherWorkspace`, because it reads assessment history and would otherwise break the workspace's documented budget.

---

## 9. Known limitations

1. **Tenant enforcement is root-scoped, not universal.** New and root entities are enforced in SQL. Legacy child-table modules still rely on the scoped root lookup; there is no database RLS policy per table on MySQL. Because universal isolation is not proven, shared multi-school remains behind the `NIZAM_MULTI_SCHOOL=1` gate (§2.3) and the product ships as an isolated-school installation by default.
2. **One deployment, many schools — not database-per-tenant.** The earlier ADR proposed database-per-tenant for cloud SaaS. This implementation uses a shared schema with tenant roots, which is the documented choice for the current product. A future move to database-per-tenant would be a deployment change, not a rewrite.
3. **No school self-service onboarding UI.** A platform operator provisions a school and its first administrator. The school then uses the existing setup/settings screens. The 11-step wizard document describes the school-side configuration, not platform provisioning.
4. **Platform operator creation is CLI-only.** This is deliberate: appointing a platform operator requires server access.
5. **No per-school branding beyond the existing school profile/logo fields.** The schema has a `settings` JSON column on `schools`, but the console does not edit arbitrary JSON.
6. **The teacher attention model is rule-based.** It is explainable and uses real records, but it is not a predictive model and makes no diagnosis. Thresholds are global defaults copied to each school; a school-specific threshold editor is not part of this change.
7. **The mobile portal was exercised on a desktop browser at narrow widths, not on physical iOS/Android devices.** RTL and responsive rules were inspected in the rendered HTML and CSS; a real device pass remains a go-live check.
8. **PostgreSQL migration 116 is now executed, but not on Railway.** `tests/postgres-parity.php` applied the complete PostgreSQL migration set (including 116) plus seeds to a disposable PostgreSQL 18.6 server: **82 passed, 0 failed**, including real school provisioning, duplicate refusal, suspension and per-school modules. That is local execution evidence, not production runtime evidence; Railway still needs its own preflight and deployment run.

---

## 10. Role guides

### Parent

1. Sign in with the account the school linked to your family.
2. `/portal/family` opens on your first child. Use the child strip to switch.
3. The hero shows attendance, exam average, homework completion and balance. The quick actions jump to results, attendance, homework and fees.
4. Announcements and school notices appear above the subject list.
5. You can only see children with a verified guardian link. If a child is missing, contact the school; the portal cannot add links.

### Teacher

1. `/portal/teacher` opens your classes, today's timetable, review queue and **Students requiring attention**.
2. A badge is a prompt, not a verdict. Open the learner to read the recorded evidence and the suggested next step.
3. Record a private observation with what you saw, what you tried, and a follow-up date. Families do not see it.
4. Update the follow-up outcome when you have one; the timeline keeps the history.
5. If you cannot open a learner, they are not in one of your classes for the active year.

### Platform operator

1. Sign in and open `/platform`; the dashboard lists every school with live population counts and the recent audit trail.
2. **Register school** provisions the school, its settings, its modules and its first administrator in one transaction.
3. Open a school to edit its identity, suspend/reactivate it, or change module entitlements.
4. A module with enabled dependants cannot be disabled; a core module cannot be disabled.
5. The console does not open student records. Use a school account for that, and only when the school authorises it.
