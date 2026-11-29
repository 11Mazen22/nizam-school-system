# Technical Deployment Guide — Nizam Admin Recovery Center

Audience: the technician who deploys, audits, or supports the tool. The manager
does not need this document.

Version: see `VERSION`. Minimum PHP: 8.1.

---

## 1. Design in one page

```text
Browser (this computer)
   │  http://127.0.0.1:8765
   ▼
PHP built-in server (router.php → index.php)
   │  loopback Host guard, CSP, CSRF, Strict session cookie
   ▼
NizamRecovery\Engine
   │  KeyFormat → PasswordPolicy → Throttle → Audit → RecoveryEngine
   ▼
PDO (restricted login)
   │
   ├── users            SELECT named columns, UPDATE password/lock/epoch
   ├── roles            SELECT code only
   ├── user_recovery_keys
   ├── recovery_events
   └── recovery_attempts
```

No framework, no Composer dependency, no remote asset, no JavaScript except one
local file. The same code runs on MySQL and PostgreSQL.

---

## 2. File layout

```text
recovery-center/
  app/
    bootstrap.php          constants, autoloader, loopback guard
    index.php              all web routes
    router.php             built-in-server router
    Support/Config.php     config reader + host guard
    Support/Db.php         PDO factory, boolean/timestamp literals
    Support/Http.php       session, CSRF, CSP, redirects, client IP
    Support/Lang.php       Arabic default, English optional
    Engine/KeyFormat.php   generate / normalize / format / checksum
    Engine/PasswordPolicy.php
    Engine/Throttle.php    5 failures / 15 minutes
    Engine/Audit.php       append-only, hashed IP
    Engine/RecoveryEngine.php
    UI/View.php            page rendering + escaping
    UI/layout.php
    UI/pages/*.php
    assets/app.css, app.js, favicon.svg
    data/common-passwords.txt
    lang/ar.php, en.php
  bin/
    provision.php          owner CLI
    build-recovery-center.php
  config/
    config.example.php     template, no secrets
  setup/
    install.php            one-time setup
    verify.php             readiness checks
    install-recovery-schema.sql
    install-recovery-schema-pg.sql
    grants-mysql.sql, grants-postgres.sql
    configure-recovery.ps1
    install-recovery-center.ps1
    uninstall-recovery-center.ps1
  tests/run.php
  documentation/
  launch.ps1, stop.ps1, RecoveryCenter.cmd, Stop-RecoveryCenter.cmd
  VERSION
```

`config/config.php` and `storage/` are runtime-only and are excluded from the
build. They are also ignored by the repository.

---

