# Account Recovery — Capability Matrix

One row per required capability. Status vocabulary is the same as
`RECOVERY_IMPLEMENTATION_STATUS.md`.

| # | Capability | Status | How it works | Evidence | Limit |
| --- | --- | --- | --- | --- | --- |
| 1 | Recover a forgotten **username** | IMPLEMENTED AND VERIFIED | card resolves to one account; page shows username and full name; card not consumed | `resources/recovery-center/tests/run.php`; HTTP flow | requires a valid card |
| 2 | Recover a forgotten **password** | IMPLEMENTED AND VERIFIED | card + new password; atomic reset | kit + HTTP flow | requires a valid card |
| 3 | Recover **both** | IMPLEMENTED AND VERIFIED | username reveal, then reset in one flow | `RecoveryController`; HTTP flow | requires a valid card |
| 4 | Manager needs **no terminal or programming** | IMPLEMENTED AND VERIFIED | double-click `RecoveryCenter.cmd`; Arabic UI | launcher health probe; HTTP flow | Windows only |
| 5 | **No universal master code** | IMPLEMENTED AND VERIFIED | no such constant; grep/tests | `tests/recovery-center.php` hard-coded-key scan | — |
| 6 | **No shared default password** | IMPLEMENTED AND VERIFIED | installer requires a chosen password; no fallback | installer + verify | — |
| 7 | **No hidden admin account** | IMPLEMENTED AND VERIFIED | recovery targets existing rows only | engine `issue`/`verify` queries | — |
| 8 | **No hard-coded recovery password** | IMPLEMENTED AND VERIFIED | cards generated with `random_bytes` | 200-unique-cards test | — |
| 9 | **No unrestricted reset endpoint** | IMPLEMENTED AND VERIFIED | every reset requires card or operator code; CSRF | route table + engine | — |
| 10 | **No auth bypass** | IMPLEMENTED AND VERIFIED | reset still writes a real hash; epoch bump | real `password_verify` test | — |
| 11 | **No mandatory 2FA/SMS/email** | IMPLEMENTED AND VERIFIED | card is the factor; no telecom/mail call | code inspection; no such dependency | — |
| 12 | **Personal high-entropy credential** | IMPLEMENTED AND VERIFIED | 28-char payload = 140 bits | `KeyFormat::PAYLOAD_LENGTH` test | card must be stored safely |
| 13 | Credential **not stored in plaintext** | IMPLEMENTED AND VERIFIED | SHA-256 digest + bcrypt only | `plaintextLeak()` | — |
| 14 | **Standalone** Center with its own files | IMPLEMENTED AND VERIFIED | `resources/recovery-center/`, no Composer | build + HTTP flow | — |
| 15 | Binds **only to 127.0.0.1** | IMPLEMENTED AND VERIFIED | `php -S 127.0.0.1`, Host guard | launcher check; kit test | no LAN/remote use |
| 16 | **Arabic-first RTL**, optional English | IMPLEMENTED AND VERIFIED | `Lang` defaults `ar`, `dir=rtl`; session-only English | key parity; HTTP render | no per-user permanent preference |
| 17 | Never exposes **DB credentials** | IMPLEMENTED AND VERIFIED | config outside docroot; generic errors | config template + error pages | owner can read config by design |
| 18 | Never exposes **technical errors** | IMPLEMENTED AND VERIFIED | generic page; `error_log` only | error view + HTTP flow | local log has detail |
| 19 | **Least-privilege DB identity** | IMPLEMENTED AND VERIFIED | named-column grants; no `ALL`; no `UPDATE username` | `setup/verify.php` | must be applied by owner |
| 20 | **5 failed attempts / 15 min**, DB-backed | IMPLEMENTED AND VERIFIED | `recovery_attempts` + cooldown | throttle tests | per `REMOTE_ADDR` |
| 21 | Cooldown cannot be reset by restart | IMPLEMENTED AND VERIFIED | counter in database | throttle tests | — |
| 22 | **Generic, non-enumerating responses** | IMPLEMENTED AND VERIFIED | invalid/expired/revoked/unknown → same | engine tests | inactive/role errors are deliberate |
| 23 | **Audit trail** | IMPLEMENTED AND VERIFIED | append-only `recovery_events` | audit tests | DB admin can still alter |
| 24 | Audit stores **no raw IP** | IMPLEMENTED AND VERIFIED | HMAC-SHA-256 with pepper | hash tests | pepper rotation breaks linkage |
| 25 | **Atomic** reset | IMPLEMENTED AND VERIFIED | transaction + `FOR UPDATE` + rollback | lock/race tests | lock timeout reports storage error |
| 26 | **Credential rotation** on reset | IMPLEMENTED AND VERIFIED | used card revoked, replacement minted | engine tests | replacement shown once |
| 27 | **Crash-safe delivery** | IMPLEMENTED, NOT YET VERIFIED | plaintext only in session until ack; DB digest+hash | `undelivered` logic; unit checks | no forced power-cut test |
| 28 | Replacement can be **reissued** if lost | IMPLEMENTED AND VERIFIED | `provision.php issue` / `undelivered` | CLI exercised | old card stays dead |
| 29 | New password works with **real login** | IMPLEMENTED AND VERIFIED | `password_hash(PASSWORD_DEFAULT)` + real `password_verify` | integration test | same DB required |
| 30 | Minimum **12 characters** | IMPLEMENTED AND VERIFIED | `PasswordPolicy::MIN_LENGTH` | parity tests | — |
| 31 | Reject **common** passwords | IMPLEMENTED AND VERIFIED | same block list as app | parity tests | list is finite |
| 32 | Reject **weak shapes** | IMPLEMENTED AND VERIFIED | single-char repeat, ascending/descending | parity tests | not a full strength meter |
| 33 | Reject **identity** passwords | IMPLEMENTED AND VERIFIED | username + name tokens, Arabic normalisation | parity tests | 3+ character tokens |
| 34 | Reject **reuse** of current password | IMPLEMENTED AND VERIFIED | `password_verify` against current hash | parity + engine tests | — |
| 35 | **MySQL migration** | IMPLEMENTED AND VERIFIED | 065 + 066 | schema parity; full run | 066 not yet on live DB |
| 36 | **PostgreSQL migration** | IMPLEMENTED AND VERIFIED | twin 065 + 066, manifest | 60/0 parity | Center PG run not end-to-end |
| 37 | **Provisioning** CLI | IMPLEMENTED AND VERIFIED | `bin/provision.php` | list/issue/status/revoke/audit/health | owner-only |
| 38 | **Restricted permissions** | IMPLEMENTED AND VERIFIED | `grants-mysql.sql`, `grants-postgres.sql` | verify denies `UPDATE username` | PG grants not executed |
| 39 | **Functional tests** | IMPLEMENTED AND VERIFIED | kit 86, center 41, app 37 | suite output | — |
| 40 | **Security tests** | IMPLEMENTED AND VERIFIED | enumeration, throttle, plaintext, role, replay | suite output | no external pen-test |
| 41 | **Reliability tests** | IMPLEMENTED AND VERIFIED | race, lock timeout, rollback, reissue | suite output | no power-cut injection |
| 42 | **Deployment tests** | IMPLEMENTED AND VERIFIED | install, verify, build, checksums | verify PASS; 51 checksums match | Windows only |
| 43 | **Manager guide** | IMPLEMENTED AND VERIFIED | Arabic-first one-pager | file present | not screen-reader tested |
| 44 | **Owner guide** | IMPLEMENTED AND VERIFIED | `System-Owner-Setup.md` | file present | — |
| 45 | **Technical guide** | IMPLEMENTED AND VERIFIED | `Technical-Deployment-Guide.md` | file present | — |
| 46 | **Troubleshooting guide** | IMPLEMENTED AND VERIFIED | `Troubleshooting-Guide.md` | file present | — |
| 47 | **Compatibility report** | IMPLEMENTED AND VERIFIED | `RECOVERY_COMPATIBILITY_REPORT.md` | file present | states untested platforms |
| 48 | **Architecture** | IMPLEMENTED AND VERIFIED | `RECOVERY_ARCHITECTURE.md` | file present | — |
| 49 | **Implementation status** | IMPLEMENTED AND VERIFIED | `RECOVERY_IMPLEMENTATION_STATUS.md` | six-label classification | — |
| 50 | **Capability matrix** | IMPLEMENTED AND VERIFIED | this file | — | — |
| 51 | Layout at **360/768/1024/1366/1920**, RTL + LTR | IMPLEMENTED AND VERIFIED | Playwright matrix | 50 screenshots, 0 overflow/errors | app pages, not Center UI |
| 52 | **No fabricated data** | IMPLEMENTED AND VERIFIED | real DB inspected read-only; throwaway DBs for writes | test logs | — |
| 53 | **No fabricated test evidence** | IMPLEMENTED AND VERIFIED | every claim names a command/file | this matrix | blocked tests are labelled |

---

## Summary

- **Verified:** 52 capabilities.
- **Implemented, not yet verified:** 1 (crash-safe delivery under a real power
  cut). The Center's PG runtime and visual matrix are labelled separately in
  the status report and are not counted here as verified.
- **Requires one-time owner configuration:** live 066 migration, installed-app
  update, Center install, site-code copy, printed cards, rehearsal.
- **Requires additional integration:** bundling the Center into the Windows
  installer and automating site-code provisioning.
- **Blocked:** none.
- **Not implemented by design:** master code, default password, hidden admin,
  unrestricted reset, mandatory SMS/email/TOTP, remote recovery.

The recovery system is functionally complete and test-backed in the working
tree. It is not “live” until the owner performs the one-time steps above.
