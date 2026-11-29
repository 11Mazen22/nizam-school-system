# Nizam Admin Recovery Center

A small, self-contained Windows program that lets a school owner or manager
restore access to an administrator account **without a terminal, without the
school program's source code, and without exposing the school database**.

It is deliberately separate from the school program. It reads only the few
account columns it needs, writes only the recovery tables, and listens on
`127.0.0.1` — never on the network.

---

## What it does

- Verifies a **Recovery Card** (a printed credential in the form
  `NZM-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-C`).
- Lets the manager choose **forgotten username**, **forgotten password**, or
  **both** in one flow.
- Sets a new password that the school program's real login accepts.
- Signs out every other session, clears lockouts, and issues a fresh card so
  the old one can never be replayed.
- Shows a replacement card **once**; the database stores only a lookup digest
  and a bcrypt hash, never the card itself.
- Refuses more than five wrong attempts per 15 minutes and keeps a hashed,
  non-reversible audit trail.

## What it never does

- It never contains a master password, a default administrator, or a hidden
  account.
- It never binds to `0.0.0.0`, a LAN address, or the internet.
- It never displays SQL errors, stack traces, or database credentials.
- It never deletes, truncates, or bulk-edits school records.

---

## Quick start (owner, once)

1. Unpack the folder somewhere private, for example
   `C:\Users\<owner>\NizamRecoveryCenter`.
2. Open PowerShell in that folder and run:

   ```powershell
   powershell -ExecutionPolicy Bypass -File setup\configure-recovery.ps1
   ```

   It asks for the database address, a database administrator, and a new
   password for a restricted `nizam_recovery` account. It creates the
   recovery tables if needed, applies least-privilege grants, writes
   `config/config.php`, protects it, and runs the readiness check.
3. Double-click **`RecoveryCenter.cmd`**.
4. Copy the **site code** from the school program's
   *Settings → Security* screen into the center's setup screen if it is not
   already shown. The two must match; a mismatch means the center is reading a
   different database.

Full instructions: [`documentation/System-Owner-Setup.md`](documentation/System-Owner-Setup.md).

## Daily use (manager)

1. Double-click **`RecoveryCenter.cmd`**.
2. Type the card, or press **“I forgot my username”** and type only the card.
3. Choose a new password (at least 12 characters).
4. Write down the **replacement card** shown on the success screen and keep it
   with the old one until you have signed in successfully.
5. Sign in to the school program with the new password.

Full instructions: [`documentation/Manager-Quick-Guide.md`](documentation/Manager-Quick-Guide.md).

## Which page do I use?

| Situation | Page |
| --- | --- |
| The manager has a printed Recovery Card | This program, or the school program's `/recover` page |
| A technician issued a short operator code from `php bin/recover-admin.php` | School program: `/setup/recover-admin` |
| The center is not installed and the owner has server access | `php bin/recover-admin.php` (emergency fallback) |

The **operator code** (`XXXX-XXXX-XXXX-XXXX-XXXX`) is not a Recovery Card.
Typing it into the card field produces “no active code”, because it belongs to
the other page.

## Requirements

- Windows 10 or 11.
- PHP 8.1 or newer, or the PHP runtime bundled with the school program
  (`C:\Program Files\Hadaba Al-Ahram School\runtime\php\php.exe`), or a package
  built with `--with-php`.
- MySQL 8 / MariaDB 10.6+ or PostgreSQL 13+ — the same database the school
  program uses.

## Safety model

- Loopback-only web server and a runtime check that rejects any request whose
  `Host` header is not `127.0.0.1`, `localhost`, or `::1`.
- Content-Security-Policy `default-src 'none'; script-src 'self'`, no inline
  JavaScript, no remote fonts or images.
- CSRF token on every state-changing form; `SameSite=Strict` session cookie.
- Restricted database account: named columns on `users`, the recovery tables,
  and nothing else. `UPDATE username` is explicitly denied.
- Cards are 140-bit random values; only a SHA-256 lookup digest and a bcrypt
  hash are stored. IP addresses in the audit trail are keyed hashes.
- Five failed attempts per 15 minutes per address, with a cooldown.
- Atomic reset: row lock, transaction, rollback on any failure, credential
  rotation, and session-epoch bump.

## Tests

```powershell
php tests\run.php
```

The suite creates a disposable database, installs the same SQL a school
installs, and exercises issue / verify / reset / replay / throttle /
concurrency / least-privilege. It drops the database afterwards. Exit codes:
`0` pass, `1` fail, `2` blocked (no database).

## Building a distributable

```powershell
php bin\build-recovery-center.php
php bin\build-recovery-center.php --with-php="C:\Program Files\Hadaba Al-Ahram School\runtime\php\php.exe"
```

Output lands in `dist/` as a folder, a ZIP, `checksums.txt`, and `build.json`.
The real `config/config.php` and `storage/` are never included.

## Documentation

- [Manager Quick Guide](documentation/Manager-Quick-Guide.md) — Arabic first
- [System Owner Setup](documentation/System-Owner-Setup.md)
- [Technical Deployment Guide](documentation/Technical-Deployment-Guide.md)
- [Troubleshooting Guide](documentation/Troubleshooting-Guide.md)

Version: see [`VERSION`](VERSION).
