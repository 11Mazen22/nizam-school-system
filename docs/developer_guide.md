# Developer guide

Nizam is an offline-first school operating system: PHP 8.2, MariaDB in the
school, PostgreSQL for the online deployment, vanilla PHP views, no build step.
This document describes the architecture the code actually implements. The
inventory block at the end is generated from the live tree and database by
`tests/docs-consistency.php`; edit the prose, never the numbers by hand.

## 1. Layers and the one-way dependency rule

```
HTTP request
  public/index.php          route table
  app/Middleware/*          session, CSRF, academic-year context, module gate,
                            permission guard, executive authority
  app/Controllers/*         read the Request, call one service, choose a view
  app/Services/*            business rules, transactions, audit
  app/Repositories/*        all SQL for one aggregate
  MariaDB / PostgreSQL
```

- **Controllers never issue SQL.** Eight controllers hold a named, justified
  exception (`tests/architecture-contract.php`): Assessment, Finance, Homework,
  Import, Intervention, Recovery, Settings and Setup. Everything else must go
  through a repository.
- **Controllers never read superglobals.** Input arrives through `App\Request`
  (`post()`, `postArray()`, `query()`, `file()`, route parameters). The signed-in
  user id is the single `$_SESSION['user_id']` exception.
- **Services own the rules.** A state transition, a legal score, a roster check
  or a "closed period refuses payment" rule is enforced in the service, not in
  the view and not only in the controller. The controller translates `ERR_*`
  codes into bilingual flash messages.
- **Repositories own SQL.** Parameter binding only; a repository never reads the
  request and never decides policy.
- **Views render.** They escape with `e()`, compute no business figure and carry
  no inline JavaScript (CSP is `script-src 'self'`).

`tests/architecture-contract.php` makes the rule executable: it counts
controllers, repositories and services, refuses a superglobal in a controller,
refuses a controller bypassing its repository, and refuses a repository that
does not prepare a statement.

## 2. Request lifecycle

1. `public/index.php` matches the route with its ordered table (literal segments
   before placeholders; `{id}` is digits, other placeholders `[a-z0-9_-]+`).
2. Middleware runs in the order the route declares: session, CSRF (POST),
   academic-year context, module gate, permission guard, executive authority.
3. The controller resolves *which* record the account may see (own class, own
   child, own record) and calls the owning service.
4. The service validates, runs its transaction (`DbTransaction::run()` nests
   with savepoints), writes its audit entry, and returns a projection.
5. The controller flashes a result and redirects, or renders one view under
   `views/layout/start.php` / `end.php`.

A route is the only door. Navigation is a convenience: hiding a link is never
the security boundary, and every route is asserted to name a real controller
method by `tests/route-integrity.php`.

## 3. Modules, permissions and navigation

- A **module** is a switchable area (`modules` table, `ModuleGateMiddleware`).
  The permission catalogue carries its own `module` grouping: 39 groups cover
  the 129 permissions.
- A **permission** is an action code (`homework.manage`, `finance.manage`,
  `reflections.write`). Roles hold permissions through `role_permissions`.
  The full role × permission matrix is generated into `docs/access-matrix.md`
  and verified against the database by `tests/access-matrix.php`.
- The **sidebar** is one catalogue (`navItems()` in `app/helpers/functions.php`):
  63 destinations in ten groups (`main`, `academic`, `people`, `operations`,
  `welfare`, `reports`, `system`, `business`, `portals`, `executive`). A group
  key outside that set fails the design checks.
- Portal permissions are separate (`portal.student`, `portal.family`,
  `portal.teacher`). A guardian also needs a verified, non-revoked relationship
  link; a data-entry draft link grants nothing (migration 090).

## 4. Data ownership and history

- Each table has one owning repository. A second writer is a defect, not a
  shortcut.
- State machines are explicit: `draft → published → closed` (homework),
  `pending → partial → paid | cancelled` (invoices, where a closed period
  refuses new payments), `waiting → ready → fulfilled | cancelled` (library
  holds), `draft → active → completed | cancelled` (improvement plans),
  `submitted → assigned → started → resolved → closed` (front office),
  `pending → verified | revoked` (guardian links).
