# المكتب التنفيذي — Executive Office

## 1. What this increment delivers

The Executive Office is an integrated Nizam module, not a separate application. It reuses Nizam authentication, roles/permissions, users, teachers, activity logging, in-app notifications and the shared layout/design system.

Implemented operational areas:

| Area | Real functionality |
|---|---|
| Executive overview | Live counts, own assignments, upcoming meetings, recent decisions/requests, executive audit activity, scoped for staff |
| Organisation | Configurable positions, departments and memberships; hierarchy parent; expiry recalculated every request; an existing membership is editable (position, department, period, status, notes) through the same validation as appointment |
| Tasks | Create, assign/reassign, acknowledge, start, progress, submit for review, return, hold, cancel, verify completion, comments, full timeline |
| Decisions | Draft → review → approve/reject → issue → implement → verify → close/cancel; approval identity and dates preserved; explicit conversion to a linked implementation task |
| Meetings | Schedule, invite members, record attendance, mark held, draft/approve minutes, create linked decisions and follow-up tasks |
| Administrative requests | Staff submission, routing to a reviewer, approve/reject with justification, execution → completion → closure |
| Correspondence | Register incoming/outgoing/internal items, classification, status and archival |
| Calendar | One month view of meetings, task deadlines, decision deadlines and request deadlines, scoped by permission |
| Organisation chart | A drawn, collapsible org chart under the organisation screen: positions, departments and memberships with their reporting lines, plus unassigned memberships called out separately; the list remains the editing surface |
| Audit viewer | `/executive/audit` reads the shared `activity_logs` with executive-scoped filters (actor, entity, action, date range), pagination and the same permission model; it is a view of the existing log, not a second log |
| Follow-up | Overdue/approaching assignments, decisions in implementation, outstanding requests, unassigned work |
| Approval centre | One queue of matters awaiting a decision the member can actually make: decisions in review, requests not yet decided, task completion awaiting verification, and drafted minutes awaiting approval. Sections are hidden unless the member holds (or is delegated) the permission that owns the action |
| Decision document | Any decision prints through the Document Engine (`executive-decision`) as a one-page official document with reference, text, dates, owner, department, full action trail and signature block — never by printing the application page |
| Correspondence document | Registered mail reproduces as an official document (`executive-correspondence`): reference, direction, date, sender/recipient, confidentiality, body; outgoing/internal mail carries the signature block, incoming mail is reproduced as received |
| Report document | The reports window prints through the Document Engine (`executive-report`) with the same metrics the screen shows, the full metric table, department workload and signature block — the CSV export remains available beside it |
| Guided setup | `/executive/setup` walks through organisation → members → responsibilities → permissions → workflow → operational settings → review, keeping every stage reachable, with a readiness gate that blocks activation until positions, departments, active members, responsibility coverage and role authority all pass |
| Reports | Date/department-filtered real indicators, department workload, CSV export, missing data shown as `—` |
| Notifications | Existing Nizam notification centre receives assignment, review, approval, rejection, meeting and escalation messages |
| Reminders | Due-soon and overdue processing, idempotent per task/threshold, manual action and authenticated scheduled endpoint |

## 2. Architecture

- Controllers: `app/controllers/Executive*`.
- Services: `app/services/ExecutiveService.php` and one lifecycle service per domain.
- Repositories: `app/repositories/Executive*`.
- Views: `views/executive/**`.
- Design additions: `public/assets/css/executive.css`.
- Migration: `database/migrations/047_executive_office.sql`.
- Tests: `tests/executive-office.php`.

Every write path validates input in the controller/service, authorises again in the service, writes through PDO prepared statements, records an `activity_logs` entry for critical actions, and uses `ExecutiveTransaction` so an outer transaction (test or batch) is respected.

### Access model

Routes use `RoleGuardMiddleware::requiresPermission(...)`. Record mirrors are then scoped again:

- `executive.manage` identifies an office manager (admin/owner/principal/director by default templates).
- A staff member with `executive.view` sees only tasks they own/created and requests they submitted or review.
- Unrelated staff cannot open a task by guessing its ID (`ExecutiveTaskService::canView`).
- Only `executive.tasks.review` can verify completion.
- Only `executive.decisions.approve` can approve/reject/issue/verify/cancel a decision.
- Configuration requires `executive.configure`.
- Leadership registers (decisions, meetings, correspondence, reports) use their own view permissions, granted to leadership/auditor templates, not to generic staff.

Permissions added: `executive.view`, `.manage`, `.configure`, `.tasks.manage`, `.tasks.review`, `.decisions.view`, `.decisions.approve`, `.meetings.view`, `.meetings.manage`, `.requests.process`, `.correspondence.view`, `.correspondence.manage`, `.reports.view`.

## 3. Database

New tables (all InnoDB/utf8mb4, foreign keys and indexes):

`executive_positions`, `executive_departments`, `executive_memberships`, `executive_tasks`, `executive_task_updates`, `executive_meetings`, `executive_meeting_attendees`, `executive_decisions`, `executive_decision_actions`, `executive_requests`, `executive_correspondence`, `executive_reminders`.

No existing table is altered and no existing row is changed except additive configuration:

- one `installed_modules` row (`executive_office`),
- the new permission catalogue rows,
- default role-template grants,
- suggested position templates (no memberships).

Memberships reference `users`/`teachers`; they never copy staff identity. A CHECK constraint requires at least one identity.

Backup taken before migration, verified non-empty: `database/backups/pre-executive-20261123-041913.sql` (888 KB). It is ignored by `.gitignore`; never commit it.

### Rollback (manual, reversible)

Dropping the module destroys Executive Office records, so do it only with explicit authorisation and after a fresh backup:

