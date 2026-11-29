# Troubleshooting Guide — Nizam Admin Recovery Center

Start with the symptom. Each section names the likely cause and the smallest
safe fix. Never “fix” a recovery problem by editing a password hash by hand,
disabling a check, or granting `ALL PRIVILEGES`.

---

## 0. Three different recovery paths

Most confusion comes from mixing these up:

| Path | Accepts | Where |
| --- | --- | --- |
| Recovery Card | `NZM-XXXX-...-C` (28 payload chars) | Standalone Center, or school program `/recover` |
| Operator code | `XXXX-XXXX-XXXX-XXXX-XXXX` (20 chars, 60 min) | School program `/setup/recover-admin` only |
| Owner CLI | — | `php bin/recover-admin.php` (issues operator codes) |

A Recovery Card typed into `/setup/recover-admin` will fail. An operator code
typed into a card field will fail with **“لا يوجد رمز نشط على الخادم الآن”** on
the school program's `/recover` page. That message means “I looked for a card
in this database and found none”, not “the server is broken”.

---

## 1. “لا يوجد رمز نشط على الخادم الآن” on `/recover`

This is the **school program's** page, not the standalone Center.

Possible causes, in order of likelihood:

1. **You pasted an operator code into the card field.** The operator code from
   `php bin/recover-admin.php` belongs on `/setup/recover-admin`. The card page
   accepts only `NZM-...`.
2. **The page and the CLI use different databases.** The credential was
   written to the database the *CLI* points at. The browser may be connected to
   another database (a copy, a staging tree, the installed program, a test
   instance).
3. **The card belongs to a different school database.** A card is not global.
4. **The card was already consumed or revoked.** A reset mints a replacement;
   the old card is dead immediately.

Diagnose:

```powershell
# What database does the running application use?
Get-Content 'C:\ProgramData\HadabaSchool\config\config.php'

# What does the CLI think it is using? It now prints the target and site code.
php bin\recover-admin.php --list

# What does the center see?
runtime\php\php.exe bin\provision.php health
```

Compare the **site code** shown by the page and the site code printed by the
CLI/center. If they differ, stop and point both at the same host/port/database.

Correct paths:

- Card → `/recover` or the standalone Center.
- Operator code → `/setup/recover-admin`.

---

## 2. The Center says every card is invalid

- **Wrong database**: compare the site code on the Center with *Settings →
  Security*. Different code = different database.
- **Card already used**: the replacement card is the only valid one. Use the
  newest card.
- **Card revoked**: `provision.php revoke` invalidates it.
- **Card expired**: `provision.php status <username>` shows `expires_at`.
- **Typo**: the tool forgives case, spaces, dashes, and `O/0`, `I/1`, `U/V`,
  but not a wrong character or a missing group.

Check:

```powershell
runtime\php\php.exe bin\provision.php status <username>
runtime\php\php.exe bin\provision.php list
```

---

## 3. “محاولات كثيرة” / throttled

Five failed attempts in 15 minutes per address trigger a cooldown. The page
shows the remaining minutes.

- Wait, then try the **newest** card.
- A successful verification clears the budget for that address.
- Do not restart the center to bypass it: the counter is in the database.
- If the database clock is wrong, the window behaves oddly; fix the clock.

The throttle is per `REMOTE_ADDR`. A proxy that rewrites the address changes
the budget. Do not put a proxy in front of this tool.

---

## 4. “الحساب غير نشط” / inactive

The account is disabled in the school program (`users.is_active = 0`). The
Center will not override that. Re-enable the account in the school program
first, then recover.

## 5. “هذا الحساب ليس من حسابات الإدارة” / not eligible

The card belongs to a role outside `security.allowed_roles` (default `admin`,
`owner`, `principal`, `director`). Use the school program's `/recover`, which
handles any account, or add the role deliberately in `config/config.php` and
re-run `setup\verify.php`.

---

## 6. “المركز غير مهيأ” / setup required

`config/config.php` is missing or incomplete.

```powershell
powershell -ExecutionPolicy Bypass -File setup\configure-recovery.ps1
```

If the file exists but the database is unreachable, the Center says
“unavailable”, not “setup”. Check the DB host/port and that the service is
running.

---

## 7. PHP not found

The launcher looks for:

1. `RC_PHP`;
2. `<package>\runtime\php\php.exe`;
3. `C:\Program Files\Hadaba Al-Ahram School\runtime\php\php.exe`;
4. `php.exe` on `PATH`.

If none exists, install the school program or a PHP 8.1+ runtime, or build a
package with `--with-php`. Set `RC_PHP` to the full path of `php.exe` as a last
resort.

---

## 8. Port already in use

The launcher tries `8765–8774`. If all are busy:

```powershell
powershell -ExecutionPolicy Bypass -File stop.ps1
Get-NetTCPConnection -LocalPort 8765,8766,8767 -ErrorAction SilentlyContinue
```

Stop the stale copy, then start again. The running port is in
`storage/server.port`.

---

## 9. Database access denied

```text
SQLSTATE[HY000] [1045] Access denied for user 'nizam_recovery'
```

- The restricted password changed in the database but not in
  `config/config.php`.
- The grants were not applied.
- The login was created for a different host (`localhost` vs `127.0.0.1`).

Fix: re-run `setup/grants-mysql.sql` / `grants-postgres.sql` as the database
administrator, update `config/config.php`, then run `setup\verify.php`.

Do **not** switch the Center to `root`. The least-privilege account is part of
the design.

---

## 10. `UPDATE command denied` during verify

The grants are older than the schema (for example, `session_epoch` or
`must_change_password` was added later). Apply the current grants file and run
verify again. The verify step performs the forbidden `UPDATE username` inside a
transaction and rolls it back; a failure there is expected, a failure on
`UPDATE users ... password_hash` is not.

---

## 11. Replacement card was lost

The replacement is shown once and is not recoverable from the database. The old
card is already revoked. Options:

1. If the manager is still signed in, change the password from the school
   program's own password screen (no card needed).
2. Otherwise the owner issues a new card:

   ```powershell
   runtime\php\php.exe bin\provision.php issue <username>
   ```

3. If the success page was never seen, the undelivered card is listed by:

   ```powershell
   runtime\php\php.exe bin\provision.php undelivered
   ```

   Reissue that account; do not try to recover the plaintext.

---

## 12. “The new password does not work in the school program”

- The reset updates `users.password_hash` with `password_hash(PASSWORD_DEFAULT)`.
  The school login uses `password_verify()`, so it must match.
- If it does not, confirm the Center and the school program use the **same
  database** (site code again).
- Confirm the account was not re-locked after the reset by repeated failed
  logins; the reset clears the counter and lock, but later failures can set
  them again.
- If `must_change_password` was set by an assisted reset, the school program
  will ask for a new password at first sign-in. That is expected.

---

## 13. Arabic text looks wrong / layout broken

- The Center defaults to Arabic RTL; English is a session-only option.
- If the page shows boxes, the bundled font or CSS was not copied. Re-copy the
  package and keep `app/assets/`.
- No page loads a remote font or image; an offline machine is supported.
- The layout is tested at 360, 768, 1024, 1366, and 1920 pixels in RTL and
  LTR.

---

## 14. “Nothing happens when I double-click RecoveryCenter.cmd”

- Windows may block the script. Right-click → *Run with PowerShell*, or run:

  ```powershell
  powershell -ExecutionPolicy Bypass -File launch.ps1
  ```

- Check `storage/php-error.log`.
- Check Windows Defender / antivirus did not quarantine `php.exe`.
- Confirm the folder is not read-only; the tool writes `storage/server.pid`.

---

## 15. Audit and evidence

```powershell
runtime\php\php.exe bin\provision.php audit --limit=50
```

Rows show event type, time, account, key prefix, hashed IP, and a 32-character
request reference. They never contain a card, a password, or a raw IP.

To correlate a manager's report with an event, use the time and the account.
If the pepper was rotated, older IP hashes no longer match new ones; that is
intentional.

---

## 16. When to stop and escalate

Stop and call the owner/technician if:

- the site codes differ and you cannot determine which database is live;
- `setup\verify.php` fails on schema or least privilege;
- the database administrator password is unknown;
- the database is a production copy you did not expect;
- you are tempted to edit `users.password_hash`, disable a check, or grant
  broader privileges.

Never “test” on a real manager account. Use a dedicated test account and
revoke its card afterwards.
