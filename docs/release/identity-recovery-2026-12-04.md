# Release — member recovery codes and the Security center (2026-12-04, third cut)

**Classification: B — unchanged.** This release closes the last self-service
credential gap the audit named: a member can now recover their own account
without an administrator, using ten single-use codes they hold. Classification
stays B because the five external gates (clean disconnected Windows install,
real-role credentials, SMTP delivery, signed institutional approvals, proven
multi-school isolation) are institutional and none closed today.

This record supersedes the runtime status in
`release-2026-12-04-recovery.md` and the "current release state" box in
`HANDOFF.md`. Those are kept as history.

## What shipped

| Item | Value |
|---|---|
| Release vehicle | PR #17, `release/identity-recovery-2026-12-04` |
| Feature commit | `eea2ad6` |
| Merge commit | `acac807` (into `master`) |
| CI on the exact commit | run `47363126695`, **success 5/5** — PHP 8.2, PHP 8.3, PostgreSQL parity, production container build, Gitar |

The feature adds:

- **Migration 120** `account_recovery_codes` in MySQL and PostgreSQL, with a
  SHA-256 lookup digest only (no plaintext, no redundant bcrypt hash), an
  `expires_at` one-year TTL, a per-user usable index and an expiry index.
- **`RecoveryCodeService`** — ten 80-bit `NZC-…` codes per set, prior-set
  revocation, atomic single-use redemption, per-IP throttling through the
  existing `login_attempts` counter, and expiry enforcement in issue, count and
  redemption paths.
- **`/security`** — the member's own Security & Recovery center; generating a
  set requires the current password; the set is shown once with print and copy
  controls.
- **`/recover/code` and `/recover/code/reset`** — a code binds the account in
  the same session before the password step; a direct reset without that
  pending authorization is refused and the pending window expires after fifteen
  minutes. Redemption replaces the password, revokes outstanding activation and
  recovery codes, advances `session_epoch`, and issues a replacement set.
- **Activation completion** now hands the new account its first set.
- **PostgreSQL twin** enables RLS, grants `nizam_app`, revokes `anon` /
  `authenticated` when present, and carries the same indexes and foreign keys.

## Verification before release

| Suite | Result |
|---|---|
| `tests/recovery-codes.php` | **30/30** — expiry, throttling, digest-only storage, true two-process concurrent redemption, single-use replay refusal, `session_epoch` advance |
| `tests/schema-parity.php` (disposable PG 16.16) | **35/35** — 115 MySQL / 122 PostgreSQL migrations, same table set, documented platform differences |
| `tests/postgres-upgrade.php` | **60/60** — clean install and upgrade from the 046-era schema; 122 migrations; data preserved |
| `tests/postgres-parity.php` | **94/94** — includes issue, spend, replay refusal, expiry and per-IP throttle on PostgreSQL |
| `tests/postgres-workflows.php` | **71/71** |
| `tests/postgres-http.php` | **33/33** |
| `tests/http/run.php` | **2,243/2,243, 0 skipped** — member recovery journeys: direct reset refused, valid code, new password, replacement set, old session refused, post-recovery login, spent-code replay refused |
| Full `npm test` | 107 suite summaries, **0 failed** |
| `tests/online-readiness.php` | **571/571** — every table including 120 enables RLS and the `nizam_app` policy |
| `tests/bulk-provisioning.php` | **25/25** |

### Browser acceptance

Playwright drove the real application at **1440 / 1024 / 390**, in **EN LTR and
AR RTL**, through activation, sign-in, the Security center, generation, print,
copy, recovery, replacement set, post-recovery sign-in and spent-code replay.
All checks passed; screenshots are in
`storage/tmp/visual/identity-2026-12-04/`.

The run found two defects before deployment, both fixed:

1. `views/security/index.php` and `views/security/codes.php` opened the shared
   layout but never required `views/layout/end.php`, so the pages shipped
   without `app.js` and the print control had no handler.
2. The reset-complete and activation-complete pages included `app.js` but not
   `recovery-card.js`, so print did nothing; activation-complete had no scripts
   at all, so copy did nothing too.

