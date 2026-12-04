# Final checkpoint — 2026-12-03

> **Superseded for deployment/runtime status by
> [`release-2026-12-04.md`](release-2026-12-04.md).** The audit, gate table and
> classifications below are retained as the historical record for `ee00d71`;
> the `/portal` fix was merged as `0bb7e77` and deployed as `bdfb1c9d` on
> 2026-12-04, and the classification remains **B**.

**Classification: B — software complete and production-verified for isolated
single-school deployments; shared multi-school feature disabled by default.**

The evidence for B is the closed verification chain below: the full MySQL
contract/HTTP suite, seven PostgreSQL suites against a real PostgreSQL 16
server, and a live Railway production deployment on PostgreSQL with 120
migrations, the module flag converted to BOOLEAN, the activation table
present, and tenant queries failing closed. A is not claimed because the
clean-host disconnected installer run, real role credentials, SMTP delivery
and the written institutional approvals are still external gates.

Shared multi-school remains behind `NIZAM_MULTI_SCHOOL=1`. The gate is closed
unless the deployment operator opens it, because universal cross-tenant
enforcement across every legacy child-table query is still unproven.

## Source

| Item | Value |
|---|---|
| Branch | `master` |
| Commit | `ee00d71` (merge of PR #12; runtime `02bc895`) |
| Tree | `3a07b0337e7c2dc9ed2093354c3c324137b92a5f` |
| Working tree | Clean except ignored backups and temporary QA files |

## Database and migration state

| Item | Value |
|---|---|
| MySQL/MariaDB development schema | 118 migrations applied; 113 files, highest `117_account_activation.sql` |
| PostgreSQL verification schema | 120 migrations applied (001-118) on disposable PostgreSQL 16.16 |
| PostgreSQL schema gate | 70 required tables, 8 seeds, grading bands present; 190 durable tables live |
| Pre-upgrade production backup | `nizam_backup_20261203_083809_be7a24d3.zip` on the `/data` volume |
| Pre-migration MySQL dump | `database/backups/pre-116-multi-school-20261203-011420.sql` |

### SHA-256

```
602f3be0e794784d5fda9e3a4de5e5368a7c370bdc78ed3a7724fa2f8c6db241  database/migrations/116_multi_school_platform.sql
c0a71ca2d5300842ac5c5a862421cbdf45b1af8e8723d587db06123038be64e5  database/migrations-pg/116_multi_school_platform.sql
e78d80f31d2d51891fc6d9ec78cad7f89f07a40df91586952c8052531dee9747  database/backups/pre-116-multi-school-20261203-011420.sql
a16033656aad9e8dd3a9bd1f81030ae4e06c621d4c0064a94be19bf654150aef  database/backups/pre-116-multi-school-20261203-011420.sql
cc1064d58eb7f9bb204edf2b426424711051f7c6a0b92729aaf833b27896d24a  dist/Hadaba-Al-Ahram-School-Setup-1.1.1.exe
```

The installer was rebuilt from `ee00d71` on 2026-12-03 (116.4 MB). It has not
yet been executed on a clean, disconnected Windows host, which is why A is not
claimed.

## Verification run on this source

The full `npm test` chain exited 0 against a canonical CI-style MySQL/MariaDB
database (`nizam_ci`), followed by the seven PostgreSQL suites against a
disposable PostgreSQL 16.16 server, and then the live production checks.

| Check | Result |
|---|---|
| `npm test` (whole chain) | exit 0 |
| `tests/http/run.php` | **2215 passed, 0 failed, 0 skipped** |
| `tests/schema-parity.php` (PG) | **34 passed, 0 failed** |
| `tests/schema-gate.php` (PG) | **11 passed, 0 failed** |
| `tests/pg-modules-smoke.php` (PG) | **100 passed, 0 failed** |
| `tests/postgres-workflows.php` | **71 passed, 0 failed** |
| `tests/postgres-upgrade.php` | **60 passed, 0 failed** |
| `tests/postgres-parity.php` | **85 passed, 0 failed** |
| `tests/postgres-http.php` | **33 passed, 0 failed** |
| `tests/platform-evolution.php` | PASS |
| `tests/platform-gate.php` | 3 passed |
| `tests/access-matrix.php` | 14 passed; 20 roles, 137 permissions, 41 modules; no platform grant outside `platform_admin` |
| `tests/staff-role-grants.php` | 18 passed |
| `tests/docs-consistency.php` | 26 passed |
| `tests/institutional-map.php` | 19 passed; 96 capabilities, 679 processes, 27 declared-open routes |
| `tests/portal-workspaces.php` | 63 passed |
| `tests/online-readiness.php` | 561 passed |
| `tests/upgrade-safety.php` | 19 passed |
| `tests/mysql-upgrade.php` | 23 passed; fresh install and upgrade from 046 |
| `tests/security-sweep.php` | 23 passed |
| `tests/i18n-parity.php` | 5 passed |
| `tests/route-integrity.php` | 7 passed |
| `tests/module-integrity.php` | PASS |

PostgreSQL evidence was produced by applying the real migration runner and
seed runner to a throwaway database, then running the real provisioning
service and the HTTP suite against it.

## Production verification

| Item | Result |
|---|---|
| Deployment | `01e9b8ab-5721-4fb9-a8b5-4bae95d845d5` SUCCESS, source `ee00d71` |
| CI | run `47049492557` green 4/4 (PHP 8.2, PHP 8.3, PostgreSQL parity, container build) |
| Startup contract | 120 migrations, 70 required tables, 8 seeds, 190 durable tables, official data v7, smoke passed |
| Latest migration | `118_school_module_boolean_flag.sql`; 116, 117 and 118 applied |
| Schema | `school_modules.is_enabled` is BOOLEAN; `account_activation_tokens` exists; `users` has `school_id`, `is_platform_admin`, `activated_at` |
| Activation state | 1 school; 1 active account, 0 pending |
| Modules | 16 of 16 enabled |
| Tenant fail-closed | platform-operator `users.all()` returns 0; school-1 `users.all()` returns 1 |
| Multi-school | `NIZAM_MULTI_SCHOOL` off |
| Endpoints | `/healthz` 200, `/readyz` 200, `/login` 200, `/activate` 200, `/recover` 200, `/setup` 302 → `/login`, `/` 302 → `/login` |

The pre-upgrade backup `nizam_backup_20261203_083809_be7a24d3.zip` was taken on
the `/data` volume before the deploy. Existing accounts stayed active because
`users.activated_at` defaults to `CURRENT_TIMESTAMP`; provisioning writes
`NULL` explicitly for a new pending account.

## Fixed in this checkpoint

- PostgreSQL migration 116 failed on `installed_modules.is_enabled` being
  boolean while `school_modules.is_enabled` is smallint; the flag is now
  BOOLEAN on PostgreSQL and the provisioning seed is driver-aware.
- PostgreSQL fresh seeds failed on `subjects` conflict target after school
  scoping, and the `schools` IDENTITY sequence collided with the explicitly
  inserted school 1.
- Fresh MySQL and PostgreSQL installs granted `platform.*` to school
  administrators and owners through the blanket administrator grant and the
  owner `%.view` template. Both are now excluded, and `RoleService` also
  rejects platform grants for school roles.
- `PlatformService` inserted an integer into PostgreSQL's boolean
  `must_change_password`.
- Shared multi-school is now behind a tested deployment gate, and
  `bin/production-status.php` reports school populations, platform operators
  and platform-grant leaks read-only.
- School-only account lifecycle: accounts are provisioned with
  `activated_at NULL`, redeem a single-use activation code at `/activate`, and
  choose their own password. Administrators never see or choose a password.
  Recovery uses one-time codes, printed Recovery Cards and school-assisted
  verification; no SMTP step is required.
- Passwords are centralised in `PasswordHasher` (Argon2id with bcrypt
  fallback, rehash on login, constant-work dummy verification), and recovery
  codes store only a SHA-256 lookup digest plus `password_hash()`.
- Tenant list queries fail closed when no school is selected, and legacy
  portal identity resolves via `COALESCE(u.school_id, 1)` while excluding
  platform operators. Institutional map, access matrix and role guides were
  regenerated from the merged tree.

## Outstanding external gates

1. Run `dist/Hadaba-Al-Ahram-School-Setup-1.1.1.exe` on a clean Windows host
   with the network disconnected. It has been rebuilt from `ee00d71`, but no
   usable VM is available here; running it on the live host would disturb the
   installed `HadabaApache` and `HadabaMariaDB`.
2. Exercise an authenticated production page with an authorised real student,
   teacher, guardian or administrator credential. Synthetic production
   accounts are forbidden, so proxy evidence is used instead: the PostgreSQL
   HTTP suite (33/33) and live read-only repository/query checks.
3. Supply SMTP credentials and verify delivery on Railway. Password recovery
   does not depend on email, but notification and invitation delivery remain
   unproven.
4. Supply the institutional inputs: guardian identities, staff employment
   records, legal/privacy approvals and RPO/RTO targets.
5. Do not set `NIZAM_MULTI_SCHOOL=1` on Railway until the cross-tenant query
   audit proves universal enforcement; the feature stays disabled.
6. Physical iOS/Android device testing and institutional account acceptance
   remain outstanding.

## Post-checkpoint audit addendum — 2026-12-03

This addendum records the final requirement-to-evidence audit performed after
`ee00d71` was deployed. **Nothing in this section is deployed**: production
still runs `ee00d71` until the fix below is reviewed and deployment is
authorized.

### Defect found and fixed: `/portal` was reachable without signing in

Live probe of production returned `200` for an anonymous `GET /portal`, and the
body was the authenticated application shell with the page title
"Workspaces — Hadaba Al-Ahram Secondary School". No personal data was exposed —
the hub renders a card only when the session holds the card's permission, and an
anonymous session holds none — but an authenticated-only route was reachable
without authentication, which is a broken access-control boundary.

Root cause: the route carried `$session`, `$csrf` and `$yearContext` but no
`RoleGuardMiddleware::requiresAuth()`. `tests/institutional-map.php` had declared
it "open by design" and relied on an in-controller `$_SESSION['user_id']` read
that the layout never enforced.

Fix:

- `public/index.php` now guards `/portal` with
  `RoleGuardMiddleware::requiresAuth()`.
- `/portal` is removed from the declared open routes and from `docs/institutional-map.md`
  (regenerated: 26 declared-open routes, 31 authenticated routes with no narrower
  permission).
- `tests/http/run.php` asserts that anonymous `GET /portal` is a `302` to
  `/login`.

### Classification of the remaining 26 declared-open routes

| Route group | Classification | Evidence |
|---|---|---|
| `/setup`, `/setup/{database,schema,school,year,admin,complete}` | intentionally pre-installation | `SetupGateMiddleware`; each POST re-checks `SetupStatusService::currentStep()` and redirects on an installed school. Live `/setup` → `302 /login`. |
| `/setup/recover-admin` | protected by a separate mechanism | On an installed school it renders only the one-time-token form; with an empty `users` table it renders the create-first-admin form. |
| `/setup/recover-admin/reset` | protected by a separate mechanism | POST only; requires a short-lived one-time token issued by `bin/recover-admin.php` from a server shell. |
| `/login`, `/login/mfa`, `/login/mfa/cancel` | intentionally public | Authentication entry point; `/login/mfa` requires a pending MFA session, caps a pending session at five attempts and records each failure in the account throttle. |
| `/activate`, `/activate/password`, `/activate/cancel` | protected by a separate mechanism | Single-use, expiring activation code bound to the account; attempt counter, IP throttle, `no-store`; the holder chooses the password. |
| `/recover`, `/recover/username`, `/recover/reset` | protected by a separate mechanism | Printed Recovery Card key; rate-limited; `no-store`. |
| `/recovery-console/api` | protected by a separate mechanism | Shared-secret token guard; live `POST` without a token → `401`. |
| `/backups/scheduled`, `/scheduled/{birthdays,executive-reminders,year-rollover,cleanup,test-notification}` | protected by a separate mechanism | `ScheduledTokenGuard`; every live `POST` without a bearer token → `401`. |
| `/logo` | intentionally public | School logo only; no personal data. |

No other authorization defect was found: the route inventory derives the open
set mechanically from the router, so the 26 above are the complete set.

### 192 base tables vs 190 durable tables — reconciled, not altered

A live read-only query on deployment `01e9b8ab-5721-4fb9-a8b5-4bae95d845d5`
returned:

```
information_schema base tables (public) : 192
pg_tables (public)                     : 192
BackupService::orderedTables           : 190
excluded from durable                  : admin_recovery_tokens, migrations
```

`BackupService::orderedTables()` deliberately omits exactly two tables:
`migrations` (schema bookkeeping, never user data) and `admin_recovery_tokens`
(short-lived credentials that must never be resurrected by restoring an old
backup). `192 − 2 = 190`. Neither published figure was changed.

### Active-member deletion protection

- No application code issues `DELETE FROM` against `users`, `students`,
  `teachers` or `guardians`; `tests/history-preservation.php` asserts this and
  passed 21/21.
- `UserService::archive()` sets `is_active = 0`; it never deletes, and it refuses
  to remove the last active administrator. `StudentService::archive()` moves the
  record to the `archived` state and closes the enrollment; `restore()` reverses
  it.
- There is no bulk-delete route or bulk-delete service. The only full-table
  `DELETE` is `RestoreService` replaying an explicitly selected backup, and the
  only retention deletes are the transient `notifications`, `login_attempts` and
  `request_replays` tables.
- No crafted `POST /users/{id}` can change `is_active`: `UserService::update()`
  only changes username, name, role and email.

### Recovery-path audit

| Path | Mechanism | Exhaustion / abuse control |
|---|---|---|
| `/activate`, `/activate/password`, `/activate/cancel` | Single-use, expiring activation code issued to a `users.manage` holder and handed over offline; the holder chooses the password | One active code per account+purpose, attempt counter, IP throttle, `no-store`; redemption raises `session_epoch` so other sessions end |
| `/recover`, `/recover/username`, `/recover/reset` | Printed Recovery Card key; "show username" does not consume it, "set password" consumes it and returns a replacement card | Rate-limited, `no-store`; only a SHA-256 lookup digest plus `password_hash()` are stored |
| `/setup/recover-admin`, `/setup/recover-admin/reset` | A short-lived one-time token issued from the server shell by `bin/recover-admin.php`; the web page can consume a token but never issue one | 60-minute TTL, one slot, atomic password update + unlock + token consumption; on an installed school the create-first-admin POST is refused |
| `/login/mfa` recovery codes | TOTP first, then one of eight single-use recovery codes | Each code is marked `used_at` atomically before success; a pending MFA session is capped at five attempts and every failure is recorded in the account/IP throttle; re-enrolment generates a fresh set only after a valid TOTP code |

No recovery path requires SMTP. **Documented gap (institutional, not a code
defect):** there is no self-service "recovery request" queue with a second,
independent approver. The school-assisted path is a direct issue by an account
holding `users.manage`, recorded in the activity log. Whether a second approver
is required, and how a guardian or learner proves identity before the school
issues a code, are policy decisions that belong to the unsigned recovery policy
(gate 4); the code does not invent them. There is no separate guardian-initiated
recovery channel.

### Verification after the fix

| Check | Result |
|---|---|
| `tests/institutional-map.php` | 17 passed, 0 failed; 26 declared-open routes |
| `tests/http/run.php` | **2217 passed, 0 failed, 0 skipped** |
| `tests/postgres-http.php` | 33 passed, 0 failed |
| `tests/postgres-parity.php` | 85 passed, 0 failed |
| `tests/account-recovery.php` | PASS |
| `tests/recovery-center.php` | PASS |
| `tests/security-sweep.php` | 23 passed |
| `tests/access-governance.php` | 56 passed |
| `tests/privacy-controls.php` | 30 passed |
| `tests/lifecycle-contract.php` | 221 passed |
| `tests/history-preservation.php` | 21 passed |
| `tests/route-integrity.php` / `tests/scheduled-auth.php` | PASS |

### Classification after this audit

**Still B.** The fix removes a software access-control defect; it does not
satisfy any of the five external gates (clean-host disconnected installer, real
role credentials, SMTP delivery, written institutional approvals, proven
multi-school isolation), so A is still not claimed.
