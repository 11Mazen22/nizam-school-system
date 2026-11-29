# Disaster recovery and recovery objectives (REQ-T.3)

**Status:** software, drill and measurement are complete. The **target RPO/RTO
and the off-site destination remain a school decision**; this document does not
invent them. The register row stays `BL` until the school signs the targets
below.

## 1. What "recovery" means here

| Term | Meaning in Nizam |
|---|---|
| **RPO** | The most recent data the school is willing to lose if the server dies. It is set by how often a backup runs, not by how fast a restore is. |
| **RTO** | The wall-clock time from "the database is gone" to "the school is working again" on the recovery host. |

Both are properties of the **school's operating decision plus the deployment**,
not of the PHP code. The code's job is to make a restore possible, verifiable
and measurable; that part is done and exercised below.

## 2. What the system actually does

- **One artifact per backup**: a `.zip` holding `database.sql`, `manifest.json`
  and every uploaded attachment under `files/...`. A plain legacy `.sql` is
  still accepted for restore.
- **Integrity**: the dump carries a SHA-256 checksum inside the manifest. A
  modified dump is refused (`checksum_mismatch` / `invalid_signature`) rather
  than restored.
- **Consistency**: the dump is ordered by foreign-key dependency, so it
  replays into an empty database without disabling constraints by hand.
- **Attachments**: uploaded files are copied into the same container and can be
  recovered through the same path the product uses (`restoreFiles()`).
- **Scheduling**: `POST /backups/scheduled` runs a backup when called with the
  `SCHEDULED_BACKUP_TOKEN` bearer token; an external scheduler (Railway cron,
  a school server task, or a hosted cron) owns the clock.
- **Off-site copy**: when configured, a finished backup can be stored through
  the Supabase storage client (`BackupService::storage()`); otherwise it stays
  in the configured backup directory. **Whether an off-site copy is actually
  configured is a deployment fact, not a code fact** — see §5.
- **Retention**: stored backups can be deleted by the retention maintenance
  path (`deleteStored()`), which is safe to re-run when an object is already
  gone.
- **Restore is explicit**: an administrator must choose a verified file; the
  product validates it before touching the live schema.

## 3. The drill (reproducible)

```powershell
php tests/backup-archive.php
```

The suite creates a probe attachment, produces a real archive, verifies it,
replays it into a **brand-new empty database**, compares every durable table
byte-for-byte, deletes the attachment and recovers it from the archive.

Measured on the development host (final chain, 2026-11-29, MariaDB 10.4,
188 tables; the earlier 184-table run measured 4.05 s / 26.71 s / 13.75 MB, so
host load moves these figures and the target must come from the school, not
from one run):

| Measurement | Result |
|---|---|
| Backup (dump + attachments + zip + checksum) | **7.33 s** |
| Replay into an empty database | **34.88 s** |
| Database size at measurement | **14.11 MB** |
| Durable tables compared | **188** (all matched) |
| Attachment recovered | byte-identical SHA-256 |

These are **measurements, not targets**. They answer "how long does this take
on this hardware at this size", which is the only honest input to an RTO
decision.

## 4. Restore procedure (the runbook)

1. Stop writes: put the application in maintenance (or stop the web process).
2. Take a safety copy of whatever is still on disk, even if it looks broken.
3. Choose the newest **verified** archive. `verify()` runs before restore and
   refuses a modified dump.
4. Restore the database into the target instance, then run
   `restoreFiles()` for the attachments.
5. Run migrations only if the archive is older than the deployed schema.
6. Sign in as an administrator and check: learner count, current academic year,
   last payment receipt, last exam score, and one attachment.
7. Record the actual elapsed time and the backup's timestamp in the incident
   log. That pair is the real RPO/RTO for that incident.

## 5. What the school must decide (blocking the row)

| Decision | Why it is the school's | Safe behaviour until then |
|---|---|---|
| **RPO target** (e.g. 1 h / 24 h) | It sets the backup frequency and therefore the cost and the tolerated loss. | Backups run only when the scheduler calls the endpoint; no target is claimed. |
| **RTO target** (e.g. 1 h / 4 h) | It sets staffing, hosting and whether a warm standby is paid for. | The drill above gives the measured floor; no promise is published. |
| **Off-site destination** | Data-residency and who may hold learner records. | Backups stay on the configured local volume; this is **not** disaster-safe against host loss. |
| **Who may restore** | Restore overwrites learner and money records. | Only `backups.restore` holders can start it; the action is audited. |
| **Retention of backups** | Legal and privacy retention. | No automatic deletion beyond the configured retention maintenance. |

### Recommended choice (for the decision meeting)

- **RPO 1 hour** during school hours, **24 hours** outside them: schedule the
  endpoint hourly on operating days. That is a policy choice the school can
  afford; it is not derived from a law.
- **RTO 4 hours**: the measured replay is under a minute at 14 MB; the real
  cost is detecting the failure, getting the host, and the verification steps.
  Four hours is a staffing promise, not a technical limit.
- **Off-site**: a second, independent object store in the same jurisdiction,
  encrypted at rest, with restore access limited to two named officers. If the
  school will not fund this, record explicitly that host loss is unrecoverable
  and accept that risk in writing.

## 6. What is *not* claimed

- No target RPO/RTO is implemented in code or advertised in the UI.
- No off-site copy is asserted to exist; that depends on the deployment's
  storage configuration.
- The drill proves **restore**, not **failover**. There is no hot standby.
- The Railway deployment is not yet authorized or exercised (REQ-32.18).