- Where an audit trail is required, history is append-only and written in the
  same transaction as the state change: `*_events`, `guardian_link_events`,
  `academic_calculation_snapshots`, `activity_log`, document versions.
- Deactivation replaces hard deletion for facilities, users and academic
  records; a verified guardian link is revoked, never deleted.
- Historical academic output is reproduced from a snapshot, not from current
  configuration: `academic_calculation_snapshots` stores the grading bands,
  rules version, algorithm and raw inputs, and replay recomputes from it.

## 5. Two engines, one contract

- `database/migrations/` is MariaDB; `database/migrations-pg/` is the
  PostgreSQL twin. `database/migrations-pg/manifest.json` names the required
  tables, RLS tables and policies for the online deployment.
- Migrations are forward-only. The rollback strategy is a pre-migration backup.
- `php database/migrate-pg.php` applies the PostgreSQL set; `/readyz` reports
  `schema_pending:N` until it is clean (`tests/online-readiness.php`).
- Schema parity is checked by `tests/schema-parity.php`; workflow parity by
  `tests/postgres-workflows.php`; the HTTP pipeline has its own disposable
  database in `tests/http/run.php`.

## 6. Security and audit

- Session cookies are regenerated at login; CSRF tokens are required on every
  POST; login is rate-limited and can require MFA.
- Every state change writes `ActivityLogger::log(action, entity, id,
  description, context)`. Context never carries a password, token or secret.
- File uploads are sniffed by content, size-capped, stored outside the web root
  and served through a database id (`UploadService`, `DocumentService`).
- Sensitive areas are permission-gated and reviewed in
  `docs/security-asvs-review.md`; backups are one authenticated `.zip`
  (`database.sql`, `manifest.json`, `files/…`) and are verified/restored by
  `tests/backup-archive.php` and `tests/http/backup-roundtrip.php`.

## 7. Bilingual, RTL, offline

- `lang/en.php` and `lang/ar.php` define exactly the same keys
  (`tests/i18n-parity.php`).
- Layout sets `dir` from the locale; icons are inline SVG (`icon()`), never an
  icon font or CDN; no view loads a remote asset.
- Tables stack on narrow screens (`n-table-stack`), targets meet the WCAG 2.2
  exceptions recorded in `docs/accessibility-report.md`, and screens are
  rendered at 360/390/768/1024/1366 in the Playwright evidence stored under
  `storage/qa/shots/`.

## 8. Tests

`npm test` runs the service/repository contracts, the authorization and
academic invariants, the design and architecture contracts, the online and
backup contracts, and finally `tests/http/run.php`, which builds a throwaway
database and data path and drives the application over HTTP and headless
Chromium.

Useful focused commands:

```bash
php tests/architecture-contract.php
php tests/access-matrix.php
php tests/route-integrity.php
php tests/i18n-parity.php
php tests/http/run.php
php tests/postgres-workflows.php
```

## 9. Adding a module (the checklist the code enforces)

1. MySQL migration + PostgreSQL twin + manifest entry.
2. Permission rows (`INSERT IGNORE`) in both migration trees, plus role grants.
3. Repository (bound parameters), service (rules, transaction, audit), thin
   controller.
4. Routes with the right middleware; `tests/route-integrity.php` must resolve
   every handler and view.
5. View under `views/layout/start.php`, Arabic and English keys, inline SVG,
   responsive tables, no inline JavaScript.
6. Explicit sidebar entry when the module has a screen.
7. A tracked test that measures the rules, and an HTTP assertion when the
   route is user-facing.

## 10. Measured inventory

<!-- inventory:start -->
| Measure | Value |
| --- | --- |
| Controllers | 106 |
| Repositories | 92 |
| Services | 158 |
| View templates | 282 |
| Test suites | 143 |
| GET routes | 286 |
| POST routes | 454 |
| Registered routes | 740 |
| Sidebar destinations | 74 |
| Roles | 20 |
| Permissions | 137 |
| Permission modules | 41 |
| MySQL migration files | 119 (highest 125; intentional gaps 037, 038, 039, 040, 060, 061, 118, 123) |
| PostgreSQL migration files | 127 (001-125) |
| Base tables | 200 |
| Language keys (per locale) | 7462 |
<!-- inventory:end -->

Last reviewed: 2026-11-28.
