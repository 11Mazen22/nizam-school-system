# Release — recovery request queue (2026-12-04, second cut)

**Classification: B — unchanged.** The software gap identified by the audit is
closed and the resulting release is live on production. Classification stays B
because the five external gates (clean disconnected Windows install, real-role
credentials, SMTP delivery, signed institutional approvals, multi-school
isolation) are institutional, not software, and none of them closed today.

This record supersedes the runtime status in `release-2026-12-04.md` and the
"not yet deployed" box in `HANDOFF.md`. Both are kept as history.

## What shipped

| Item | Value |
|---|---|
| Release vehicle | PR #15, `release/recovery-queue-20261204` |
| Feature commit | `8f47b66` (cherry-pick of `fec9575` onto `origin/master`) |
| Visual fixes | `5a5ef6d` (RTL overflow on the public form, reference colour) |
| Generated docs | `e35e70d` (`docs/role-guides.md` regenerated with the new sidebar entry) |
| Merge commit | `32261da` (into `master`) |
| CI on the PR head | run `47273333864`, **success 4/4** — PHP 8.2, PHP 8.3, PostgreSQL parity, production container build |
| Earlier CI run | `47272611142`, failed on `docs/role-guides.md matches the live roles exactly` — the generated guide had not been regenerated after the sidebar entry was added; fixed in `e35e70d`, no product change |

## Production deployment

| Item | Value |
|---|---|
| Deployment | **`7a09125b-a8bc-4a6c-bdbe-86200aa2e81f`** — `SUCCESS`, created 2026-12-04T05:33:58Z |
| Previous deployment | `bdfb1c9d-e8c5-4873-ba79-63b607066678` (`0bb7e77`) — retained for rollback |
| Source | repository root at merged `master` (`32261da`), `railway up --detach` |
| Pre-deploy backup | `POST /backups/scheduled` with the production `SCHEDULED_BACKUP_TOKEN` returned `200 ok` before the upload; the backup is written to the mounted volume and verified by `BackupService` |

Startup log on the new deployment:

- `Nizam Postgres migration runner` → `Applying 119_account_recovery_requests.sql ... OK`
- `All pending migrations applied successfully.`
- `Schema contract verified: 121 migrations, 70 required tables, 8 seed files, standard grading bands present.`
- `Official data version 7 was already seeded.`
- `Production PostgreSQL smoke checks passed (191 durable tables).`

Migration 119 was attempted once and applied once; no historical migration was
re-run, reordered or duplicated. The migration is additive only: it creates
`account_recovery_requests` and its indexes, and touches no existing row.

### Live probes after cutover

| Probe | Result |
|---|---|
| `GET /healthz` | 200 |
| `GET /readyz` | 200 |
| `GET /login` | 200 |
| `GET /activate` | 200 |
| `GET /recover` | 200 |
| `GET /recover/request` | **200** (new public form) |
| `GET /recovery-queue` anonymous | **302 → `/login`** (new restricted queue) |
| `GET /portal` anonymous | 302 → `/login` (guard held) |

## Staging first

| Item | Value |
|---|---|
| Deployment | `49534096-d37a-49f7-bebe-ed80bc7c1db6` — `SUCCESS` |
| Migration | `120 already applied, 1 attempted this run.` → `Applying 119_account_recovery_requests.sql ... OK` |
| Schema contract | 121 migrations, 70 required tables, 8 seeds |
| Durable tables | 191 |
| Probes | all eight endpoints identical to production, including `/recover/request` 200 and `/recovery-queue` 302 → `/login` |

Production was only uploaded after staging reported success and answered the
new routes.

## Browser acceptance of the new interfaces

Playwright drove the real application (disposable MySQL database, official
roster, server on `127.0.0.1:8090`) through the complete journey:

filed request `RCV-5JSCHQ` → unknown-identifier request with the same
confirmation and no disclosure → queue entry → identity verification recorded →
self-approval refused with the second-officer message → approval by a second
officer issuing `NZR-…` → holder redeems the code and chooses a password →
recovered account signs in → staff account denied the queue (403) → queue shows
the completed request.

Evidence: 42 screenshots at 1440 / 1024 / 390 px in Arabic RTL and English LTR
under `screenshots/final-2026-12-04/`, plus an automated overflow check on all
inspected pages.

Two defects were found by that review and fixed before release:

1. `/recover/request` reported `scrollWidth` ≈ 11,439 px in Arabic. The
   off-canvas honeypot used `left: -9999px`, which widens an RTL document.
   Replaced with a clipped visually-hidden pattern; the page now measures
   1440/1440 in both directions.
2. Request references and issued codes rendered in Bootstrap's pink `<code>`
   colour; both now use `var(--n-ink)`. The duplicate school subtitle on the
   form also became `auth.login.system_subtitle`.

## Offline installer

`dist/Hadaba-Al-Ahram-School-Setup-1.1.2.exe` was rebuilt from merged `master`
(`32261da`) with `packaging/build.ps1`. Version bumped to 1.1.2 so the school can
tell this build from the `0bb7e77` 1.1.1 package. Measurements are recorded in
`docs/release/offline-1.1.2.md`.

The previous package is preserved as
`dist/Hadaba-Al-Ahram-School-Setup-1.1.1-SUPERSEDED-DO-NOT-DISTRIBUTE-0bb7e77.exe`
(121,928,528 bytes).

## Not changed

No unrelated production change. No account was provisioned, no guardian, class,
grade or employment record was written, no fixture token reached production, and
multi-school remains off. The deploy wrote only migration 119 and its own
deployment record.
