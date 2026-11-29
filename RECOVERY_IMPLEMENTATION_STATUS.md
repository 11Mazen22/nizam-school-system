# Account Recovery — Implementation Status

**Status date:** 2026-11-26
**Repository:** `I:\Nizam-School-System`, branch `master`, uncommitted working tree.
**Production:** not modified. The installed copy at
`C:\Program Files\Hadaba Al-Ahram School` is unchanged.

This file uses six labels, and only these six:

- **IMPLEMENTED AND VERIFIED** — code exists and a named test or browser check passed.
- **IMPLEMENTED, NOT YET VERIFIED** — code exists; no test or browser check covers it.
- **REQUIRES ONE-TIME OWNER CONFIGURATION** — code exists; a human must perform a setup step.
- **REQUIRES ADDITIONAL APPLICATION INTEGRATION** — code exists but is not wired into the shipped app/installer.
- **BLOCKED** — cannot proceed; reason stated.
- **NOT IMPLEMENTED** — no code, by decision.

---

## 1. In-application recovery

| Capability | Status | Evidence |
| --- | --- | --- |
| Migration 065: account columns, cards, console tokens | IMPLEMENTED AND VERIFIED | `tests/schema-parity.php` 32/0; full migration run in `tests/recovery-center.php` |
| Recovery Card generation and checksum | IMPLEMENTED AND VERIFIED | `tests/account-recovery.php`; `tests/recovery-center.php` 300-case parity |
| `/recover` card entry, username reveal, password reset | IMPLEMENTED AND VERIFIED | `tests/account-recovery.php`; real HTTP reset twice |
| Forgot username only, without consuming the card | IMPLEMENTED AND VERIFIED | kit “verify does not consume”; HTTP flow |
| Forgot both username and password | IMPLEMENTED AND VERIFIED | `RecoveryController` flow; HTTP reset |
| Replacement card shown once and delivered marker | IMPLEMENTED AND VERIFIED | engine tests; HTTP flow reached success page |
| Replay of a consumed card rejected | IMPLEMENTED AND VERIFIED | engine test + HTTP flow |
| `/setup/recover-admin` operator-code path | IMPLEMENTED AND VERIFIED | `tests/account-recovery.php`; HTTP end-to-end |
| Operator code TTL 60 minutes, single use | IMPLEMENTED AND VERIFIED | `tests/account-recovery.php` |
| Support-code redirect from `/recover` | IMPLEMENTED AND VERIFIED | HTTP check recorded in the visual pass |
| `/password/change` forced/voluntary change | IMPLEMENTED AND VERIFIED | route and password tests; visual check |
| Admin issue/revoke card from `/users` | IMPLEMENTED AND VERIFIED | `tests/roles-governance.php` 29/0; `/users` screenshots |
| Settings → Security recovery controls | IMPLEMENTED AND VERIFIED | live page check, no redundant badge, i18n parity |
| Arabic/English recovery strings | IMPLEMENTED AND VERIFIED | `tests/i18n-parity.php` 5/0 |
| Print review before the print dialog | IMPLEMENTED AND VERIFIED | visual pass |

Counts for this section: 37 named checks in `tests/account-recovery.php`, all
passing; HTTP resets confirmed against a running app instance.

---

## 2. Standalone Recovery Center

