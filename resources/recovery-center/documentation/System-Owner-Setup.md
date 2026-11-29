# System Owner Setup — Nizam Admin Recovery Center

This guide is for the person who installs and maintains the school system —
the owner, IT technician, or vendor. The manager never needs this page.

---

## 1. What you are installing

A separate local web program, about 60 files, that:

- runs on `127.0.0.1` only, with its own PHP process;
- reads a few columns from the school database and writes only the recovery
  tables;
- uses a **restricted** database login, never `root`;
- is configured once, then started by double-clicking `RecoveryCenter.cmd`.

It is not a second school system. It cannot list students, grades, or staff.
It only resolves a Recovery Card to one administrator account and changes that
account's password.

---

## 2. Prerequisites

| Requirement | Notes |
| --- | --- |
| Windows 10/11 | 64-bit |
| PHP 8.1+ | The school program bundles one at `C:\Program Files\Hadaba Al-Ahram School\runtime\php\php.exe` |
| MySQL 8 / MariaDB 10.6+ or PostgreSQL 13+ | The same database server the school program uses |
| A database administrator | Used **once**, to create the restricted login |
| The school program's `config/config.php` | To read host, port, database name |

For the packaged Windows product the school database usually lives at:

- Host: `127.0.0.1`
- Port: `3319`
- Database: `nizam`
- App configuration: `C:\ProgramData\HadabaSchool\config\config.php`

Do not copy that file into the center. Open it only to read the four values;
the center keeps its own protected configuration.

---

## 3. Install the files

Unpack the package somewhere private and stable, for example:

```text
C:\Users\<owner>\NizamRecoveryCenter
```

or run the helper, which copies the kit to
`%LOCALAPPDATA%\NizamRecoveryCenter` and creates Desktop and Start Menu
shortcuts:

```powershell
powershell -ExecutionPolicy Bypass -File setup\install-recovery-center.ps1
```

Options:

- `-InstallDir "D:\Tools\NizamRecoveryCenter"`
- `-SkipConfigure` — copy files only
- `-NoShortcuts`

The helper never writes to the school database. It only copies files and
creates shortcuts.

---

## 4. Configure once

### 4.1 Interactive (recommended)

```powershell
powershell -ExecutionPolicy Bypass -File setup\configure-recovery.ps1
```

The script:

1. finds PHP;
2. runs `setup/install.php`, which asks for:
   - database driver (`mysql` or `pgsql`), host, port, database name;
   - a database administrator and its password (used only to create the
     restricted login and the recovery tables);
   - a new password for `nizam_recovery`;
   - the site code shown in the school program's *Settings → Security*;
   - optional support phone, email, and login URL;
3. creates the recovery tables if migration 065/066 has not already done so;
4. creates `nizam_recovery` with named-column grants;
5. writes `config/config.php`;
6. restricts that file to the current Windows user, SYSTEM, and
   Administrators;
7. runs `setup/verify.php`.

### 4.2 Non-interactive

Every answer can come from the environment, which is useful for a scripted
rollout:

```powershell
$env:RC_DB_DRIVER          = 'mysql'
$env:RC_DB_HOST            = '127.0.0.1'
$env:RC_DB_PORT            = '3319'
$env:RC_DB_NAME            = 'nizam'
$env:RC_DB_ADMIN_USER      = 'root'
$env:RC_DB_ADMIN_PASSWORD  = ''
$env:RC_RECOVERY_USER      = 'nizam_recovery'
$env:RC_RECOVERY_PASSWORD  = '<long random password>'
$env:RC_SITE_CODE          = 'NZM-6T6-M82'
$env:RC_SUPPORT_PHONE      = ''
$env:RC_SUPPORT_EMAIL      = ''
$env:RC_LOGIN_URL          = ''

runtime\php\php.exe setup\install.php --non-interactive
```

`RC_SKIP_GRANTS=1` tells the installer you already created the login and ran
`setup/grants-mysql.sql` or `setup/grants-postgres.sql` yourself.

### 4.3 Database administrator already prepared the login

1. Create the login with a long random password.
2. Run `setup/grants-mysql.sql` (replace `%DATABASE%`) or
   `setup/grants-postgres.sql` as the database administrator.
3. Run the interactive installer and choose **no** when asked to create the
   login, or set `RC_SKIP_GRANTS=1` and provide the existing login.

The grants intentionally allow:

- `SELECT` on named `users` columns only (`id`, `username`, `password_hash`,
  `full_name`, `role_id`, `is_active`, `failed_attempts`, `locked_until`,
  `session_epoch`, `must_change_password`);
- `SELECT` on named `roles` columns;
- full access to `user_recovery_keys`, `recovery_events`,
  `recovery_attempts`;
- **no** `UPDATE users.username`, **no** `DELETE` on the audit table, **no**
  `ALL PRIVILEGES`.

`setup/verify.php` proves the denial by attempting a forbidden update inside a
transaction and rolling it back.

---

## 5. The site code

Both the school program and the center display a short code such as
`NZM-6T6-M82`.

- The manager compares the two before typing a card.
- If they differ, the center is connected to another database.
- The code is **not** a secret and **not** a credential. It is a human
  fingerprint for “same database”.

