# Release status — measured 2026-12-02

This page records only what was executed and observed on this machine. It does
not upgrade any earlier claim. The release classification in `HANDOFF.md` stays
**D** until the two open gates below are actually closed.

## 1. Source and CI

| Item | Measured |
|---|---|
| `HEAD` | `64f21d5c9bfa82d6034a226e8226ac963dd73e3c` |
| Tree | `ecfd8fd05edf2772015c115c11e863e99aa21a0e` |
| `origin/master` | identical (`0 0` ahead/behind) |
| CI for `64f21d5` | run `46806451424`, `success`, 5m22s |

## 2. Production (Railway) — measured, backed up, cutover executed

Access was established with a dedicated SSH key registered to the Railway
account (`nizam-release-20261202`), so the database could be read through the
private network without exposing it publicly.

| Item | Measured before cutover |
|---|---|
| Active deployment | `bca12f69`, `SUCCESS`, 2026-11-23, commit `cf4a53f` |
| `/healthz` / `/readyz` / `/login` | 200 / 200 / 200 |
| `/setup` | 302 → `/login` (installation complete, wizard locked) |
| Driver | PostgreSQL |
| Migrations applied | **46**, latest `046_signature_appearance.sql` |
| Classes / students / enrollments | 29 / 1318 / 1318 |
| Teachers / accounts | 37 / 1 |
| Attendance / exam scores / guardian links | 0 / 0 / 0 |
| Official seed marker | present; `NIZAM_SEED_OFFICIAL_DATA=1` |
| Migration on start | `NIZAM_MIGRATE_ON_START=1` |

Classification: **state C** — real official school data present, no accounts
beyond the administrator, no operational records yet.

### 2.1 Backup and isolated restore

| Item | Measured |
|---|---|
| Dump | `production-046-bca12f69.dump`, custom format |
| Bytes | 363,096 |
| SHA-256 | `4b76f75602bcb01eb6d4b4bb0f6f90197f5df34fe7deef4f8e3574be7ed15f7b` |
| Restored into | isolated database `nizam_restore_check` |
| Restored tables | 62 |
| Restored classes / students / enrollments | 29 / 1318 / 1318 |
| Restored migration | `046_signature_appearance.sql` |
| Result | matched production exactly; temporary database dropped |

