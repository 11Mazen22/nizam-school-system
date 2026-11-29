# Account Recovery — Architecture

**Status:** implemented in the working tree; not committed, not deployed.
**Scope:** the in-application recovery flow, the standalone Admin Recovery
Center, the shared data model, and the security boundaries between them.
**Last evidence run:** 2026-11-26, in `I:\Nizam-School-System`.

---

## 1. Two products, one credential

Nizam has two ways to restore an account, built on the same card format and
the same recovery tables:

| Product | Who uses it | Where it runs | Accepts |
| --- | --- | --- | --- |
| In-application recovery | any account holder, guided by an administrator | school program `/recover` | Recovery Card |
| Standalone Admin Recovery Center | manager/owner, with no terminal | local `127.0.0.1:8765` | Recovery Card |
| Operator-code path | technician/owner with server access | school program `/setup/recover-admin` | 20-character one-time code |

The card is the default because it needs no SMS, no email, no second device,
and no programming knowledge. The operator code is the emergency fallback when
the card is lost and the owner still controls the server.

---

## 2. Component map

### 2.1 Shared data model

```
users
  id, username, password_hash, full_name, role_id, is_active,
  failed_attempts, locked_until,
  session_epoch,            -- bump invalidates every signed-in session
  must_change_password      -- forced change after an assisted reset

user_recovery_keys
  id, user_id, key_prefix, key_digest (SHA-256), key_hash (bcrypt),
  active_slot (1 | NULL), created_by, expires_at,
  revoked_at, revoked_by, last_used_at, last_used_ip,
  use_count, delivered_at

recovery_events              -- standalone center, append-only
  event_type, user_id, key_prefix, success,
  ip_hash (HMAC-SHA-256), reference (32 chars), tool_version, created_at

recovery_attempts            -- standalone center, throttle
  ip_hash, succeeded, attempted_at

recovery_console_tokens      -- optional API mode, one active slot
  slot_id=1, token_digest, token_hash, issued_at, expires_at, used_at

admin_recovery_tokens        -- operator codes, one active slot
  slot_id=1, user_id, token_digest, token_hash, issued_at, expires_at, used_at
```

Invariants:

