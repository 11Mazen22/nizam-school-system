# Production cutover package (prepared, not executed)

**Status.** Prepared for authorization. **Nothing in this document has been
executed against production.** Production still serves deployment
`bca12f69-4626-480b-b82a-9dd21b74ac51` (commit `cf4a53f`, image
`sha256:1f4d195c…`, created 2026-11-23) and has not received this release, its
migrations, seeds, accounts or fixtures.

## 1. Identities

| Item | Value |
|---|---|
| Release commit | `e381549dea9726f6d912ff14eec0668a28a99de9` |
| Release CI | GitHub Actions run `46511835105` — success (PHP 8.2, PHP 8.3, PostgreSQL parity, container build) |
| Documentation head | `2fb0ee6` plus this package's commit |
| Staging deployment | `0a9440cc-4d94-4422-8dbd-c311961dd08c`, source `e381549`, image `sha256:2c4e0ae7d5ff0eecdee4834a761079ebab9680fd3078e3ee9d5947e30b01b0d2` |
| Staging origin | `https://nizam-staging-staging.up.railway.app` |
| Production deployment | `bca12f69`, source `cf4a53f` (unchanged) |
| Production origin | the school's live Railway domain |
| Database engine | PostgreSQL on both environments |

Production's migration state has **not** been read: reading it is a production
action and was not authorized. The first cutover step is therefore to read it,
not to assume it.

## 2. Preconditions (all must be true before the window)

- [ ] D-007 written authorization names the environment, data, operator and date.
- [ ] The remaining applicable `BL` decisions are answered or explicitly accepted
      in writing with their risk (at minimum D-004 legal review, D-010 recovery
      targets, D-018 staff scope before real learner data is visible to staff).
- [ ] The production database and `/data` volume have a verified pre-release
      snapshot, stored somewhere independent of the host.
- [ ] The production SMTP values are set (same names as staging §E of the
      institutional package) and a controlled message has been received.
- [ ] The production scheduler target is known and intentionally set; staging's
      separate schedule does not change production's `NIZAM_URL`.
- [ ] The production operator has the previous image (`bca12f69`/`cf4a53f`)
      recorded for rollback and knows how to redeploy it.
- [ ] The school has decided whether the cutover is a maintenance window or a
      rolling change; a single replica is assumed.

## 3. Sequence

1. **Freeze writes.** Put the application in maintenance or stop the web
   process; record the start time.
2. **Snapshot.** Take a database backup through the shipped backup path (or the
   Railway snapshot feature) *and* a copy of the `/data` volume. Verify the ZIP
   checksum and that the attachment count is non-zero.
3. **Read the live schema state.** Run `bin/schema-gate.php` against the
   production database before deploying; record the migration count it reports.
   Do not migrate by hand.
4. **Deploy.** Deploy the exact staging-verified image to production. The
   entrypoint validates variables, migrates under an advisory lock, switches to
   `nizam_app`, runs the schema gate and the production smoke, then starts
   Apache. A failure before Apache leaves the old container serving.
5. **Verify readiness.** `/healthz` 200 and `/readyz` 200 with no
   `schema_pending`; container log shows the expected migration count and
   `Schema contract verified`.
6. **Smoke.** Sign in as an administrator; open the dashboard, students,
   finance, reports, one document export (PDF and XLSX), and the backup list.
   Then run the documented role smoke with real accounts issued *after* the
   release, not synthetic staging accounts.
7. **Unfreeze.** Reopen writes and record the end time; the difference is the
   measured outage for this window.

## 4. Backup and restore evidence

The reproducible drill is `php tests/backup-archive.php`: it creates a probe
attachment, produces a real archive, verifies its SHA-256, replays it into a
**brand-new empty database**, compares every durable table, and recovers the
attachment byte-for-byte. Last measured on the development host (MariaDB 10.4,
188 tables, 14.11 MB): **7.33 s** to produce the archive and **34.88 s** to
replay. An earlier run measured 4.05 s / 26.71 s / 13.75 MB, so these are
measurements at a size, not targets.

**Limits, stated plainly.** This is a restore drill on MySQL, not a failover
drill on Railway production. Railway's PostgreSQL storage and volume
characteristics have not been exercised by a production restore, and no off-site
copy is asserted to exist. The school's accepted RPO/RTO (D-010) is still
required; until then the measured figures are the only input to that decision.

## 5. Rollback

- **Application:** redeploy deployment `bca12f69` (commit `cf4a53f`). Migrations
  on this tree are additive; a code rollback does not need a schema rollback.
- **Database:** only if a migration itself must be undone, restore the
  pre-release snapshot from step 2. That loses every write after the snapshot,
  which is why the window is frozen first.
- **Attachments:** independent of the image; a rollback does not touch
  `/data`. Restore files only from the verified archive.
- **Decision owner:** the named operator, with the school's authorization.

## 6. Monitoring and incident response

Watch `/readyz` (schema/config/DB) and `/healthz` (process liveness), the
container log for migration/schema-gate failures, and the backup list for the
scheduled backup appearing after the first scheduled window. On a failed
readiness check: do not send traffic, capture the log, roll back the image, and
record the incident in the audit log. On data corruption: freeze writes, take a
safety copy first, then restore the newest verified archive.

## 7. Release acceptance criteria

- CI green on the deployed commit; the deployed image digest equals the one
  recorded here.
- `/healthz` and `/readyz` 200 after deployment.
- Schema gate reports the manifest count; no pending migration.
- The post-deployment smoke list passes on the production origin in Arabic and
  English.
- A backup completes and appears in the application; a scheduled call returns
  200 with the production token.
- No synthetic staging identity, fixture or test record exists in production.
- The operator's written release record names the commit, digest, window,
  operator and result.

## 8. What this package does not claim

- Production has not been deployed, migrated, backed up or restored by this
  package.
- Production recovery has not been demonstrated; only the isolated restore drill
  above has.
- No institutional approval has been given or implied.
