# Identity acceptance and batch onboarding — 2026-12-04

**Why this release exists.** The report that ordinary sign-in was failing was
investigated before anything was changed. Three separate claims were tested in
a real browser against a real database:

| Claim | Reproduction | Result |
|---|---|---|
| The login endpoint is broken | `POST /login` on production with a wrong password | **Not reproduced.** The endpoint answers 200 with the generic "username or password is incorrect" message, sets a secure `Lax` session cookie, no PHP error, no console error. On the isolated database a provisioned account signs in and reaches its workspace. |
| Password change is broken | `POST /password/change` with current + new password | Works: the current password is required, the policy is enforced, the epoch is raised, other sessions are refused on their next request. |
| "Ordinary account sign-in" fails | Provisioning and signing in as a learner and as a teacher | **Root cause found: there were no accounts to sign in with.** Production holds one administrator account. The 1,318 learners and 37 teachers had no accounts at all, and the only account path created one person at a time. |

So the failure was a provisioning gap, not a credential-verification defect.
The fix is to make institutional onboarding an actual, usable process.

## What was added

| Item | Detail |
|---|---|
| Screen | `GET /users/onboarding` — coverage, batch forms, printable slips, reconciliation list |
| Action | `POST /users/onboarding` — provisions the next batch, then renders the one-time codes |
| Service | `App\Services\BulkAccountProvisioningService` |
| Eligible | Active roster record, non-empty institutional code (`student_code` / `teacher_code`), no current account link |
| Never eligible | Archived people, records without a code, anyone already linked |
| Batch ceiling | 100 per run; re-running continues with the next records and never duplicates |
| Role policy | learner → `student`; teacher → `teacher`, `class_teacher` or `staff`; anything else is refused server-side |
| Secret handling | The holder's password is chosen at `/activate`; the batch only issues single-use codes, stored as SHA-256 digest + `password_hash()` and shown once |
| Audit | `accounts.bulk_provisioned` plus the existing per-account `user.provisioned` and link events |
| Access | `users.manage` on both routes; a student session receives 403 |

No migration was required: the person, account, link and activation-token
tables already existed.

## Verification actually executed

| Check | Result |
|---|---|
| `tests/bulk-provisioning.php` (disposable migrated MySQL) | **25 passed, 0 failed** — eligibility, role rules, batch ceiling behaviour, idempotent batching, unique codes, code shape, one link per account, verified → redeemed → replay refused, account activated |
| Browser: admin signs in → provisions a learner | pass |
| Browser: learner redeems the code at `/activate`, chooses a password, signs in | pass, lands on `/dashboard` with the learner home |
| Browser: learner opens `/users` and `/users/onboarding` | **403** on both |
| Browser: teacher batch → teacher redeems → signs in | pass, teacher home, `/users/onboarding` 403 |
| Browser: next batch skips already-provisioned people | pass |
| Screenshots | `screenshots/identity-2026-12-04/onboarding-{ar,en}-{1440,390}.png` and `onboarding-slips-en-1440.png`; scrollWidth measured 0 overflow at both widths in both directions |
| Defect found by the visual review | activation codes rendered in Bootstrap's pink `<code>` colour; now `var(--n-ink)` |
| `institutional-map` / `role-guides` / `docs-consistency` / `implementation-status` | 18/18, 167/167, 26/26, 4/4 after regeneration |

## Release and deployment

| Item | Value |
|---|---|
| PR | #16, `release/identity-onboarding-20261204`; merge **`c1b7082`** |
| CI on the PR head | run **`47281802919`**, success 4/4 (PHP 8.2, PHP 8.3, PostgreSQL parity, container build); the first run caught a stale controller count in the architecture contract, fixed in `f84d868` |
| Staging | deployment **`cadd06da-b3f4-4dc3-8a7f-b8faa1fdc80f`** — `SUCCESS`, 121 migrations / 191 durable tables, all routes probed |
| Production backup | `POST /backups/scheduled` → `200 ok` immediately before the upload |
| Production | deployment **`7283696e-bd22-4174-a81b-054951938288`** — `SUCCESS`, schema contract 121 / 191 durable, zero migrations needed |
| Live probes | `/healthz` 200, `/readyz` 200, `/login` 200, `/activate` 200, `/recover` 200, `/recover/request` 200, `/recovery-queue` 302 → login, **`/users/onboarding` 302 → login**, `/portal` 302 → login |
| Rollback | `7a09125b` (recovery release) retained |
| Offline package | rebuilt from `c1b7082` as 1.1.3; previous 1.1.2 preserved as `…-SUPERSEDED-32261da.exe` |

The deploy applied no migration: the feature uses the existing person, account,
link and activation-token tables.

## What this does and does not close

It makes provisioning real: an administrator can now onboard the whole roster in
batches and hand out printed single-use codes. It does not invent identities,
guardian relationships, class placements or approvals, and it does not set a
password for anyone.

Still open and honestly reported:

- **No production account has been signed in to.** Production credentials are
  the school's; this session did not have one and did not create one.
- The 1,318 learners and 37 teachers are provisioned only when an authorised
  administrator runs the batches on the live installation; that is an
  institutional action, and the screen is ready for it.
- Member-generated recovery-code *sets* with a health page do not exist. The
  member-facing recovery routes are the printed Recovery Card, an
  administrator-issued single-use code, and school-assisted recovery with
  independent approval.
- Clean-host installer execution, SMTP and signed policies remain external gates.