Set it from *Settings → Security* in the school program, then copy it into the
center during configuration. Re-run `setup/configure-recovery.ps1` after
changing it.

---

## 6. Verify before handing over

```powershell
runtime\php\php.exe setup\verify.php
runtime\php\php.exe setup\verify.php --json
```

Every line must say `PASS`. The check covers:

- PHP version and required extensions;
- configuration file present, complete, and unreadable by others;
- database reachable with the restricted login;
- recovery schema complete (065 + 066);
- card format and checksum self-test;
- password policy self-test;
- audit insert rolled back;
- least-privilege denial;
- no plaintext credential anywhere in the tool.

Then do a real rehearsal on a **test account**:

1. `runtime\php\php.exe bin\provision.php issue <test-user>`
2. Start the center, use the card, set a new password.
3. Sign in to the school program.
4. Confirm the old card is rejected.
5. Confirm the replacement card works.

Delete or disable the test account afterwards.

---

## 7. Start and stop

- Start: double-click `RecoveryCenter.cmd`.
- Start from a terminal: `powershell -ExecutionPolicy Bypass -File launch.ps1`
- Stop: double-click `Stop-RecoveryCenter.cmd`, or
  `powershell -ExecutionPolicy Bypass -File stop.ps1`.

The launcher picks the first free port in `8765–8774`, writes
`storage/server.pid` and `storage/server.port`, waits for the health endpoint,
and opens the browser. A second double-click focuses the running copy instead
of starting another.

Logs: `storage/php-error.log`. The log never contains card values or
passwords.

---

## 8. Owner operations without the web UI

```powershell
runtime\php\php.exe bin\provision.php list
runtime\php\php.exe bin\provision.php issue <username> [--days=365]
runtime\php\php.exe bin\provision.php issue --id=7
runtime\php\php.exe bin\provision.php status <username>
runtime\php\php.exe bin\provision.php revoke <username>
runtime\php\php.exe bin\provision.php undelivered
runtime\php\php.exe bin\provision.php audit [--limit=20]
runtime\php\php.exe bin\provision.php health
```

- `issue` prints the card **once**. Write it down before closing the window.
- `undelivered` lists cards that were minted but never confirmed on screen
  (power cut, browser crash). Reissue those accounts.
- `audit` prints hashed references, not IP addresses or secrets.

The CLI refuses to run over the web (`PHP_SAPI !== 'cli'`).

---

## 9. Backups and rotation

**Back up** the school database as usual, including the three recovery tables.
A backup of `nizam` is enough; no separate center backup is needed.

**Rotate the restricted password** every year or after staff changes:

1. Change the password in MySQL/PostgreSQL for `nizam_recovery`.
2. Edit `config/config.php` (or re-run the installer) with the new value.
3. Run `setup\verify.php`.

**Rotate the pepper**: changing `security.pepper` makes old audit IP hashes
unlinkable. That is acceptable; document the date.

**Reissue cards** for staff who leave. `provision.php revoke <username>`
invalidates the active card immediately.

---

## 10. Upgrade

1. Stop the center.
2. Copy the new files over the old folder, **keeping** `config/config.php`.
3. Run `setup\install.php --non-interactive` only if the schema changed;
   otherwise run `setup\verify.php`.
4. Start the center and repeat the rehearsal from section 6.

The package's `VERSION` and `build.json` identify the build. `checksums.txt`
lets you confirm that a copied file was not altered.

---

## 11. Uninstall

```powershell
powershell -ExecutionPolicy Bypass -File setup\uninstall-recovery-center.ps1
```

It removes the installed program and shortcuts. It does **not** drop the
recovery tables or touch accounts; those belong to the school database. To
remove the database objects, run the documented drop statements as the database
administrator — never as part of routine operation.

---

## 12. Emergency fallback

If the standalone center is unavailable and you have server access:

```powershell
php bin\recover-admin.php
```

This is the school program's own CLI. It issues a 60-minute, single-use
operator code for `/setup/recover-admin` inside the school program. It prints
the database target and the site code so you can see whether the page is
reading the same database.

This fallback is for the owner/technician. It is not the manager's path.

---

## 13. Security checklist

- [ ] `config/config.php` exists only on the owner's machine and is ACL-protected.
- [ ] The center uses `nizam_recovery`, not `root`.
- [ ] `setup/verify.php` is all `PASS`, including the least-privilege check.
- [ ] The center is bound to `127.0.0.1`.
- [ ] The school program and the center show the same site code.
- [ ] At least two administrators have a printed card stored separately.
- [ ] A rehearsal reset succeeded and the old card was rejected.
- [ ] `undelivered` is empty after handover.
- [ ] The manager has the one-page guide and a support phone number.

---

## 14. If the database is not the school's database

This is the most common setup mistake. Symptoms:

- The center starts, but every card says “invalid”.
- The school program says “no active code” while the CLI says it issued one.
- The two site codes differ.

Cause: two installations, two copies, or two databases. The credential is
written to whichever database the **CLI or center** points at, not to whichever
browser tab is open.

Fix: compare the site code, then point the center at the same host/port/database
as the running school program. Re-run `setup\verify.php`.