## 3. Routes

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/` | Choose: forgot username / password / both |
| GET | `/recover?op=username\|password\|both` | Card entry |
| POST | `/verify` | Verify card, create 15-minute flow in session |
| GET | `/verified` | Show resolved account; password form unless `op=username` |
| POST | `/reset` | Atomic reset + replacement card |
| GET | `/done` | Show replacement card once |
| POST | `/done/ack` | Mark replacement card delivered |
| GET | `/help` | Non-technical help and support details |
| GET | `/setup` | First-run instructions when config is missing |
| GET | `/health` | Launcher probe; no secret |

State-changing routes require a CSRF token. `/verify` regenerates the session
ID on success; `/reset` regenerates it again before showing the replacement.

---

## 4. Database contract

### 4.1 Objects

- `user_recovery_keys` — one active row per account (`active_slot = 1`), any
  number of revoked rows (`active_slot = NULL`). Columns include
  `key_prefix`, `key_digest` (SHA-256, ascii_bin), `key_hash` (bcrypt),
  `created_by`, `expires_at`, `revoked_at`, `revoked_by`, `last_used_at`,
  `last_used_ip`, `use_count`, `delivered_at`.
- `recovery_events` — append-only audit: event type, success flag, user,
  key prefix, hashed IP, request reference, tool version.
- `recovery_attempts` — throttle window: hashed IP, timestamp, success flag.
- `users` columns used: `id`, `username`, `password_hash`, `full_name`,
  `role_id`, `is_active`, `failed_attempts`, `locked_until`, `session_epoch`,
  `must_change_password`.
- `roles.code` — eligibility check.

### 4.2 Migrations

- MySQL: `database/migrations/065_recovery_system.sql`,
  `database/migrations/066_recovery_center.sql`.
- PostgreSQL: `database/migrations-pg/065_recovery_system.sql`,
  `database/migrations-pg/066_recovery_center.sql`; the PG manifest lists both.
- Standalone install: `setup/install-recovery-schema.sql` (MySQL) or
  `setup/install-recovery-schema-pg.sql` (PostgreSQL). These are idempotent and
  never drop or truncate account rows.

Applying 066 twice is not necessary: the application's migration runner records
each file, and the standalone `setup/install-recovery-schema.sql` is written to
be safe to re-run (it checks each column and uses `IF NOT EXISTS`). If you
bypass both and execute `066_recovery_center.sql` twice by hand, the second run
fails on the existing `delivered_at` column; that is a harmless “already
applied” error, not data loss.

### 4.3 Grants

`setup/grants-mysql.sql` and `setup/grants-postgres.sql` are the source of
truth. They grant:

- `SELECT (id, username, password_hash, full_name, role_id, is_active,
  failed_attempts, locked_until, session_epoch, must_change_password)` on
  `users`;
- `SELECT (id, code)` on `roles`;
- full DML on the three recovery tables;
- nothing else.

`UPDATE users.username` is deliberately not granted. `setup/verify.php`
attempts it and expects a privilege error, then rolls back.

---

## 5. Security controls

| Control | Implementation |
| --- | --- |
| Binding | `php -S 127.0.0.1:<port>` only |
| DNS rebinding | `Config::hostIsLoopback()` rejects any other `Host` |
| Clickjacking | `frame-ancestors 'none'` via CSP |
| XSS | `View::e()` on every interpolation; no inline script |
| CSP | `default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'` |
| CSRF | random token in session, `hash_equals` |
| Session | `HttpOnly`, `SameSite=Strict`, `Secure` when HTTPS, strict mode, ID rotation |
| Enumeration | invalid / expired / revoked / wrong account are one response |
| Timing | a dummy bcrypt hash is verified on a miss |
| Throttle | 5 failures / 15 minutes per address, DB-backed |
| Audit | append-only; IP is HMAC-SHA-256 with `security.pepper` |
| Secrets | config outside document root, ACL-restricted; no secret in logs |
| Credential rotation | every reset revokes the used card and mints a new one |
| Session invalidation | `session_epoch = session_epoch + 1` |
| Least privilege | named-column grants; forbidden update tested |

---

## 6. Reset sequence (why it is safe)

1. `verify()` resolves the card without consuming it and records an attempt.
2. `reset()` begins a transaction and locks the key row with `FOR UPDATE`.
3. It re-checks active / revoked / expiry / bcrypt inside the lock.
4. It checks the role and active flag again.
5. It validates the password against policy, including the account's real
   username and full name and the current hash (reuse).
6. It updates `users` (hash, counters, lock, forced-change flag, epoch) and
   requires exactly one affected row.
7. It marks the used card revoked and requires exactly one affected row.
8. It inserts the replacement card.
9. It writes the audit event and commits.
10. Any failure rolls back the whole transaction.

Concurrent resets: the second transaction fails the `active_slot = 1` check and
returns “invalid”, leaving the first winner's password and card in place.

---

## 7. Password and card formats

### Card

```text
NZM-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-C
```

- 7 groups of 4 payload characters = 28 characters = 140 bits.
- Alphabet excludes ambiguous characters; `O/0`, `I/1`, `U/V` are normalised.
- Last character is a checksum.
- Lowercase, spaces, and missing dashes are accepted.
- The application (`App\Services\RecoveryKeyService`) and the kit
  (`NizamRecovery\Engine\KeyFormat`) are parity-tested in
  `tests/recovery-center.php`.

### Password

- 12–200 characters, counted with `mb_strlen`.
- No forced character classes.
- Rejected: empty, too short/long, mismatch, current password, common list,
  repeated character, ascending/descending sequence, username or name token.

The kit's list is the same list the application ships, so both sides make the
same decision.

---

## 8. Build and release

```powershell
php bin\build-recovery-center.php
php bin\build-recovery-center.php --with-php="C:\Program Files\Hadaba Al-Ahram School\runtime\php\php.exe"
php bin\build-recovery-center.php --out="D:\packages"
```

Creates:

```text
dist/NizamRecoveryCenter-<version>/
dist/NizamRecoveryCenter-<version>.zip
dist/NizamRecoveryCenter-<version>/checksums.txt
dist/NizamRecoveryCenter-<version>/build.json
```

Guarantees:

