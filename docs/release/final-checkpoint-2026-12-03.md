# Final checkpoint — 2026-12-03

**Classification: B — fully operational for isolated school deployments, shared multi-school feature disabled by default.**

Shared multi-school remains behind `NIZAM_MULTI_SCHOOL=1`. The gate is closed
unless the deployment operator opens it, because universal cross-tenant
enforcement across every legacy child-table query is still unproven.

## Source

| Item | Value |
|---|---|
| Branch | `master` |
| Commit | `b48a14da1c1b9073219ce8197c16be7a67944e43` |
| Tree | `a8820e7c0d5f5f5e667a3d9179e42fb104fc1f19` |
| Working tree | Clean except ignored backups and temporary QA files |

## Database and migration state

| Item | Value |
|---|---|
| MySQL/MariaDB development schema | 118 migrations applied, latest `116_multi_school_platform.sql` |
| PostgreSQL verification schema | 118 migrations applied on disposable PostgreSQL 18.6 |
| PostgreSQL schema gate | 69 required tables, 8 seeds, grading bands present |
| Pre-migration dump | `database/backups/pre-116-multi-school-20261203-011420.sql` |

### SHA-256

```
602f3be0e794784d5fda9e3a4de5e5368a7c370bdc78ed3a7724fa2f8c6db241  database/migrations/116_multi_school_platform.sql
c0a71ca2d5300842ac5c5a862421cbdf45b1af8e8723d587db06123038be64e5  database/migrations-pg/116_multi_school_platform.sql
e78d80f31d2d51891fc6d9ec78cad7f89f07a40df91586952c8052531dee9747  database/backups/pre-116-multi-school-20261203-011420.sql
a16033656aad9e8dd3a9bd1f81030ae4e06c621d4c0064a94be19bf654150aef  dist/Hadaba-Al-Ahram-School-Setup-1.1.1.exe
```

The installer above predates this commit and must be rebuilt before offline
distribution.

## Verification run on this source

| Check | Result |
|---|---|
| `tests/postgres-parity.php` | **82 passed, 0 failed** — migrations, seeds, RLS, provisioning, duplicate refusal, suspension |
| `tests/http/run.php` | **2190 passed, 0 failed, 0 skipped** on a disposable MySQL database |
| `tests/platform-evolution.php` | PASS |
| `tests/platform-gate.php` | 3 passed |
| `tests/access-matrix.php` | 14 passed; 20 roles, 137 permissions, 41 modules; no platform grant outside `platform_admin` |
| `tests/staff-role-grants.php` | 18 passed |
| `tests/docs-consistency.php` | 26 passed |
| `tests/portal-workspaces.php` | PASS |
| `tests/online-readiness.php` | 561 passed |
| `tests/upgrade-safety.php` | 19 passed |
| `tests/mysql-upgrade.php` | PASS (fresh install and upgrade from 046) |
| `tests/security-sweep.php` | 23 passed |
| `tests/i18n-parity.php` | 5 passed |
| `tests/route-integrity.php` | PASS |
| `tests/module-integrity.php` | PASS |

PostgreSQL evidence was produced by applying the real migration runner and
seed runner to a throwaway database, then running the real provisioning
service. It is local execution evidence, not Railway runtime evidence.

## Fixed in this checkpoint

- PostgreSQL migration 116 failed on `installed_modules.is_enabled` being
  boolean while `school_modules.is_enabled` is smallint.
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

## Outstanding external gates

1. Railway production was not deployed or inspected: no Railway token or
   production database credentials are available in this environment.
2. Run `php bin/production-status.php` against the Railway service, take a
   full PostgreSQL backup, verify restoration in isolation, then deploy the
   exact commit above.
3. Do not set `NIZAM_MULTI_SCHOOL=1` on Railway until the cross-tenant query
   audit is complete for that deployment.
4. The offline installer must be rebuilt from this commit and tested on a clean
   Windows/XAMPP machine, including disconnected operation.
5. Physical iOS/Android device testing and institutional account acceptance
   remain outstanding.