## Staging

| Item | Value |
|---|---|
| Deployment | `d13e58ee-a9a2-4856-ac1d-45c1971672fc` — `SUCCESS` |
| Migration | `Applying 120_account_recovery_codes.sql ... OK` once |
| Schema contract | 122 migrations, 71 required tables, 8 seeds |
| Durable tables | 192 |
| Probes | `/healthz` `/readyz` `/login` `/activate` `/recover/code` `/recover/request` 200; `/security` 302 → `/login`; direct `POST /recover/code/reset` refused (origin 419, edge-visible 500 — see note below) |
| Browser journey | activation → sign-in → Security center → recovery → replacement set → post-recovery sign-in → old session refused → replay refused — **PASS** |

The staging journey used a disposable member created through the container's own
PHP CLI and removed afterwards.

## Production

| Item | Value |
|---|---|
| Pre-deploy backup | id **23**, `nizam_backup_20261204_173454_dd02ad89.zip`, schema 121, 191 tables, 5,891 records, verified archive hash `c41b50f4…` |
| Deployment | **`e7465283-4116-4cec-8498-27651d1953a6`** — `SUCCESS` |
| Previous deployment | `7283696e-bd22-4174-a81b-054951938288` — retained for rollback |
| Source | merged `master` at `acac807`, uploaded from a clean `git archive` (no local fixtures or credentials) |

Startup log:

- `Applying 120_account_recovery_codes.sql ... OK`
- `All pending migrations applied successfully.`
- `Schema contract verified: 122 migrations, 71 required tables, 8 seed files, standard grading bands present.`
- `Official data version 7 was already seeded.`
- `Production PostgreSQL smoke checks passed (192 durable tables).`

Migration 120 was attempted once and applied once. No historical migration was
re-run, reordered or duplicated.

### The 193 vs 194 table difference

Pre-deploy production had **193** base tables and no
`account_recovery_codes`; local MySQL had **194** because it already carried the
new table. The only difference was migration 120. Post-deploy production
reports **194** base tables, `migrations = 122`, and exactly one `120_%` row —
matching local and the PostgreSQL fresh install.

### Live verification

| Check | Result |
|---|---|
| `GET /healthz` | 200 |
| `GET /readyz` | 200 |
| `GET /login` | 200 |
| `GET /activate` | 200 |
| `GET /recover` | 200 |
| `GET /recover/code` | 200 |
| `GET /recover/request` | 200 |
| `GET /security` anonymous | 302 → `/login` |
| `GET /portal` anonymous | 302 → `/login` |
| direct `POST /recover/code/reset` | refused; origin returns 419 (Apache access log), Railway's edge surfaces the non-standard 419 as 500 with the correct 419 page body |
| base tables / migrations | 194 / 122, one 120 row |
| RLS and policy | enabled, `nizam_app_full_access` present |
| recovery columns / indexes | digest-only schema, unique digest, usable and expiry indexes |

A disposable production member completed activation, sign-in, Security center,
recovery, replacement set and post-recovery sign-in, then was removed. Final
counts are unchanged from before the release: **1 user, 1,318 students, 28
classes, 1,318 enrollments, 37 teachers, 0 recovery codes**.

**Note on the 419 status through Railway.** The application refuses a reset
request that lacks the verified pending step with its standard 419 page, and
Apache's access log records `419`. Railway's edge surfaces the non-standard 419
to clients as `500` while passing the page body through unchanged. This is
platform-wide and pre-existing: an anonymous `POST /login` without a CSRF token
behaves identically on staging and production. The origin log shows 419 in every
case, and no exception is written to the application log.

## Residual blockers (unchanged)

- Real student/teacher/guardian/administrator production credentials were not
  available, so the production journey used a disposable account, not a real
  member.
- SMTP delivery is unverified.
- The clean disconnected Windows installer still needs a real host run; the
  offline installer remains out of scope for this release.
- Signed institutional and privacy approvals are not on file.
- Multi-school isolation is not proven; `NIZAM_MULTI_SCHOOL` remains unset.
- No guardian records exist, and 16 learners still await a school-confirmed
  class.
