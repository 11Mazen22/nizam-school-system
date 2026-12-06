# Railway export — 2026-12-05

Full export of both Railway environments, taken read-only with the Railway CLI
5.57.7 plus the `postgres:18-alpine` client over `railway connect --tunnel-only`.

**Nothing in the cloud was created, changed or deleted.** The only cloud side
effects were two temporary `pg_basebackup` replication slots, removed by the tool
itself, and two short-lived files under `/tmp` inside each app container, deleted
after download. No secret value is recorded in this file or in the repository; the
bundle lives outside the checkout.

## Bundle location

`C:\Users\mazen\Nizam-Railway-Export\2026-12-05\` — 45 artifacts,
**20,784,517 bytes**. `manifest/manifest.json` and `manifest/artifact-hashes.json`
carry a SHA-256 and byte size for every artifact; `manifest/MANIFEST.md` explains
each item and the restore commands.

| Requested item | Artifact | Result |
|---|---|---|
| Production PostgreSQL | `production/production-2026-12-05.dump` (`-Fc`), `.sql`, `-schema.sql`, `basebackup/` | 194 base tables, 122 migration rows, restores clean |
| Staging PostgreSQL | `staging/staging-2026-12-05.dump` (`.sql`, `-schema.sql`), `basebackup/` | 198 base tables, 125 migration rows, restores clean |
| Uploaded files and attachments | `volumes/*-data-2026-12-05.tar.gz` → `data/storage/uploads` | production **empty** (0 files); staging 4 test evidence files |
| Persistent application data | same archives: `data/database/backups`, `data/storage/logs`, `official-data-seed.json`, `data/config` | production 23 backup archives (2026-11-16 → 2026-12-04), staging 10 |
| Environment variables and secrets | `secrets/{production,staging}-{app,postgres}-variables.json` | 33 variables per service, values confined to the bundle |
| Deployment configuration | `config/railway.json`, `config/services-*.json`, `config/deployments-*.json`, `config/service-instances-*.json` | `errors: none` on both GraphQL reads |
| Migration records | `{production,staging}/migrations-*.csv` plus `server-version-*.txt` | 122 / 125 rows with `applied_at` |
| Domain and service configuration | `config/domains-*-app.json`, `config/volumes-*.json`, `config/project-list.json` | 1 domain per environment, 3 volumes per environment |

## Restore verification (evidence, not assumption)

Both custom dumps were restored into a throwaway `postgres:18-alpine` container
with `nizam_app` pre-created:

| Check | Production dump | Staging dump |
|---|---|---|
| `pg_restore` exit | 0, stderr empty | 0, stderr empty |
| Base tables | 194 | 198 |
| students / teachers | 1318 / 37 | 10 / 2 |
| `student_enrollments` | 1318 | 10 |
| `migrations` rows | 122 | 125 |
| RLS policies | 193 | — |
| `sync_changes` | — | 153 |

The container was removed after the run. Each volume archive was hashed inside the
container before download and re-hashed locally: the values match, so the transfer
was byte-exact.

## Findings this export produced

1. **No uploaded files exist in production.** `/data/storage/uploads` is empty and
   `admissions_documents`, `project_attachments`, `homework_attachments` and
   `executive_documents` all hold 0 rows. The attachment export is therefore
   complete rather than partial. The only attachment rows anywhere are the staging
   acceptance fixtures.
2. **Production is one release behind staging.** Production ends at
   `120_account_recovery_codes.sql` (194 tables, no sync tables); staging has
   121/122/123 applied (198 tables). Consistent with the staging-only status of the
   unified offline platform.
3. **`SCHEDULED_BACKUP_TOKEN` is now held locally** (it appears in
   `secrets/production-app-variables.json`). Every earlier release record states it
   was unavailable, which made the pre-deploy production backup dependent on a shell
   on the server. That blocker is gone; `POST /backups/scheduled` can be verified
   before the next production deployment.
4. **A second project is awaiting purge:** `nizam-release-acac807`
   (`f3b3d629-2fd3-4a8b-85cc-06fac45285bc`), `deletedAt`
   `2026-12-06T15:43:57Z`. Its instance configuration is inside `config/`. Nothing
   else in it is recoverable after that timestamp; it holds no institutional data
   (the production database is in `feisty-upliftment`).
5. **Live session files were excluded on purpose:** 32 production and 44 staging
   PHP session files under `/data/storage/sessions` are active credentials. They are
   absent from both archives and their names are redacted in
   `volumes/*-data-manifest.tsv`. Restoring them would let a bundle holder
   impersonate a signed-in user.

## Handling

`secrets/`, both volume archives (`data/config/config.php` holds the live database
credentials) and the two `basebackup/` trees (`pg_global/pg_authid` holds role
password hashes) are confidential material. Store the bundle encrypted, do not
attach it to an issue or a chat, and do not copy it into the repository.
