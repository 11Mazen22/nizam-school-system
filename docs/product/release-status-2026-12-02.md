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

## 2. Production (Railway) — live and healthy, not redeployed

| Item | Measured |
|---|---|
| Active deployment | `bca12f69-4626-480b-b82a-9dd21b74ac51`, `SUCCESS`, 2026-11-23 |
| Replicas | 1 running, 0 crashed |
| Failed attempt | `e43aadca`, `FAILED`, not active |
| `/healthz` | 200, body `ok` |
| `/readyz` | 200, body `ready` |
| `/login` | 200 |
| `/setup` | 302 → `/login` (installation complete, wizard locked) |
| Open warning | 1 non-critical environment warning |

Production was **not** redeployed because two cutover gates in the mandate
(§3 rule 16, §6.18) cannot be satisfied from this machine yet:

1. the production database has no reachable path — `railway connect` reports no
   public TCP proxy, and no SSH key is registered with Railway, so the actual
   schema version, migration tracking and data volume are still unknown;
2. therefore no verified production backup and no tested isolated restore
   exist, and applying 1.1.1 migrations would be a change to an unmeasured
   database.

Deploying anyway would run six migrations against a database nobody has backed
up. That is the one line this pass did not cross.

## 3. Offline edition — package verified, clean-host install still open

| Item | Measured |
|---|---|
| Installer | `dist/Hadaba-Al-Ahram-School-Setup-1.1.1.exe` |
| Size | 122,003,334 bytes |
| SHA-256 | `96f725c73f313e7268bafa8bda5ce526e0526486da7662725f515ff891784dba` |
| `.sha256` file | matches the measured hash |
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

- Did not redeploy production.
- Did not run the 1.1.1 installer on a clean host.
- Did not inspect or query the production database.
- Did not create, import or modify any real person, class, guardian or account.