| Capability | Status | Evidence |
| --- | --- | --- |
| Self-contained app under `resources/recovery-center/` | IMPLEMENTED AND VERIFIED | all 24 PHP files lint clean; HTTP flow |
| Loopback-only server and Host guard | IMPLEMENTED AND VERIFIED | `tests/recovery-center.php`; kit test |
| Arabic-first RTL with English option | IMPLEMENTED AND VERIFIED | language key parity; HTTP render |
| Card verify, username lookup, password reset | IMPLEMENTED AND VERIFIED | `resources/recovery-center/tests/run.php` 86/0; Playwright flow |
| Atomic reset with row lock and rollback | IMPLEMENTED AND VERIFIED | lock-timeout and race tests |
| Credential rotation | IMPLEMENTED AND VERIFIED | reissue and reset tests |
| Rate limit 5 / 15 minutes, DB-backed | IMPLEMENTED AND VERIFIED | throttle tests, per-address budget |
| Generic non-enumerating responses | IMPLEMENTED AND VERIFIED | invalid/expired/revoked all `invalid` |
| Audit trail, hashed IP, request reference | IMPLEMENTED AND VERIFIED | audit tests; no raw IP |
| No plaintext card/password in any table | IMPLEMENTED AND VERIFIED | `plaintextLeak()` checks |
| Restricted database account and grants | IMPLEMENTED AND VERIFIED | `setup/verify.php` least-privilege PASS |
| Owner CLI (`list`, `issue`, `status`, `revoke`, `undelivered`, `audit`, `health`) | IMPLEMENTED AND VERIFIED | exercised against the throwaway DB |
| Windows launcher, stop script, shortcuts | IMPLEMENTED AND VERIFIED | launcher health probe; scripts parse |
| One-time installer and readiness check | IMPLEMENTED AND VERIFIED | installed against `nizam_http_test_dcfa959d`, all checks PASS |
| Distributable build (folder + ZIP + checksums) | IMPLEMENTED AND VERIFIED | `dist/NizamRecoveryCenter-1.0.0`; 51 checksums recomputed, 0 mismatches |
| Bundled PHP runtime build (`--with-php`) | IMPLEMENTED, NOT YET VERIFIED | option exists; build was produced without it |
| Center UI visual review at 360–1920 | IMPLEMENTED, NOT YET VERIFIED | functional HTTP flow only; no screenshot matrix for the Center itself |
| Center engine on PostgreSQL | IMPLEMENTED, NOT YET VERIFIED | PG schema and grants exist; end-to-end Center run was MySQL only |
| Power-loss simulation between reset and acknowledgement | IMPLEMENTED, NOT YET VERIFIED | `undelivered` logic exists; no forced-crash test |

Counts: `resources/recovery-center/tests/run.php` 86 passed, 0 failed;
`tests/recovery-center.php` 41 passed, 0 failed.

---

## 3. Database and migrations

| Item | Status | Evidence / condition |
| --- | --- | --- |
| Migration 066 MySQL | IMPLEMENTED AND VERIFIED | applies on a disposable database |
| Migration 066 PostgreSQL | IMPLEMENTED AND VERIFIED | twin file + manifest; PG parity suite |
| 066 applied to the live school database | REQUIRES ONE-TIME OWNER CONFIGURATION | deliberately not applied; it adds `delivered_at`, `recovery_events`, `recovery_attempts` |
| Standalone schema installer (MySQL) | IMPLEMENTED AND VERIFIED | same SQL installed in the kit test |
| Standalone schema installer (PostgreSQL) | IMPLEMENTED, NOT YET VERIFIED | file present; not executed end-to-end |
| Grants for `nizam_recovery` (MySQL) | IMPLEMENTED AND VERIFIED | verify.php denies `UPDATE username` |
| Grants (PostgreSQL) | IMPLEMENTED, NOT YET VERIFIED | file present; not executed end-to-end |

---

## 4. Deployment

| Item | Status | Condition |
| --- | --- | --- |
| Update the installed app to this build | REQUIRES ONE-TIME OWNER CONFIGURATION | installed copy predates `/recover` and cards |
| Apply 065/066 on the real school DB | REQUIRES ONE-TIME OWNER CONFIGURATION | non-destructive, but still a production schema change |
| Install the Center on the owner's computer | REQUIRES ONE-TIME OWNER CONFIGURATION | run `configure-recovery.ps1` once |
| Copy the site code into the Center | REQUIRES ONE-TIME OWNER CONFIGURATION | must match *Settings → Security* |
| Print at least two administrator cards | REQUIRES ONE-TIME OWNER CONFIGURATION | physical step |
| Rehearse a reset on a test account | REQUIRES ONE-TIME OWNER CONFIGURATION | proof before handover |
| Bundle the Center into the Windows installer | REQUIRES ADDITIONAL APPLICATION INTEGRATION | the Center has its own installer script; Inno Setup does not yet ship it |
| Add a desktop icon from the main installer | REQUIRES ADDITIONAL APPLICATION INTEGRATION | shortcut helper exists; not called by the main installer |
| Automatic site-code provisioning | REQUIRES ADDITIONAL APPLICATION INTEGRATION | currently copied by hand |

