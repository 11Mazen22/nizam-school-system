# Runtime verification runbook

This is the current runtime check for an existing Nizam installation. It
replaces the original Phase 3 setup instructions; the commands and expected
counts below match the current tree.

All commands assume PowerShell from the project root. If `php`/`mysql` are not
on `PATH`, use XAMPP's full paths (for example
`C:\xampp\php\php.exe`).

## 0. Confirm the environment and take a backup

```powershell
php --version
mysql --version
C:\xampp\mysql\bin\mysqldump.exe -u root nizam > database\backups\pre-verification.sql
```

**Stop if the backup file is empty.** Never run a schema change against a
database that holds real school data without a current backup. (In the running
application, the same safeguard is Settings → Backup or `/backups`, which
writes a checksummed snapshot.)

## 1. Confirm the connection and the active year

```powershell
mysql -u root nizam -e "SELECT id, name, is_active FROM academic_years ORDER BY id;"
```

Exactly one academic year should be active. `config/config.php` must point at
this installation's database.

## 2. Check and apply migrations

```powershell
php database/migrate.php --status
php database/migrate.php
```

The MySQL chain is **55 migrations (001–059)**; the intentional gap 037–040 is
not a missing file. PostgreSQL deployments use:

```powershell
php database/migrate-pg.php --status
php database/migrate-pg.php
```

The PostgreSQL chain is **61 migrations (001–061)**, and
`database/migrations-pg/manifest.json` is the deployment contract. A re-run
must report nothing pending; migrations are forward-only and are never edited
after they have been applied.

## 3. Official school package (only on an empty installation)

```powershell
php bin/seed-official-data.php
```

This creates/activates the 2026/2027 year, imports the 1 318 students, 29
classes, subjects, 45 assessment rows and 17 timetables, writes
`storage/official-data-seed.json`, and is a no-op on a seeded installation.
Do not run it against a school database that already has different data.

## 4. Full automated verification

```powershell
npm test
```

Expected on this tree:

- service suites green, including 76 weekly-assessment, 92 homework, 62
  rubrics, 68 projects, 60 calendar, 49 finance, 50 Baccalaureate readiness,
  25 academic rules, 29 role governance, 101 Executive Office assertions;
- `i18n-parity` 5 checks (3 698 keys per locale);
- `route-integrity` 6 checks (391 handlers, 146 views);
- `HTTP pipeline: 1524 passed, 0 failed, 0 skipped`;
- full chain exit 0.

The HTTP suite creates its own disposable `nizam_http_test_<suffix>` database
and keeps it for inspection. It never writes to `nizam`.

## 5. PostgreSQL parity (when PostgreSQL is the target)

Start a disposable PostgreSQL server, then:

```powershell
$env:NIZAM_PG_PORT='55432'
php tests/postgres-parity.php      # 60
php tests/postgres-upgrade.php     # 59
php tests/postgres-workflows.php   # 71
php tests/pg-modules-smoke.php     # 96
```

Each suite creates and drops its own database. Never point these at the school
database.

## 6. Runtime readiness

```powershell
curl http://127.0.0.1/healthz
curl http://127.0.0.1/readyz
```

`/healthz` proves the process is alive. `/readyz` also checks the database and
returns HTTP 503 with `schema_pending:N` while a migration is missing.

## 7. What to send back if anything fails

Paste the full failing command output, not a summary. A failure is fixed at its
cause; do not edit a migration that has already been applied and do not weaken
a test to make the chain pass. Rollback is restoring the backup from step 0.
