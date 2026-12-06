# Deployment record — unified platform to staging and production (2026-12-06)

**Authorization.** The operator (Mazen Mohamed, project owner) granted written
deployment authorization for staging and production in the working session of
2026-12-05/06: "you have my full authorization on production and staging, I
want the whole thing professionally be deployed". Play publication was **not**
authorized and did not happen. No keystore, token or secret was committed.

**Deployed source.** Branch `nizam/unified-platform-20261205`:

| Commit | Content |
|---|---|
| `cefee34` | mobile office/finance workflows, SW sync-cache privacy fix (`nizam-v1.8.1-localdata`), activity labels, acceptance evidence |
| `c45aa8a` | PostgreSQL id-return fixes (device registration, assignment create) + migration 124 (sync status enum) |
| `4a97207` | institutional-map open-route declarations for the 34 `/api/v1` routes; seed-failure log dump |

PR: https://github.com/11Mazen22/nizam-school-system/pull/19

## 1. Pre-deploy production backup

`POST /backups/scheduled` with the institutional `SCHEDULED_BACKUP_TOKEN`
(read from the local Railway variable export, never printed or committed):
**HTTP 200, body `ok`** at ~22:20 UTC 2026-12-05, before any production
deploy. The endpoint runs `BackupService::run('auto', …)` and answers `ok`
only after the archive is written to the production volume.

## 2. Deployments

| Environment | Service | Deployment | Source | Result |
|---|---|---|---|---|
| staging | nizam-staging | `09aa4aae-f626-4957-b0f1-1dda56742988` | `cefee34` (uploaded with `railway up --detach` from the repo root) | SUCCESS; migrations to 123, gate 125 migrations / 71 tables |
| staging | nizam-staging | `a15e14bb-3e9f-4004-9f14-6f5aba35251c` | `c45aa8a` | SUCCESS; migration 124 applied, gate **126 migrations / 71 tables** |
| production | nizam-school-system | `679d99d2-0c1f-47d9-bbc3-1ef3a4ce5430` | `cefee34` | SUCCESS; migrations 121–123 applied to production PostgreSQL for the first time, gate 125/71 |
| production | nizam-school-system | `a3920561-cac8-4b28-98ea-c4c995c4f242` | `c45aa8a` | SUCCESS; migration 124 applied, gate **126 migrations / 71 tables** |
| staging | nizam-staging | `a244be27-ed51-42a2-8636-6a2f3703538d` | `fbce5ac` (merged to master as `5d8aa8f`) | SUCCESS; no pending migrations, gate 126/71, probes green |
| production | nizam-school-system | `6325a71a-4b9d-4f37-a872-fd5b2cbfd59d` | `fbce5ac` (merged to master as `5d8aa8f`) | SUCCESS; schema already current (gate 126/71 on startup), probes green — carries the sync-trigger id fix |

The first production deployment carried two PostgreSQL defects that CI found
(§3); the follow-up deployment `a3920561` fixed them within the same session.
Previous production deployment `e7465283` remains available for rollback;
migrations 121–124 are additive.

## 3. What CI caught that local MySQL runs could not

The branch's first CI run (47577560814) failed three jobs; the fix commit's
run (47579024255) failed two. All were real findings:

1. **`PDO::lastInsertId()` returns 0 on PostgreSQL** —
   `SyncDeviceService` (device registration: the mobile app's entry point)
   and `TeacherAssignmentRepository::create` lost the new row's id on the
   production engine. Both now use `Database::insert()` (`RETURNING id` on
   pgsql). Found by `tests/postgres-parity.php` (`exception: not_found`).
2. **Lifecycle contract** — `sync_operations.status` was VARCHAR(20) on
   MySQL; the contract requires every status/state/stage column to be a
   closed ENUM. Migration 124 converts it to
   `ENUM('pending_review','accepted','rejected','conflicted')`; PostgreSQL
   already enforced the same set with its migration-121 CHECK.
3. **Institutional map governance** — the 34 open `/api/v1` routes (guarded
   by `DeviceAuthMiddleware`, not the session chain) were undeclared.
   Declared with their guard descriptions; `docs/institutional-map.md`
   regenerated.
4. **`official-seed` on PostgreSQL** — the seed step, previously masked by
   the parity failure, returned a rendered 500 page on the classes/pathways/
   subjects import. Local MySQL reproduction passes 56/56, so this is
   PG-specific. The test now dumps the app error log from the throwaway data
   path on failure so the exception is named; resolution recorded below.
5. **Fixture isolation** — `fixture-isolation` found that
   `tests/sync-client-fixtures.php` writes probe rows without a declared
   isolation mechanism. The helper now wraps its setup in try/finally with
   probe-date-scoped cleanup, so a failed setup leaves no stale trace.

> **PG seed finding (resolved).** CI run 3 named the exception via the new log
> dump: `SQLSTATE[23503] … "assessment_schedules_class_id_fkey" — Key
> (class_id)=(18) is not present in table "classes"` from
> `bin/import-school-package.php`. Root cause: the migration-121
> `sync_capture` trigger inserts into `sync_changes` (`seq BIGSERIAL`) on
> every classes/subjects write, so PostgreSQL's `lastval()` — what
> `PDO::lastInsertId()` reads — pointed at the `sync_changes` sequence, not
> the new class id. The same latent corruption existed in the runtime
> repositories that insert into the nine other triggered tables. All were
> converted to `Database::insert()` (`RETURNING id` on pgsql) in the fix
> commit; local MySQL verification: official-seed 56/56, teacher-load-sync
> 52/52, weekly-assessments 77/77, homework 92/92, announcements 62/62,
> exam-sittings 74/74, exam-attempts 37/37, docs-consistency 26/26.

## 4. Probes (run after each deployment)

| Probe | Staging `a15e14bb` | Production `a3920561` |
|---|---|---|
| `/healthz` | `ok` | `ok` |
| `/readyz` | `ready` | `ready` |
| `/login` | 200 | 200 |
| `/api/v1/admissions` (anonymous) | 401 | 401 |
| `/api/v1/recovery-queue` (anonymous) | 401 | 401 |
| `/api/v1/finance` (anonymous) | 401 | 401 |
| `/api/v1/homework/queue` (anonymous) | 401 | 401 |
| `/api/v1/sync/pull` (anonymous) | 401 | 401 |
| `/sw.js` cache version | `nizam-v1.8.1-localdata` | `nizam-v1.8.1-localdata` |
| Startup schema gate | 126 migrations verified | 126 migrations verified |

## 5. Local verification of the fix commit (this host, MySQL)

`lifecycle-contract` **221/221** (was 220+1 FAIL) · `teacher-load-sync`
**52/52** · `architecture-contract` **16/16** · `mobile-api` **69/69** ·
`institutional-map` **20/20** · `official-seed` **56/56**.

## 6. Status at close of session

- CI is **green** on `fbce5ac` (PHP 8.2, PHP 8.3, PostgreSQL parity including
  `official-seed`, container build); PR #19 merged to master as `5d8aa8f`.
- Both environments redeployed from the merged tree: production `6325a71a`
  and staging `a244be27`, each with the startup schema gate at 126/71 and
  the probe suite green.
- Release-mode APK for the physical phone: **built** after two JVM-crashed
  attempts (third succeeded in 653 s). Details in §7.

## 7. Phone artifact

Release build (`flutter build apk --release` with
`--dart-define=NIZAM_API=https://nizam-school-system-production-ce930327.up.railway.app`):

| Property | Value |
|---|---|
| Path | `mobile/build/app/outputs/flutter-apk/app-release.apk` |
| Size | 63,284,709 bytes (60.4 MB) |
| SHA-256 | `94e8df67693e90aebfa5905824ace4d372f525dfab55e154a5c132410af330de` |
| API base baked in | verified inside `libapp.so` (production URL present, emulator default absent) |

The APK is installable on a physical phone (sideload). It is **not** a Play
artifact: it carries the repository's release signing config, and Play
submission remains blocked on the institutional upload keystore and Play
Console account. Physical-device acceptance is user-held and has **not** been
performed; no device verification is claimed here.

## 8. Offline privacy pass — final redeploy (2026-12-06, PR #21)

The offline acceptance suite was re-run against a real signed-in session and
reported **4/5**: after sign-out, one cached entry survived
(`remaining=/notifications/api`). Cause: `/api/` GETs were stored in the
shared dynamic cache by the network-first strategy; when the bell poll's
in-flight response landed after the sign-out cache deletion, the entry was
re-created. Fix (commit `19139db`, PR #21):

- every `/api/` GET is now network-only in `public/sw.js` — those answers are
  per-member JSON with no offline value (the sync engine mirrors real data in
  IndexedDB); the `/scheduled/*` routes are POST-only and never reached the
  cache anyway;
- `CACHE_VERSION` bumped to `nizam-v1.8.2-localdata`, so existing devices
  delete previously stored API entries at activation.

| Check | Result |
|---|---|
| `tests/offline-check.js` (real session, 127.0.0.1:8093) | **5 / 5** — sign-out leaves `before=2 after=0` |
| `tests/pwa-check.js` | **23 / 23** (no regression) |
| `tests/docs-consistency.php` | 26 / 26 |
| CI run 47593754148 (PHP 8.2, PHP 8.3, PostgreSQL parity, container build, Gitar) | all **pass** |

Deployments (uploaded from the verified branch tree):

| Environment | Deployment | Result |
|---|---|---|
| staging | `4732774a-ff47-45eb-b7a6-92e0331799e9` | SUCCESS; gate 126/71 |
| production | `7fa8b23e-e213-4879-9040-984536864e1d` | SUCCESS; gate 126/71, 8 seed files |
| production | `7cf2249d-ff51-4b64-adf1-bdb72d3c7b21` | FAILED — upload timed out mid-transfer; retried as `7fa8b23e`, service stayed on `6325a71a` throughout |

Probes after deploy: `/healthz` ok, `/readyz` ready, `/login` 200, anonymous
`/api/v1/sync/pull`, `/api/v1/recovery-queue`, `/api/v1/finance` 401;
`/manifest.json`, `/offline.html`, `offline-queue.js`, `sync-client.js` 200;
`/sw.js` version `nizam-v1.8.2-localdata` on both environments.

PR #21 is CI-green and awaits the owner's merge click; staging and production
run its tree in the meantime. The earlier deployments (`6325a71a`
production, `2c104519` staging) remain available for rollback.