---

## 5. Security features explicitly not present

| Feature | Status | Reason |
| --- | --- | --- |
| Universal master code | NOT IMPLEMENTED | prohibited by design |
| Shared default password | NOT IMPLEMENTED | prohibited by design |
| Hidden administrator account | NOT IMPLEMENTED | prohibited by design |
| Hard-coded recovery password | NOT IMPLEMENTED | prohibited by design |
| Unrestricted reset endpoint | NOT IMPLEMENTED | every reset requires a card or operator code |
| Mandatory SMS / email / TOTP | NOT IMPLEMENTED | card is the default; no telecom or mail dependency |
| Remote/cloud recovery service | NOT IMPLEMENTED | local-only tool |
| Recovery over the LAN | NOT IMPLEMENTED | binds loopback only |
| Plaintext card or password storage | NOT IMPLEMENTED | digest + bcrypt only |

---

## 6. Verification totals

| Suite | Result |
| --- | --- |
| `tests/account-recovery.php` | 37 named checks, PASS |
| `resources/recovery-center/tests/run.php` | 86 passed, 0 failed |
| `tests/recovery-center.php` | 41 passed, 0 failed |
| `tests/schema-parity.php` | 32 passed, 0 failed |
| `tests/postgres-parity.php` | 60 passed, 0 failed |
| `tests/roles-governance.php` | 29 passed, 0 failed |
| `tests/i18n-parity.php` | 5 passed, 0 failed |
| `tests/authorization-refresh.php` | PASS |
| `tests/online-readiness.php` | 340 passed, 0 failed (earlier run) |
| Visual matrix | 50 screenshots, 5 widths × 2 directions, 0 console/page errors |

The full `npm test` chain is run after the last edit; the result is recorded in
`HANDOFF.md` rather than duplicated here.

---

## 7. Honest gaps

1. **The live database does not yet have 066.** The Center cannot use
   `delivered_at`, `recovery_events`, or `recovery_attempts` until the owner
   applies it. The in-app card flow works on 065 alone.
2. **The installed product is older than this work.** Nothing here changes
   `C:\Program Files\Hadaba Al-Ahram School`; the owner must update it.
3. **PostgreSQL Center run is not end-to-end.** The application parity suite
   proves the schema and data behaviour; the Center's PG branch is written but
   not exercised against a live PG database.
4. **The Center UI has no screenshot matrix.** The flow is verified over HTTP;
   the visual claim is limited to the application pages listed in the
   compatibility report.
5. **No crash-injection test.** The undelivered-card design is implemented and
   unit-checked, but a real power cut was not simulated.
6. **No screen-reader session.** Structural accessibility checks were made;
   NVDA/JAWS traversal was not.
7. **MySQL 8, PHP 8.3/8.4, Firefox, Safari** are not directly exercised.

---

## 8. What “done” means for handover

A school can use this build when:

- [ ] the owner has applied 065/066 to the school database;
- [ ] the app files are updated to this build;
- [ ] `setup/verify.php` is all `PASS` on the real database;
- [ ] the site code matches on both screens;
- [ ] two administrators have printed cards;
- [ ] a rehearsal reset succeeded and the old card was rejected;
- [ ] `provision.php undelivered` is empty;
- [ ] the manager has the one-page guide and a support number;
- [ ] the owner has recorded the date and the build checksum.