- no `config/config.php`;
- no `storage/`;
- checksums sorted and SHA-256;
- ZIP verified to contain `checksums.txt` and no config;
- optional bundled `runtime/php`.

Verify a copied package:

```powershell
Get-FileHash .\NizamRecoveryCenter-1.0.0.zip -Algorithm SHA256
# compare with the hash you published out of band
```

Inside the unpacked folder, compare `checksums.txt` with the files.

---

## 9. Test matrix

```powershell
php tests\run.php                    # kit contract, disposable DB
php ..\..\tests\recovery-center.php  # repository parity + real schema
php setup\verify.php                 # this installation
```

The kit suite covers:

- schema installation and readiness;
- 200 unique cards, shape, checksum, normalisation;
- issue / reissue revokes previous;
- role and active-account gates;
- verify does not consume;
- policy refusals leave card and password untouched;
- atomic reset, real `password_verify`, epoch bump, lock clearing;
- used card revoked, exactly one replacement, replacement works;
- no plaintext card or password in any table;
- audit rows and hashed IPs;
- replay rejected;
- two concurrent resets: one wins;
- row-lock timeout: storage error, no partial write, card still active;
- expired / revoked cards;
- throttle after five failures, per-address budget;
- grants and schema hygiene;
- loopback guard and CSP.

The repository test adds:

- every packaged file exists;
- Arabic and English key parity;
- no inline script, no remote asset, no hard-coded card;
- launcher loopback binding;
- card/password parity with the application services;
- migration 066 exists in both trees and in the PG manifest;
- the engine runs against the full migrated MySQL schema, not just the kit's
  own SQL.

---

## 10. Deployment topologies

### A. Same computer as the school program (normal)

- School program: `http://127.0.0.1:8099` (packaged) or Apache.
- Center: `http://127.0.0.1:8765`.
- Both point at `127.0.0.1:3319/nizam`.
- One site code.

### B. Owner's laptop, school database reachable on the LAN

Not supported by default. The center binds to loopback on the owner's laptop,
but the database host would be a LAN address. If you need this, use a VPN or a
local replica and document it; do not expose the center's web port.

### C. PostgreSQL

Set `driver => 'pgsql'`, use `install-recovery-schema-pg.sql` and
`grants-postgres.sql`. The engine uses emulated prepares for PG because the
same named placeholder may appear twice in one statement.

### D. Multiple school databases on one server

One center configuration per database. The site code is the guard. Do not
reuse a `config/config.php` between them.

---

## 11. Operational limits

- The center is a local tool, not a public service. There is no TLS because
  traffic never leaves the loopback interface. If you put a reverse proxy in
  front, you own TLS, authentication, and the risk.
- The replacement card is shown once and kept only in the PHP session until
  the success page acknowledges it. A power loss between reset and
  acknowledgement leaves an active but undelivered card; `provision.php
  undelivered` lists it and the owner reissues.
- The audit trail is append-only for the tool. A database administrator can
  still alter it; protect the database account.
- The tool does not enforce 2FA, SMS, or email. The card is the second factor.
- Card expiry is optional (`--days`); a card with no expiry is valid until
  revoked or used.

---

## 12. Troubleshooting quick reference

| Symptom | Likely cause | Action |
| --- | --- | --- |
| `PHP was not found` | no runtime on PATH and no bundled PHP | install the school program or set `RC_PHP` |
| `config/config.php was not created` | installer aborted | read the installer output; fix DB credentials |
| Health says `configured:false` | config missing/incomplete | run `setup\configure-recovery.ps1` |
| Health says `schema:false` | 065/066 not applied | run `setup\install.php` or the migrations |
| Every card invalid | wrong database, or card already used | compare site codes; issue a new card |
| `Access denied` for `nizam_recovery` | grants not applied or password changed | re-run grants and update config |
| `UPDATE command denied` during verify | grants are too narrow for the schema | apply the current `grants-*.sql` |
| Page shows “no active code” on `/recover` | operator code pasted on the card page | use `/setup/recover-admin` for operator codes |
| Ports 8765–8774 busy | another copy or service | stop the old copy; free a port |

Full guide: [`Troubleshooting-Guide.md`](Troubleshooting-Guide.md).

---

## 13. Change control

Any change to `KeyFormat`, `PasswordPolicy`, the schema, or the grants is a
security change. Run all three test commands, rebuild the package, publish new
checksums, and update this guide and `VERSION`.