- at most **one** `active_slot = 1` row per user (unique `(user_id, active_slot)`
  plus MySQL's NULL-distinct rule);
- no table stores a card, operator code, console token, or password in
  plaintext;
- `recovery_events` is append-only for the tool account;
- `session_epoch` only ever increases;
- the reset transaction is the only writer of a new password.

### 2.2 In-application components

| File | Responsibility |
| --- | --- |
| `database/migrations/065_recovery_system.sql` | account columns, cards, console token |
| `database/migrations/066_recovery_center.sql` | delivery marker, audit, throttle |
| `app/Services/PasswordPolicyService.php` | one password policy for every reset path |
| `app/Services/RecoverySettingsService.php` | site code, allowed roles, policy switches |
| `app/Services/RecoveryKeyService.php` | generate / normalize / format / checksum / digest |
| `app/Services/AssistedRecoveryService.php` | administrator-issued temporary password |
| `app/Services/RecoveryConsoleTokenService.php` | optional API token lifecycle |
| `app/Services/RecoveryConsoleKitService.php` | portable-kit configuration and packaging |
| `app/Controllers/RecoveryController.php` | `/recover`, username reveal, card reset |
| `app/Controllers/PasswordController.php` | forced/voluntary password change |
| `app/Controllers/UserController.php` | issue/revoke card, assisted reset |
| `app/Controllers/SetupController.php` | `/setup/recover-admin` operator-code path |
| `app/Controllers/RecoveryConsoleApiController.php` | `/recovery-console/api` |
| `views/recovery/*` | card form, verified account, success card |
| `public/assets/js/recovery-card.js` | card formatting/printing, no inline script |

Routes:

```
GET  /recover
POST /recover/username
POST /recover/reset
GET  /setup/recover-admin
POST /setup/recover-admin
POST /setup/recover-admin/reset
GET  /password/change
POST /password/change
POST /users/{id}/reset-password
POST /users/{id}/recovery-card
POST /users/{id}/recovery-card/revoke
POST /recovery-console/api
```

`/recover` is public by design: the card is the authentication factor. It is
rate-limited and audited, and it cannot enumerate accounts.

### 2.3 Standalone Center components

| File | Responsibility |
| --- | --- |
| `app/bootstrap.php` | constants, autoloader, loopback Host guard |
| `app/index.php` | routes: `/`, `/recover`, `/verify`, `/verified`, `/reset`, `/done`, `/done/ack`, `/help`, `/setup`, `/health` |
| `app/Support/Config.php` | config reader, `hostIsLoopback()` |
| `app/Support/Db.php` | PDO factory, MySQL/PG boolean and timestamp literals |
| `app/Support/Http.php` | session, CSRF, CSP, redirects, client IP |
| `app/Support/Lang.php` | Arabic default, English optional |
| `app/Engine/KeyFormat.php` | duplicate of the application's card format |
| `app/Engine/PasswordPolicy.php` | duplicate of the application's policy |
| `app/Engine/Throttle.php` | 5 failures / 15 minutes |
| `app/Engine/Audit.php` | append-only events, HMAC IP |
| `app/Engine/RecoveryEngine.php` | verify / reset / issue / revoke / status / undelivered |
| `app/UI/*` | server-rendered pages, one local CSS/JS asset |
| `setup/*` | schema, grants, installer, verifier, Windows helpers |
| `bin/provision.php` | owner CLI |
| `bin/build-recovery-center.php` | folder + ZIP + checksums |

The Center has no Composer dependency, no framework, and no database driver
beyond `pdo_mysql` / `pdo_pgsql`.

---

## 3. Flows

### 3.1 Card reset (password forgotten)

```
manager            center / /recover         engine                 database
  │  open page           │                      │                       │
  │  choose op           │                      │                       │
  │  type card ─────────▶│ normalize, checksum  │                       │
  │                      │ verify ─────────────▶│ throttle check        │
  │                      │                      │ digest lookup ───────▶│
  │                      │                      │ bcrypt verify         │
  │                      │                      │ audit verified ──────▶│
  │◀─ show account ──────│                      │                       │
  │  new password ──────▶│ reset ──────────────▶│ BEGIN                 │
  │                      │                      │ SELECT ... FOR UPDATE │
  │                      │                      │ re-check state        │
  │                      │                      │ policy check          │
  │                      │                      │ UPDATE users          │
  │                      │                      │ revoke used card      │
  │                      │                      │ INSERT replacement    │
  │                      │                      │ audit reset_ok        │
  │                      │                      │ COMMIT                │
  │◀─ replacement card ──│                      │                       │
  │  acknowledge ───────▶│ mark delivered ─────▶│ UPDATE delivered_at   │
```

### 3.2 Username forgotten

The same verification, but the flow stops after showing the resolved username
and full name. The card is **not** consumed, so the manager can still use it
for a password reset. The 15-minute session flow holds the verified card.

### 3.3 Both forgotten

Username is revealed first, then the same card authorises the password reset.

### 3.4 Operator code (emergency)

```
owner shell: php bin/recover-admin.php
  → chooses an account (or --id)
  → one active row in admin_recovery_tokens
  → prints 20-char code, database target, site code, 60-minute TTL

browser: /setup/recover-admin
  → code + new password
  → row-locked transaction: verify, update password, bump epoch,
    clear lock, delete token
```

The CLI can issue; the web page can only consume. The code is not a card and
the card page does not accept it.

### 3.5 Assisted reset (administrator helps a signed-in user)

`POST /users/{id}/reset-password` sets a temporary password and
`must_change_password = 1`. The user must replace it at next sign-in through
`/password/change`. Permission: `users.manage`.

---

## 4. Credential format

```
NZM-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-XXXX-C
```

- `NZM` prefix.
- 7 groups × 4 payload characters = 28 characters = 140 bits.
- Final character = checksum.
- Alphabet excludes look-alikes; `O/0`, `I/1`, `U/V` are normalised.
- Input accepts lowercase, spaces, and omitted dashes.
- `PAYLOAD_LENGTH = 28` in both `App\Services\RecoveryKeyService` and
  `NizamRecovery\Engine\KeyFormat`.
- The two implementations are parity-tested on 300 generated cards plus
  malformed, lowercased, spaced, look-alike, short, long, and non-ASCII input.

Storage:

- `key_digest = SHA-256(normalized)` — fast lookup, safe because the input has
  140 bits of entropy;
- `key_hash = password_hash(normalized, PASSWORD_DEFAULT)` — defence in depth;
- `key_prefix` — display only, never sufficient to authenticate.

---

## 5. Password policy

Shared rules (application and Center):

- 12–200 characters, `mb_strlen`;
- mismatch rejected;
- reuse of the current hash rejected;
- common-password block list rejected;
- repeated single character and ascending/descending sequences rejected;
- username and full-name tokens rejected, with Arabic normalisation
  (hamza, ya/alif maqsura, ta marbuta, Arabic-Indic digits).

The Center ships the same block list as the application, so the two make the
same decision. This is tested directly.

---

## 6. Atomicity and concurrency

The reset is a single transaction:

1. `SELECT ... FOR UPDATE` on the card row joined to the user and role.
2. Re-check active, revoked, expiry, bcrypt, role, active flag.
3. Validate policy against the account's real username/full name/current hash.
4. `UPDATE users` and require exactly one row.
5. Revoke the used card and require exactly one row.
6. Insert the replacement card.
7. Insert the audit event.
8. `COMMIT`.

Any failure rolls back. A lock timeout returns a storage error and leaves both
the password and the card unchanged. Two concurrent resets: one commits, the
other sees `active_slot` no longer `1` and returns “invalid”.

This is proven in `resources/recovery-center/tests/run.php`:

- deliberate row lock with a second connection → storage error, unchanged
  password, card still active;
- two racing resets → exactly one winner, one replacement card.

---

## 7. Crash-safe replacement delivery

A replacement card exists in plaintext only in the server-side PHP session
between the reset commit and the success screen acknowledgement.

- The database stores digest + bcrypt only.
- If the browser dies before the success screen, the card is active but
  undelivered.
- `provision.php undelivered` lists accounts in that state.
- The owner reissues; plaintext is never recovered from the database.
- `delivered_at` records that the manager actually saw the card.

This is a deliberate trade-off: availability of the old card is sacrificed to
avoid storing a second credential in the database.

---

## 8. Security boundaries

| Boundary | Control |
| --- | --- |
| Network | bind `127.0.0.1`; runtime rejects non-loopback `Host` |
| Browser | CSP `default-src 'none'; script-src 'self'`; no inline JS; no remote asset |
| Forms | CSRF token, `hash_equals`, POST only for changes |
| Session | `HttpOnly`, `SameSite=Strict`, strict mode, ID rotation on verify and reset |
| Database | dedicated login, named-column grants, no `UPDATE username`, no `ALL PRIVILEGES` |
| Enumeration | invalid / expired / revoked / unknown are one response |
| Timing | dummy bcrypt on a miss |
| Brute force | 5 failures / 15 minutes, database-backed |
| Audit | append-only, hashed IP with a config pepper, 32-char request reference |
| Secrets | config outside document root, ACL-restricted, excluded from builds |
| Errors | generic page, technical detail only in the local log |

The Center is local-only, so there is no TLS. Putting it behind a reverse proxy
would move those responsibilities to the operator and is not supported by
default.

---

## 9. Database portability

- MySQL / MariaDB: native prepares. A named placeholder may not be reused in
  one statement; the engine uses distinct names.
- PostgreSQL: emulated prepares, so repeated placeholders are allowed.
- Booleans: `Db::bool()` / `Db::falseLiteral()` normalise `0/1`, `t/f`.
- Timestamps: `Db::timestamp()` emits the driver-appropriate literal.
- Migrations exist in both trees; the PG manifest lists 066.
- `tests/schema-parity.php` (32 checks) and `tests/postgres-parity.php`
  (60 checks) pass.

---

## 10. Deployment topologies

**Normal:** school program and Center on the same computer, both pointing at
`127.0.0.1:3319/nizam`.

**Owner laptop:** only if the database is reachable through a private tunnel.
The Center still binds to loopback; the database connection may cross the
tunnel. Do not expose the Center's port.

**PostgreSQL:** `driver => 'pgsql'`, PG schema and grants, emulated prepares.

**Multiple databases:** one configuration per database. The site code is the
human guard; a card is valid only in the database that issued it.

---

## 11. Limitations and non-goals

- No SMS, email, TOTP, or hardware key. The printed card is the second factor.
- No universal master code, default password, or hidden account.
- The Center recovers only roles in `security.allowed_roles` (default
  `admin`, `owner`, `principal`, `director`). The school program's `/recover`
  covers every account.
- The card is shown once; losing the replacement requires owner reissue.
- No remote administration, no cloud dependency, no telemetry.
- Migration 066 must be applied to a database before the Center can use
  `delivered_at`, `recovery_events`, and `recovery_attempts`. The in-app card
  flow still works on 065 alone.

---

## 12. File-by-file evidence

| Claim | Evidence |
| --- | --- |
| Card format parity | `tests/recovery-center.php`, 300-case parity block |
| Policy parity | `tests/recovery-center.php`, 13-case parity block |
| Atomic reset | `resources/recovery-center/tests/run.php`, “The atomic reset”, “Replay and races” |
| Throttle | `resources/recovery-center/tests/run.php`, “Throttling” |
| Least privilege | `resources/recovery-center/setup/verify.php`, grants checks |
| No plaintext | `resources/recovery-center/tests/run.php`, `plaintextLeak()` |
| Loopback + CSP | `tests/recovery-center.php`, packaged-file checks |
| In-app recovery | `tests/account-recovery.php`, 38 checks |
| Schema parity | `tests/schema-parity.php` 32/0; `tests/postgres-parity.php` 60/0 |
