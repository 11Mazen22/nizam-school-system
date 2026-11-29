# Railway deployment architecture

**Status:** artifacts are complete and locally reviewable. No Railway service has
been created or deployed from this working tree, and no production school data
has been sent anywhere. A live release still needs the school's explicit
authorization (REQ-32.18).

## 1. Service shape

| Piece | Choice | Why |
|---|---|---|
| Application | one Docker image (`Dockerfile`) | PHP 8.2 + Apache, the runtime the application is actually written for; no build step is needed at request time |
| Document root | `/var/www/html/public` | the front controller and `.htaccess` already live there |
| Database | Railway PostgreSQL | the schema has a complete PostgreSQL migration tree and manifest (`database/migrations-pg`) |
| Attachments | Railway volume mounted at `/var/www/html/storage` | a container filesystem is replaced on every deploy; without a volume every uploaded document disappears |
| Migrations | applied by `docker/entrypoint.sh` | idempotent; a failed migration stops the container instead of serving a half-built schema |
| Health | `/healthz` (liveness), `/readyz` (schema + database) | Railway restarts on liveness only, so a transient database incident does not create a restart loop |

`railway.json` sets the Dockerfile builder, `/healthz` as the health check, one
replica, and restart on failure.

## 2. Environment variables

Names are listed in `.env.example`; values belong in Railway → Variables (or a
referenced secret store), never in the repository. `config/config.php` is
generated at container start from these variables and removed from the image at
build time.

| Variable | Required | Purpose |
|---|---|---|
| `DB_DRIVER` | yes (`pgsql`) | selects the PostgreSQL migration tree and driver |
| `DB_HOST`, `DB_PORT` | yes | Railway database host and port |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | yes | database credentials |
| `APP_TIMEZONE` | no | defaults to `Africa/Cairo` |
| `MAIL_*` | no | outbound e-mail; disabled by default |
| `SCHEDULED_BACKUP_TOKEN` | recommended | bearer token for the scheduled backup endpoint |
| `TRUST_PROXY_HEADERS` | yes (`1`) | derives the client IP from Railway's edge for login throttling and audit |
| `NIZAM_SKIP_MIGRATIONS` | no | `1` only after a controlled manual migration |

No secret may be written into `.env.example`, `config/config.example.php`, the
Dockerfile, the image, logs or documentation.

## 3. Persistent storage

Create the volume **before** the first production start and mount it at
`/var/www/html/storage`. It holds:

- `storage/uploads` — learner/guardian documents and photographs;
- `storage/logs` — application and PHP error logs;
- `storage/sessions` — session files (a single replica; a future multi-replica
  deployment must move sessions to a shared store);
- `database/backups` — generated backup archives.

Losing this volume means losing attachments even though the database survives.

## 4. Release procedure

1. Build the image and run it against a **staging** PostgreSQL database and a
   disposable volume. Confirm the sign-in page, `/healthz` and `/readyz`.
2. Verify migrations: the container log must end with the migration runner's
   success line and `/readyz` must return `ready` (a schema gap returns
   `schema_pending:N`).
3. Run the production smoke list in §6 against staging.
4. Take a database snapshot and note the volume state before the live release.
5. Set the production variables, deploy, then repeat the smoke list on the live
   origin.
6. Only after the school authorizes the release may real school data be
   imported (REQ-6.5) and staff accounts issued.

### Rollback

- **Application:** redeploy the previous image tag; configuration lives in
  variables, not the image.
- **Database:** migrations are additive on this tree; a code rollback does not
  require a schema rollback. Restore from the pre-release snapshot only if a
  migration itself must be undone.
- **Attachments:** the volume is independent of the image; a rollback does not
  touch it.

## 5. Backup and recovery

- `BackupService` produces one archive containing the database and every
  attachment, verified before use; `storage/backups` is on the persistent
  volume.
- Schedule the existing `/scheduled/*` backup endpoint with
  `SCHEDULED_BACKUP_TOKEN`; keep an independent copy outside Railway (the
  volume and the database must not share a single failure domain).
- RPO/RTO (REQ-T.3) are **not** approved. `docs/disaster-recovery.md` records the
  runbook; the recovery objectives must be measured on the chosen Railway plan
  and approved by the school before they are claimed.

## 6. Production smoke list

1. `/healthz` returns `ok`; `/readyz` returns `ready`.
2. Sign in as an administrator; sign out; confirm the session is gone.
3. Open `/dashboard`, `/students`, `/exams/{id}/sittings`,
   `/attendance/policy`, `/portal/family` (guardian account).
4. Upload one document and confirm it still exists after a redeploy.
5. Create and download one report card (document pipeline).
6. Confirm a signed-out request to a protected route redirects to sign-in and a
   foreign-origin POST is refused (CSRF).
7. Confirm `/storage/...` is not browsable and `config/config.php` is not served.

## 7. Known deployment limitations

- The image has not been built or run in this environment; only the source
  artifacts and the local MySQL/PostgreSQL test paths are verified.
- A single replica is assumed. Multi-replica operation needs shared sessions,
  a shared cache and a deliberate review of scheduled tasks so a job does not
  run on every replica.
- There is no managed object-storage adapter in this release; attachments rely
  on the mounted volume.
- No live Railway deployment, custom domain or TLS certificate has been
  configured. The school's release authorization (REQ-32.18) is still required.
