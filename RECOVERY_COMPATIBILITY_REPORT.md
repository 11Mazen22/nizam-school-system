# Account Recovery — Compatibility Report

**Build under test:** working tree at `I:\Nizam-School-System`, 2026-11-26.
**Status:** not committed, not deployed.
**Method:** run the real suites; inspect the real database; open the real pages
in Chromium at named widths. No compatibility claim below rests on “it should
work”.

---

## 1. Platform matrix

| Platform | Version tested | Result | Notes |
| --- | --- | --- | --- |
| Windows | Windows 10/11 (win32 host) | PASS | launcher, ACLs, PowerShell 5.1 scripts |
| PHP CLI | 8.2.12 (ZTS, x64) | PASS | all suites |
| PHP built-in server | 8.2.12 | PASS | Center, app test instances |
| MariaDB | 10.4.32 | PASS | real and disposable databases |
| MySQL 8 | not directly exercised | expected | same SQL subset, native prepares; no MySQL-8-only syntax used |
| PostgreSQL | 18.6 | PASS | `tests/postgres-parity.php` 60/0; kit PG branch |
| PHP 8.1 (declared minimum) | not directly exercised | expected | code avoids 8.2-only features; minimum is stated in `setup/verify.php` |
| PHP 8.3/8.4 | not exercised | unknown | no claim made |

The application itself reports PHP 8.2.12 and MariaDB 10.4.32. The recovery
Center requires PHP 8.1+ and checks that at runtime.

---

## 2. Database compatibility

### 2.1 Schema

| Check | Evidence | Result |
| --- | --- | --- |
| MySQL migration 065 applies | `tests/schema-parity.php`, full migration set | PASS |
| MySQL migration 066 applies | `tests/recovery-center.php`, full migration set on disposable DB | PASS |
| PostgreSQL migration 065 applies | `tests/postgres-parity.php` | PASS |
| PostgreSQL migration 066 listed and applies | PG manifest + parity suite | PASS |
| Table sets agree between MySQL and PostgreSQL | `tests/schema-parity.php` 32/0 | PASS |
| Reference data agrees | 101 rows compared | PASS |
| Fresh installs seed the six grading bands | parity suite | PASS |

### 2.2 Engine behaviour

| Check | Evidence | Result |
| --- | --- | --- |
| Engine works on the real, fully migrated schema, not only the kit's SQL | `tests/recovery-center.php`, “The engine on the real, fully migrated schema” | PASS |
| Real `users.password_hash` verifies the new password | same suite | PASS |
| `session_epoch` bumps, lock and forced-change clear | same suite | PASS |
| Exactly one replacement card remains active | same suite | PASS |
| No plaintext card appears in any recovery column | same suite | PASS |
| Audit and throttle tables receive rows | same suite | PASS |

### 2.3 Driver differences handled

| Difference | Handling |
| --- | --- |
| MySQL native prepares reject a reused named placeholder | engine uses distinct names; regression fixed in tests |
| PostgreSQL uses emulated prepares | repeated placeholders allowed |
| Boolean storage differs (`0/1` vs `t/f`) | `Db::bool()` and `Db::falseLiteral()` |
| Timestamp literal differs | `Db::timestamp()` |
| `NULL` in a unique key | MySQL treats NULLs as distinct; the active-card rule relies on it |
| `CHECK` and `ENUM` differences | documented allowlist in schema parity |

### 2.4 Not supported

- SQLite and SQL Server: no driver branch, no schema, no claim.
- A database user without the named-column grants: the Center fails closed and
  reports “unavailable”; it does not fall back to `root`.

---

## 3. Application compatibility

| Integration point | Requirement | Result |
| --- | --- | --- |
| Login | `password_verify()` against `users.password_hash` | PASS — reset hash verifies with the real call |
| Session invalidation | `session_epoch` compared at request time | PASS — epoch +1 on reset |
| Forced change | `must_change_password` consumed by middleware | PASS |
| Lockout | `failed_attempts` / `locked_until` cleared | PASS |
| Roles | `roles.code` in `security.allowed_roles` | PASS |
| Permissions | `users.manage` gates issue/revoke/assisted reset | PASS — `tests/roles-governance.php` 29/0 |
| Card format | identical in app and kit | PASS — 300-case parity |
| Password policy | identical in app and kit | PASS — 13-case parity |
| Translations | Arabic and English key parity | PASS — `tests/i18n-parity.php` 5/0 |

The in-application path was exercised over HTTP against a disposable database:
card reset twice, operator path end-to-end, support-code redirect, Settings
security page, and a real login after reset.

---

## 4. Browser and layout compatibility

### 4.1 Browser

| Browser | Version | Result |
| --- | --- | --- |
| Chromium (Playwright) | bundled with `playwright` 1.63 | PASS |
| Microsoft Edge (Chromium) | same engine, not separately scripted | expected |
| Firefox | not exercised | unknown |
| Safari / WebKit | not exercised | unknown |

The CSS avoids browser-specific features. The Center ships one local CSS file
and one local JS file; there is no remote font, image, or script.