```sql
DROP TABLE executive_reminders, executive_correspondence, executive_requests,
  executive_decision_actions, executive_decisions, executive_meeting_attendees,
  executive_meetings, executive_task_updates, executive_tasks,
  executive_memberships, executive_departments, executive_positions;
DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'executive');
DELETE FROM permissions WHERE module = 'executive';
DELETE FROM installed_modules WHERE module_key = 'executive_office';
```

No Nizam core table is touched by this rollback. `activity_logs` entries are append-only and are intentionally retained.

## 4. Configuration and first use

Start at **التهيئة الموجّهة** (`/executive/setup`), which drives the same configuration services as the configuration screen:

1. **Organisation** — review/rename/reorder the nine suggested position templates (templates, not an official structure) and create the school's actual departments and parent relationships. Gate: at least one active position and one active department.
2. **Members** — appoint memberships by linking an existing user account (and/or a teacher record), and edit any existing membership from the same table. The edit screen changes position, department, period, status and notes; the appointed person is fixed, the membership being edited is excluded from its own overlap check, and an appointment that would give the same person the same position in an overlapping period is refused. Only accounts can sign in and carry authority; teacher-only memberships are reported explicitly. Gate: at least one active member.
3. **Responsibilities** — shows which active member is accountable for each executive area (decisions, requests, tasks, meetings, correspondence, documents, delegations), computed from the permissions their role grants; uncovered areas are flagged. Gate: at least one covered area.
4. **Permissions** — the executive permissions held by each role. Changes are made on the roles & permissions screen; the wizard only reports. Gate: at least one role holding `executive.view`.
5. **Workflow** — the decision, request, task, meeting and minutes chains exactly as the server enforces them, with live counts per stage.
6. **Operational settings** — the reminder lead time (`executive.reminders.window_days`, default 3, used by due-soon reminders) and the current activation state.
7. **Review** — the four mandatory gates, a fix link per failed gate, and the activation action. Activation is refused server-side while any gate fails; once activated, the date is stored in `executive.setup.completed_at` and shown on the wizard and on the overview.

Every stage can be revisited at any time; forms submitted from the wizard return to the same stage, forms submitted from the configuration screen return to their section. No sample members, decisions or tasks are seeded.

Reminders are still triggered by `POST /scheduled/executive-reminders` with the existing scheduled bearer token.

## 5. Verification performed

- `php tests/executive-office.php` — **101 passed, 0 failed** (includes the request-register join regression, both new documents, the four setup gates, refused activation, membership editing with the overlap self-exclusion, the reminder lead time changing what `runReminders()` selects, and the audit viewer's filters/pagination); transaction rolled back, no test rows retained.
- `php tests/http/run.php` — **1524 passed, 0 failed, 0 skipped** at the time of this handoff (includes `/executive/requests` without SQL diagnostics, the setup wizard for admin/anonymous/limited users, every setup stage, the membership edit screen and its overlap refusal, activation refused while a gate is closed and persisted once it passes, the saved reminder lead time, and `/executive/audit` authorization).
- Correspondence and report documents built from real rows in a rolled-back transaction and exported to PDF (72 KB / 78 KB), not only composed as HTML.
- `php tests/i18n-parity.php` — **5 passed, 0 failed** (3 698 keys per locale).
- PHP lint on every new controller/service/repository/view and both language files.
- HTTP smoke against the real app: all Executive pages returned 200 with content; a task was created through the real form/controller and rendered; a staff account got 200 on overview/tasks and 403 on configuration/decisions/reports.
- Executive navigation was visually reviewed at 1366 px (Arabic) and 1920 px (English and Arabic): five stable groups, contextual tabs, no clipped top bar or overflowing sub-navigation.
- Test users and the smoke task were removed afterwards.

The rest of the module was not screenshot-reviewed at 360/768/1024, and no browser click-through of every action was performed. The calendar/print CSS is implemented and exercised over HTTP but was not screenshot-reviewed at those widths.

## 6. Deliberately not delivered in this increment

Updated status of the list below: central document management and delegated
acting authority **are delivered** (migration `048`, 18 permissions, document
lifecycle and delegation lifecycle covered by the lifecycle test); the approval
centre and the printable decision document are **delivered** with the module
tests and HTTP route smoke. The items still missing are kept below so the
document never overstates the module.

These are **not implemented** and must not be described as complete:

- Correspondence/task attachments are still not supported (documents can be linked to a correspondence/decision record instead).
- Configurable multi-stage approval workflow engine and separation-of-duties rules beyond the fixed decision/task/request lifecycles.
- Generic archive module and retention rules.
- Configurable automation-rule builder (only deterministic deadline reminders and explicit decision→task/meeting→task actions exist).
- Dedicated executive notification preferences (existing notification centre and categories are reused).
- Production deployment, package rebuild and commit: not performed.

Delivered since the list above was first written: the visual org chart
(`/executive/org-chart`), the executive audit viewer (`/executive/audit`), and
the PostgreSQL mirrors of migrations 047–061. The chart's active/inactive
rules and the audit viewer's search, entity filters and pagination are covered
by `tests/executive-office.php`, and their screens are exercised by the HTTP
suite.

## 7. Operational notes

- Reminder endpoint is bearer-token protected like the other scheduled endpoints and is idempotent through `executive_reminders`.
- “Completed” is only reachable through authorised verification; progress and passing due dates never complete a task.
- Approved minutes and approved/issued decisions cannot be silently edited through the UI.
- Deadline changes and ownership changes create audit entries.
- Confidential correspondence is permission-gated but is not encrypted at rest by this module; classify and grant accordingly.
- Date arithmetic uses MySQL/MariaDB functions (`CURRENT_DATE`, `DATE_ADD`, `DATEDIFF`), consistent with the verified offline deployment.
