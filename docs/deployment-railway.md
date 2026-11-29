# Railway deployment architecture

**Status:** the repository ships exactly one production image,
`packaging-online/Dockerfile`, and `railway.json` names it. That image is the one
`tests/online-readiness.php` and the CI container job build, so the artifact the
platform builds is the artifact the suite verifies. Deployment authorization
(REQ-32.18) and the institutional approvals listed in `docs/decision-package.md`
are still required before real school data may be loaded.

The operational runbook — variables, first run, probes, recovery — is
`packaging-online/README.md`. This page records the architecture and the
platform-level decisions; it deliberately does not repeat the runbook, because
two copies of the same procedure drift.

## 1. Service shape

| Piece | Choice | Why |
|---|---|---|
| Application | one image: `packaging-online/Dockerfile` | digest-pinned PHP 8.3 + Apache (Bookworm). `railway.json` sets `build.dockerfilePath` to this file and nothing else |
| Runtime dependencies | `pdo_pgsql`, GD, ZIP, Intl, mbstring, cURL, OPcache | the PostgreSQL driver, upload re-encoding, XLSX export, formatting, string handling, storage calls and bytecode caching the code actually uses |
| Vendor tree | rebuilt from `composer.lock` in a build stage | the deployed dependencies cannot silently disagree with the reviewed lock file |
| Document root | `/var/www/html/public` | the front controller lives there; Apache is configured in `packaging-online/apache-nizam.conf` |
| Database | Railway PostgreSQL, two roles | `DB_ADMIN_*` migrates; the application runs as `nizam_app` with grants and RLS policies |
| Attachments and state | Railway volume at `/data` (`NIZAM_DATA_PATH`) | the container filesystem is replaced on every deploy; generated config, uploads, logs, sessions and backups must outlive it |
| Migrations | `packaging-online/entrypoint.sh` → `database/migrate-pg.php` | runs under a database advisory lock; then `bin/schema-gate.php` proves the live catalog matches the manifest |
| Health | `/healthz` (liveness), `/readyz` (config + database) | Railway restarts on liveness only, so a transient database incident does not create a restart loop |

`railway.json` also sets one replica, a 120-second health timeout and restart on
failure (5 attempts). A single replica is a real constraint: sessions are files
on the volume, so a second replica would not share them.

## 2. Why there is only one Dockerfile

An earlier draft kept a second, simpler `Dockerfile` at the repository root.
Railway built it once and the build failed on a missing `libpq-dev`, while CI
built `packaging-online/Dockerfile` and passed — so the failing file was the one
nobody tested. The root file and `docker/entrypoint.sh` were deleted; the
runbook image is the only image, and `tests/online-readiness.php` asserts that
`railway.json`, the CI workflow and the filesystem all name the same path.

## 3. Environment variables

Names only; values live in Railway → Variables (or a referenced secret store).
The full table with reference-variable forms is in `packaging-online/README.md`.

- Database: `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` (`nizam_app`),
  `DB_PASSWORD`; admin/migration role in `DB_ADMIN_*`.
- Runtime: `NIZAM_DATA_PATH`, `NIZAM_MIGRATE_ON_START`, `NIZAM_DEBUG`,
  `APP_TIMEZONE`, `TRUST_PROXY_HEADERS`.
- Optional: SMTP (`SMTP_*`, `MAIL_FROM_*`) and `SCHEDULED_BACKUP_TOKEN` for the
  GitHub-scheduled backup call.

No secret may be written into `.env.example`, `config/config.example.php`, the
Dockerfile, the image, logs or documentation.

## 4. Release procedure

The order is fixed by the release mandate: build, staging, then production.

1. Build the image. CI does this on every push (`.github/workflows/ci.yml`,
   job `container`); a local `docker build` must produce the same result.
2. Deploy the exact commit to a **staging** environment with its own PostgreSQL
   service and its own volume. Confirm the sign-in page, `/healthz` and
   `/readyz`, and that the entrypoint's schema gate and production smoke passed.
3. Run the smoke list against staging (Arabic and English, each role, an upload,
   a PDF and an XLSX export, a backup, a restore).
4. Take a database snapshot and note the volume state before the live release.
5. Set the production variables, deploy, repeat the smoke list on the live
   origin.
6. Only after the school authorizes the release may real school data be
   imported (REQ-6.5) and staff accounts issued.

### Rollback

- **Application:** redeploy the previous image tag; configuration lives in
  variables and on the volume, not in the image.
- **Database:** migrations on this tree are additive; a code rollback does not
  require a schema rollback. Restore from the pre-release snapshot only if a
  migration itself must be undone.
- **Attachments:** the volume is independent of the image; a rollback does not
  touch it.

## 5. Health and readiness

`/healthz` answers without touching the database, so an outage does not produce
a restart loop. `/readyz` reports configuration plus a live query and returns
`schema_pending:N` when the tracked migration count disagrees with the manifest;
it is the endpoint to watch during and after a release.

## 6. Known deployment limitations

- A single replica is assumed. Multi-replica operation needs shared sessions, a
  shared cache and a deliberate review of scheduled tasks so a job does not run
  on every replica.
- There is no managed object-storage adapter in this release; attachments rely
  on the mounted volume.
- `railway.json` is Railway's legacy "config as code" file. Railway announced
  that existing files keep working until 2026-12-01 and now prefers
  `.railway/railway.ts`; migrating the build/deploy settings is tracked as
  release follow-up, not as a software defect.
- The school's release authorization (REQ-32.18) and the remaining institutional
  decisions are still required before production data is loaded.