### 4.2 Widths and direction

Screens checked: `/recover`, `/settings/security`, `/users`,
`/password/change`, and the Recovery Card print view.

| Width | RTL | LTR | Result |
| --- | --- | --- | --- |
| 360 px | yes | yes | PASS — no horizontal document overflow, no clipped action labels |
| 768 px | yes | yes | PASS |
| 1024 px | yes | yes | PASS |
| 1366 px | yes | yes | PASS |
| 1920 px | yes | yes | PASS |

Evidence: 50 screenshots in `%TEMP%\nizam-visual-recovery` (from the earlier
visual pass), plus re-screenshots of `/users` at 360 and 1366 after the
`.n-table-stack` fix.

Assertions made on every checked page:

- exactly one `h1`;
- no document-level horizontal overflow;
- no console error and no page error;
- the primary action remains reachable at 360 px;
- Arabic is RTL and English is LTR, with `dir` set on the document;
- icons are inline SVG, not an icon font;
- print preview opens before the browser print dialog.

### 4.3 Not visually checked

- Firefox and Safari rendering.
- Browser zoom below 100% and above 150%.
- Windows High Contrast mode.
- Screen-reader traversal (structural checks only, no NVDA/JAWS session).

These are not claimed as verified.

---

## 5. Deployment compatibility

### 5.1 Packaged school product

| Item | Value |
| --- | --- |
| Install directory | `C:\Program Files\Hadaba Al-Ahram School` |
| Runtime | bundled `runtime\php\php.exe`, port `8099` |
| Data directory | `C:\ProgramData\HadabaSchool` |
| App config | `C:\ProgramData\HadabaSchool\config\config.php` |
| Database | `127.0.0.1:3319`, database `nizam` |

The installed copy **predates this recovery work**. It does not contain the
`/recover` page, the card tables, or the Center. It remains untouched by this
work.

To use the new recovery features on that installation:

1. update the application files to this build;
2. run migrations 065 and 066 (the application runner records them);
3. install the Center and run `setup\verify.php`.

Until then, the only recovery path on the installed copy is the older
`RecoverAdministrator.cmd` / operator-code path that shipped with it.

### 5.2 Standalone Center

| Item | Value |
| --- | --- |
| Bind | `127.0.0.1:8765` … `8774` |
| PHP | bundled, installed program's runtime, `RC_PHP`, or `PATH` |
| Config | `<package>\config\config.php`, outside the document root |
| State | `<package>\storage\server.pid`, `server.port`, `php-error.log` |
| Build output | `dist/NizamRecoveryCenter-1.0.0/`, `.zip`, `checksums.txt`, `build.json` |

The package excludes `config/config.php` and `storage/`; the build verifies the
ZIP contains `checksums.txt` and no config. All 51 file checksums in the built
folder were recomputed and matched.

---

## 6. The live “no active code” incident

The user ran `php bin/recover-admin.php` and pasted the 20-character code into
the `/recover` card field. `/recover` searches `user_recovery_keys`; the
operator code lives in `admin_recovery_tokens`. The page therefore correctly
reported “no active code”, but the message did not explain the mismatch.

Compatibility actions taken:

1. `bin/recover-admin.php` now prints:
   - the database target (`driver://host:port/database`);
   - the site code;
   - the exact page (`/setup/recover-admin`);
   - a warning that the page must show the same site code.
2. `bin/provision.php issue` prints the same database and site-code context.
3. The manager and troubleshooting guides explain the three paths and the
   exact meaning of the message.

This does not change the security model: the CLI still issues, the web page
still consumes, and a card is still bound to one database.

---

## 7. Compatibility risks and mitigations

| Risk | Impact | Mitigation |
| --- | --- | --- |
| Two databases, one card | “invalid” / “no active code” | site code printed by CLI and shown by both UIs |
| Operator code vs card confusion | failed attempt, one throttle slot | docs + CLI labels; separate pages |
| MariaDB 10.4 vs MySQL 8 | syntax drift | no 8-only syntax; parity suite on MariaDB; MySQL 8 not directly tested |
| PostgreSQL 18 vs declared 13+ | behavior drift | parity suite on PG 18.6; code uses long-standing features |
| PHP 8.3/8.4 | deprecation notices | minimum 8.1; only 8.2.12 exercised |
| Losing the replacement card | account locked out again | owner reissue via `provision.php` |
| Power loss before acknowledgement | undelivered active card | `undelivered` list + reissue |
| Clock skew | throttle/expiry windows wrong | keep host clock correct |

---

## 8. Reproduce the report

```powershell
php tests\account-recovery.php
php tests\recovery-center.php
php resources\recovery-center\tests\run.php
php tests\schema-parity.php
php tests\postgres-parity.php
php tests\i18n-parity.php
php tests\roles-governance.php
php resources\recovery-center\setup\verify.php
```

Expected: all pass, or exit code 2 with an explicit “BLOCKED” message when the
optional PostgreSQL server or a database is unavailable. A blocked check is
not reported as a pass.