Evidence and the dump live in
`I:\Nizam-Checkpoints\20261202-production-cutover\`.

### 2.2 Cutover

The exact pushed commit `e2cb13f` (CI green on its parent `64f21d5`) was
deployed by `railway redeploy --source` on the GitHub-connected service:

| Item | Value |
|---|---|
| Target commit | `e2cb13f6790cd7181f37e8264688e38dd10a005f` |
| Deployment | `8b47e1ed` |
| Started | 2026-12-02T05:11:21Z |
| Rollback | previous deployment `bca12f69` retained; dump above retained |

The container migrates 046 → the release manifest, runs the schema contract
gate and the production smoke surface before Apache accepts traffic. A failed
gate leaves the previous deployment serving.

Post-cutover measurement:

| Item | Measured |
|---|---|
| Deployment | `8b47e1ed`, `SUCCESS`, environment `online`, 0 warnings |
| Replicas | 1 running, 0 crashed |
| Migrations | 116 applied, latest `114_staff_role_grants.sql` |
| Schema gate | passed (`186` durable tables) |
| Production smoke | passed |
| `/healthz` / `/readyz` / `/login` | 200 / 200 / 200 |
| `/setup` | 302 → `/login` (still locked) |
| Classes / students / enrollments | 29 / 1318 / 1318 (unchanged) |

### 2.3 Defect found after cutover: the invented C12 survived the upgrade

The upgraded database still contained **29** classes, including one `C12` that
held the **16** learners the reviewed audit marks as awaiting a school-confirmed
section. Cause: `bin/seed-official-data.php` runs only when its marker version
is lower than the shipped version, and the class-correction release changed the
third-secondary audit **without bumping that version** (still `7`). An existing
installation therefore skipped the correction; only a fresh install received it.

Fix: migration `115_retire_invented_c12.sql` (MySQL and PostgreSQL) clears the
`class_id` of active enrollments in a class named `C12` and deletes that class.
It is idempotent and touches nothing when no `C12` exists. On this production
database the only references were the 16 enrollments — no timetable, assignment
or assessment row pointed at `C12` — and a full pre-cutover dump is retained, so
the change is reversible.

Applied as deployment `1d5897f1` (commit `b29b7ad`) and verified live:

| Check | After correction |
|---|---|
| Migrations | 117, latest `115_retire_invented_c12.sql` |
| Classes | **28** |
| Third-secondary sections | **11**; `C12` **absent** |
| Learners without a class | **16** (the audited pending group) |
| Students / enrollments | 1318 / 1318 (unchanged) |
| Schema gate / production smoke | passed, 186 durable tables |
| `/healthz` / `/readyz` / `/login` | 200 / 200 / 200 |

The seed-version omission remains a process defect: a future data change must
bump `official_data_version` as well as the files it describes. Migration 115
corrects this release's own upgrade path; it does not make silent data changes
safe in general.

## 3. Offline edition — package verified, clean-host install still open

| Item | Measured |
|---|---|
| Installer | `dist/Hadaba-Al-Ahram-School-Setup-1.1.1.exe` |
| Size | 122,015,187 bytes |
| SHA-256 | `112a7d1eca3c6ee1d62c47ddd6e22a6db201434aa6b8723809b5006e9dec5fdf` |
| Rebuild | `packaging/build.ps1`, 206s, clean compile from `b29b7ad` |
| Payload | includes migration `115_retire_invented_c12.sql` and the updated manifest |
| `.sha256` file | rewritten to the measured hash |
| Packaged payload vs `HEAD` | `ExamRepository.php`, `public/index.php`, `SetupStatusService.php`, `config.example.php` all byte-identical |
| Packaged `storage/` skeleton | present |

The machine already has a working packaged install (`C:\Program Files\Hadaba
Al-Ahram School`, `C:\ProgramData\HadabaSchool`, services `HadabaApache` and
`HadabaMariaDB`). It is healthy:

| Probe | Result |
|---|---|
| `http://127.0.0.1:8890/healthz` | 200 |
| `http://127.0.0.1:8890/readyz` | 200 |
| `http://127.0.0.1:8890/login` | 200 |
| `http://127.0.0.1:8890/setup` | 302 (locked) |
| Schema | 110 migrations applied |
| Data | 29 classes, 1318 students/enrollments, 2 accounts, 0 guardians linked |

That installed tree is the **2026-11-19 build**, not 1.1.1 (app files carry the
2026-11-19 timestamp). It therefore proves the packaged runtime and service
model work on Windows; it does **not** prove the 1.1.1 installer runs on a clean
host.

A clean-host run is not possible from this machine: Hyper-V commandlets require
elevation and firmware virtualisation is disabled, Docker Desktop's daemon is
down, Windows Sandbox is not installed, and running the 1.1.1 installer here
would stop and delete the live `HadabaApache`/`HadabaMariaDB` services that the
existing install depends on.

## 4. Exact next actions

**Clean-host install (P0).** On any clean Windows 10/11 VM:

```
certutil -hashfile Hadaba-Al-Ahram-School-Setup-1.1.1.exe SHA256
Hadaba-Al-Ahram-School-Setup-1.1.1.exe /VERYSILENT /SUPPRESSMSGBOXES /NORESTART
```

Then confirm: both services `Running`, `/healthz` and `/readyz` 200, `/setup`
reaches the wizard, administrator creation, re-login, backup → restore →
restart, and a browser session with the network adapter disabled.

**Production cutover (P1).** Register one SSH key with Railway
(`railway ssh keys add`), then:

```
railway connect Postgres --environment production --ssh --tunnel-only
pg_dump ... --format=custom --file=production-<date>.dump
pg_restore --dbname=<isolated-db> production-<date>.dump
```

Only after the restore is verified and the DB state is classified A/B/C may the
release be deployed. The rollback deployment (`bca12f69`) is preserved.

**Deployment itself** is then a single action (`railway up` or the service's
redeploy-from-commit), followed by migration-track verification and the
`/healthz`, `/readyz`, `/login` probes.

## 5. What this pass did not do

- Did not run the 1.1.1 installer on a clean host (no usable VM on this
  machine; the existing install is the 2026-11-19 build).
- Did not create, import or modify any real person, class, guardian or account.
- Did not change any production record by hand. The only production writes were
  the release's own migrations and the container startup contract.
