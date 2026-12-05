# Release record — unified offline platform (2026-12-05, staging)

**Status: deployed and verified on staging only. Production is unchanged.**
The branch `nizam/unified-platform-20261205` (head `934960e`) is local; it has
not been pushed, opened as a PR, merged, or deployed to production. The
25-item handover is `docs/release/handover-2026-12-05-unified.md`.

## What this branch adds

| Area | Commits |
|---|---|
| School-local edge gateway (same-codebase replica, cloud-judged relay) | `007e6f3` |
| Versioned mobile API (workspaces, notifications, security, activation) | `2da0178` |
| Linear duplicate-person grouping (identifier buckets, parity-proven) | `31500e0` |
| Installable PWA local data + deterministic acceptance harness | `90ea8ab`, plus earlier PWA commits |
| Native Flutter Android app (47 tests, debug APK) | `5936d52` |
| Railway upload exclusions | `af32c4f` |
| Schema contract for the sync tables (this cut) | `b66b39b`, `934960e` |

## Deployment chain

| Attempt | Result | Note |
|---|---|---|
| `205f0ec2-1952-4c4b-81d8-63700132aab4` | **FAILED** | The startup schema gate refused the database: `unlisted applied migration(s): 121_sync_engine.sql, 122_gateway_bridge.sql`. The manifest stopped at 120. |
| `6eb366ae-f06f-450f-9350-6d46f4536d83` | **SUCCESS**, 2026-12-05 09:36:26 +02:00 | Source `b66b39b`, `railway up --detach -s nizam-staging -e staging` |

The failed attempt is a real finding, not noise: the gate refused a database
whose recorded migrations were not in the release contract. Fixing it exposed a
second gap the gate then named — migration 122 created `sync_gateway_state`
without row-level security, policy or runtime grants. Migration
**`123_sync_gateway_state_rls.sql`** (PostgreSQL-only, documented in
`tests/schema-parity.php`) adds that contract, and the manifest now lists 121,
122, 123 and their four tables.

## Staging startup log (deployment 6eb366ae)

```
124 already applied, 1 attempted this run.
Applying 123_sync_gateway_state_rls.sql ... OK
All pending migrations applied successfully.
Schema contract verified: 125 migrations, 71 required tables, 8 seed files, standard grading bands present.
```

## Live probes (unauthenticated)

| Probe | Result |
|---|---|
| `GET /healthz` | 200 `ok` |
| `GET /readyz` | 200 |
| `GET /login` | 200 |
| `GET /manifest.json` | 200 |
| `GET /sw.js` | 200 |
| `GET /offline.html` | 200 |
| `POST /api/v1/auth/login` with `{}` | 401 (generic `invalid`) |
| `GET /api/v1/me` anonymous | 401 |
| `GET /api/v1/sync/pull?since=0` anonymous | 401 |
| `POST /api/v1/sync/push {"operations":[]}` anonymous | 401 |

Staging URL: `https://nizam-staging-staging.up.railway.app`.

## Acceptance suites run in this tree (this cut)

| Suite | Result |
|---|---|
| `tests/http/run.php` | 2243 passed, 0 failed, 0 skipped |
| `tests/schema-gate.php` | 11/11 |
| `tests/schema-parity.php` | 36/36 |
| `tests/gateway-bridge.php` | 28/28 |
| `tests/backup-archive.php` | 26/26 |
| `tests/security-sweep.php` | 23/23 |
| `tests/performance-trend.php` | 29/29 |
| `tests/pwa-check.js` | 23/23 |
| `tests/offline-check.js` | 5/5 |
| `tests/sync-client-check.js` | 26/26 |
| `mobile/` `flutter test` | 47/47 + 2 live-server contract tests |

## Production

Not touched. Production remains at the 2026-12-04 recovery/identity releases
(latest deployment `e7465283-4116-4cec-8498-27651d1953a6`, migrations 122 /
71 required tables). A production deploy of this branch requires the verified
pre-deploy backup (`POST /backups/scheduled` with `SCHEDULED_BACKUP_TOKEN`,
which is not available on this machine) and the written authorization the
cutover package requires; both are institutional.
