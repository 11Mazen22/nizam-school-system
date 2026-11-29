# Security review — OWASP ASVS 5.0 mapping

**Scope:** the Nizam school system as it exists in this repository: PHP 8.2
application, MySQL/MariaDB and PostgreSQL schemas, the bundled browser assets,
the document/upload pipeline, authentication and session handling, and the
backup/restore engine.

**Method:** source reading of every security-relevant class, plus executable
checks that fail the build. This is an engineering self-assessment against the
areas of OWASP ASVS 5.0, not a certification. Each row says where the control
lives and how it was exercised. Where a control does not apply to this
application, that is stated rather than invented.

**Date:** 27 November 2026, working tree at `cf4a53f` plus uncommitted work.

## 1. Executable evidence

| Check | Command | Result |
|---|---|---|
| Upload, traversal, SQL binding, credential storage | `php tests/security-sweep.php` | **23 passed, 0 failed** |
| HTTP headers, cookie flags, stored/reflected XSS, IDOR, upload spoofing, CSRF | `php tests/http/run.php` | 42 new security assertions in the security block (11 headers/cookie, 9 XSS, 10 IDOR, 12 upload) alongside the suite's 18 CSRF 419 assertions and 52 authorization 403 assertions |
| Cross-account authorization and cross-child isolation in a real browser | `node tools/dev/qa-visual.js` | **1785 checks, 0 failures**; guardian, teacher, learner, affairs officer and administrator each exercised against the other's records |
| PHP dependency advisories | `composer audit --locked` | **No security vulnerability advisories found** |
| Node dependency advisories | `npm audit --omit=dev` | **0 vulnerabilities** (Playwright is a development-only tool and is not part of a release) |

The security sweep is wired into `npm test` immediately after
`tests/roles-governance.php`, so it cannot be skipped silently.

## 2. Chapter mapping

### V1 — Encoding and sanitization

| Control | Where | Evidence |
|---|---|---|
| All dynamic output HTML-escaped | `e()` in `app/helpers/functions.php`; used by every view | Stored `<script>` in a student name is escaped on the list and the profile; the HTTP suite asserts the literal `&lt;script&gt;` and the absence of the tag |
| Markup-bearing input stored as text, never executed | Student create/edit path | `A name containing markup is accepted as text`; `The markup-bearing name is stored as a literal string` |
| Reflected query values escaped | Search and filter fields | `A search term is not reflected as executable markup` |
| CSV/Excel formula injection neutralised | `CsvExporter::cell()` prefixes `=`, `+`, `@` and a non-numeric `-` with an apostrophe | `tests/export-platform.php`: `Leading = is neutralised against formula injection` |
| No inline script; everything is a same-origin file | `Response::securityHeaders()` sends `script-src 'self'` | Suite: policy present, no `unsafe-inline` for scripts, `object-src 'none'` |

### V2 — Validation and business logic

| Control | Where | Evidence |
|---|---|---|
| Every write validated server-side | Controllers validate enums, dates, required fields, ownership before touching a repository | Per-module tests and the HTTP suite's invalid-input cases |
| State transitions enforced, not suggested | Services own the rules (finance periods, retention holds, improvement plans, drills, inspections, trips, correspondence) | Each module's test asserts the illegal transition is refused |
| Identifier tampering | `Request::paramInt()` and repository-bound ids; no raw id interpolated into SQL | IDOR assertions below |

### V3 — Web frontend security

| Control | Where | Evidence |
|---|---|---|
| Content-Security-Policy | `app/Response.php` | `default-src 'self'`, `script-src 'self'`, `object-src 'none'`, `base-uri 'self'`, `form-action 'self'`; asserted on a fresh response |
| Clickjacking | `X-Frame-Options: SAMEORIGIN` and `frame-ancestors 'self'` | Asserted |
| MIME confusion | `X-Content-Type-Options: nosniff` | Asserted |
| Referrer leakage | `Referrer-Policy: same-origin` | Asserted |
| Browser capability minimisation | `Permissions-Policy` denies microphone, geolocation and payment | Asserted |
| No third-party origin at runtime | No CDN, no remote font, no external script; assets are vendored | Offline check and the CSP itself |
| CSRF on every state change | `app/middleware/CsrfMiddleware.php`, `hash_equals()` over a 256-bit session token, POST body only | 18 assertions expect **419**; includes forged token, missing token, anonymous writes across 13 modules, and logout |

### V4 — API and web service

| Control | Where | Evidence |
|---|---|---|
| No public API surface | The application is server-rendered; there is no JSON API, no CORS allowance, no token endpoint | `public/index.php` route table: every route renders a page or a download |
| Replay of request tokens | `request_replays` only for the documented one-time links (recovery, downloads); ordinary forms use the session CSRF token | Retention test lists it as a disposable technical class |

*Not applicable:* OAuth, OIDC, self-contained bearer tokens.

### V5 — File handling

| Control | Where | Evidence |
|---|---|---|
| Type decided by bytes, not the browser's claim | `UploadService` uses `finfo`; OOXML packages are accepted only when `[Content_Types].xml` and the document folder really exist | PHP bytes named `.pdf`, HTML, SVG-with-script are refused (`invalid_type`); a real PDF named `shell.php` is stored as `.pdf` |
| Executable content neutralised | `text/plain` content is stored as `.txt`; no `.php`, `.js`, `.html`, `.svg` is ever written | `JavaScript content is neutralised to plain text, never stored as .js` |
| Images re-encoded | GD re-encode after MIME sniff and `getimagesize()` | `not_an_image` path in `UploadService` |
| Size caps | 2 MB images, 20 MB documents | `A document over the size limit is refused` (`too_large`) |
| Generated file names | 32 hex characters plus the sniffed extension, inside a per-type folder | `The stored name is random and carries the sniffed extension`; original name never part of the path |
| Path-like original names | Reduced to `basename()` and stripped of control characters; stored only as metadata | `../../outside.pdf` is recorded as `outside.pdf`, and no file appears outside the uploads directory |
| Traversal on read/delete | `UploadService::safeRelative()` refuses absolute paths, `..` segments and control characters before any filesystem call | `A traversal path cannot be read/deleted`; `An absolute path cannot be read/deleted`; sentinel file survives both attempts |
| Files outside the web root | `dataPath()/storage/uploads`, never `public/` | Suite: bytes exist under the private data path and not in the repository |
| Downloads are attachments | `Response::downloadFile()` sets `Content-Disposition: attachment`; inline is used only for re-encoded images with an explicit type | Document download assertions |

### V6 — Authentication

| Control | Where | Evidence |
|---|---|---|
| One-way password storage | `password_hash()` (bcrypt/argon2), verified with `password_verify()` | Sweep: every inspected account holds a `$2y$`/argon2 hash, never plaintext; a wrong password does not verify |
| Constant-time behaviour for unknown users | `AuthService` verifies against a dummy hash when no row exists | `AuthService::DUMMY_HASH` |
| Password policy | `PasswordPolicyService`: 12–200 characters, common-password block list, identity checks, no reuse of the current password | Password-change and recovery tests |
| Brute-force resistance | `LoginThrottleService`: per-account lockout plus an IP-wide threshold derived from the configured per-account limit; attempts recorded in `login_attempts` | Authentication tests; settings-driven limits |
| Second factor | `MfaService` (TOTP), challenge before the session is established | MFA enable/verify tests |
| No username enumeration | The same failure is returned whether the account exists or not | `AuthService::attempt()` returns `invalid` for both paths |
| Account recovery | Recovery card plus operator code, one-time and expiring; every use is audited and revokes older sessions through `session_epoch` | `tests/account-recovery.php`, `tests/recovery-center.php` |

### V7 — Session management

| Control | Where | Evidence |
|---|---|---|
| New session id on login | `session_regenerate_id(true)` in `AuthService` | Authentication path |
| Cookie flags | `SessionMiddleware`: `HttpOnly`, `SameSite=Lax`, `Secure` when the request arrived over HTTPS (directly or via `X-Forwarded-Proto`) | Suite asserts `HttpOnly` and `SameSite=Lax` on a first visit |
| Idle timeout | `SessionMiddleware::enforceIdleTimeout()` using `security.session_timeout_minutes` | Session tests |
| Logout | Session destroyed, CSRF-protected | `Logout without a CSRF token is rejected` |
| Revocation | `users.session_epoch` refuses stale sessions after a reset or administrative revoke | Role-guard revocation test |

### V8 — Authorization

| Control | Where | Evidence |
|---|---|---|
| Deny by default | `RoleGuardMiddleware`; a route with no permission still requires authentication | Zero-permission role is denied 17 module writes |
| Permission checked before the controller | Every route declares its code | 52 authorization assertions expect **403** |
| Portal identity from the session, never from the URL | `PortalController` resolves the learner/teacher/guardian from `$_SESSION['username']` | A foreign `student_id`, `teacher_id` or `guardian_id` is ignored |
| Cross-record access | Office screens require office permissions; portal screens require portal permissions | A parent cannot open `/students/{id}`, `/attendance`, `/finance` or an Executive document; a learner cannot open another learner's profile or a teacher workspace; a teacher cannot open the family portal or finance |
| Delegated Executive authority | `ExecutiveAuthorityMiddleware` accepts an approved, in-date delegation only | Delegation tests |
| Object-level checks inside services | Ownership and status checks run after the route gate | Each module's negative tests |

### V9 — Self-contained tokens

*Not applicable.* The application issues no JWT, no signed cookie payload and no
self-contained authorization token. The session id is an opaque server-side
handle.

### V10 — OAuth and OIDC

*Not applicable.* No federated login, no third-party identity provider.

### V11 — Cryptography

| Control | Where | Evidence |
|---|---|---|
| Randomness from the OS CSPRNG | `random_bytes()` for CSRF tokens, recovery codes, upload names, request-replay tokens | Source review |
| Password hashing | `password_hash()` with the platform default cost | Sweep |
| Timing-safe comparison | `hash_equals()` for CSRF and TOTP | `CsrfMiddleware`, `MfaService` |
| No home-grown cipher | Nothing in the codebase implements encryption; the backup file is integrity-protected with SHA-256, not encrypted | `BackupService` |
| Backup integrity | A SHA-256 over the whole dump is written into the footer and checked before restore | `tests/backup*` and restore verification |

**Residual risk (accepted, documented):** the TOTP shared secret is stored in
`users.mfa_secret` as text. An attacker who can read that column already has
the database, and can reset passwords directly; encrypting the secret with a
key stored on the same host would not change that outcome. Encryption at rest
is a deployment concern (full-disk or managed-database encryption), not
something the application can honestly provide on a school PC.

### V12 — Secure communication

| Control | Where | Evidence |
|---|---|---|
| HSTS only when TLS is real | `Response::securityHeaders()` checks `HTTPS`, port 443 or `X-Forwarded-Proto` | Source; the LAN install must not receive HSTS over plain HTTP |
| No mixed content | All assets same-origin; no remote URL in a view | Offline check |
| TLS termination | Deployment concern: Railway's edge terminates TLS for the online image; the offline LAN install is plain HTTP by design | `docs/decision*` |

### V13 — Configuration

| Control | Where | Evidence |
|---|---|---|
| No debug output to the browser | `ErrorHandler` logs the trace and renders a translated message with a reference code | Suite asserts no `Fatal error`, `Warning:`, `Undefined variable`, `SQLSTATE` or `PDOException` in rendered pages |
| Setup is gated | `SetupGateMiddleware`; `/setup` is reachable only before the first administrator exists | Setup tests |
| Secrets not in the repository | `config/` reads environment; the release does not ship a live credential | Repository review |
| Fail closed on a missing permission | An unknown permission code grants nothing | Role-guard tests |

### V14 — Data protection

| Control | Where | Evidence |
|---|---|---|
| Sensitive screens are not cached | `Response::noStore()` on login, setup, recovery and MFA pages | Header assertions |
| Uploaded files outside the web root | `dataPath()/storage/uploads` | Suite |
| Uploaded files are private per installation | `inlineFile()` sets `Cache-Control: private` | Source |
| Personal data minimisation in logs | `ActivityLogger` records actor, action, entity and a description, not full record bodies | Audit log tests |
| Retention and legal hold | `RetentionService`: only transient technical classes are disposable; academic, financial, HR and audit classes are unreachable by design; a legal hold blocks both preparation and execution; disposal needs two officers | `tests/retention.php` 57/57 |
| Access review and offboarding | `AccessReviewService`, `OffboardingService` | `tests/access-governance.php` 56/56 |

### V15 — Secure coding and architecture

| Control | Where | Evidence |
|---|---|---|
| Bound SQL parameters everywhere | Repositories use named placeholders; MySQL native prepares do not reuse a name | Sweep: `' OR '1'='1` matches no row; `%` is literal; a quoted term produces no database error text |
| Single authorization and session path | Middleware pipeline in `public/index.php` | Route integrity test |
| Thin controllers, rules in services | Established module pattern | Module tests |
| No hidden write path | Migrations insert permissions with `INSERT IGNORE`; no seed creates operational records | Seed tests |
| Schema parity | `tests/schema-parity.php` compares MySQL and PostgreSQL definitions, constraints and indexes | 32 passed |

### V16 — Security logging and error handling

| Control | Where | Evidence |
|---|---|---|
| Security events are logged | `ActivityLogger` for login, MFA, lockout, recovery, permission changes, finance waivers, retention disposal, access decisions | Per-module tests assert the audit row |
| Failed access is not silently ignored | 403/419 responses, no redirect that hides the attempt | Authorization and CSRF assertions |
| Logs are not a data leak | Technical detail goes to `storage/logs`; the browser sees a reference only | Error-handler tests |
| No stack trace in a page | Suite scans rendered bodies | Asserted across screens |

### V17 — WebRTC

*Not applicable.* The application uses no WebRTC, no camera/microphone capture
and no peer connection. The Permissions-Policy explicitly denies microphone and
geolocation.

## 3. Findings and disposition

| # | Finding | Severity | Disposition |
|---|---|---|---|
| 1 | `UploadService::retrieve()`/`delete()` accepted any caller-supplied path, including an absolute path or a `..` segment. All current callers pass a path read back from their own database row, so no reachable exploit was found. | Low (defence in depth) | **Fixed:** `safeRelative()` refuses absolute paths, parent segments and control characters; the sweep proves the sentinel file survives both a read and a delete attempt. |
| 2 | A file whose bytes are plain text (for example a `.js` body) was accepted by the document pipeline and stored with the `.txt` extension. | Informational | **Confirmed safe:** the stored extension follows the sniffed type, so it is served as an attachment and never as script. The sweep asserts the neutralised `.txt` name. |
| 3 | The TOTP secret is stored unencrypted in the database. | Low (requires database read access) | **Accepted and documented** in V11; deployment-level encryption is the honest mitigation. |
| 4 | No automated secret scanning of the repository. | Informational | Manual review found no credential in the tree; `config/` reads the environment. |

No critical or high-severity defect is open. The two code-level findings are
closed with executable regression checks, and the two residual items are
deployment or defence-in-depth matters that are stated rather than hidden.

## 4. What this review does not claim

- It does not claim ASVS certification or a formal penetration test.
- It does not assess the hosting provider's physical or network controls.
- It does not invent a security SLA or a compliance certificate the school has
  not obtained.
- It does not treat a disabled check as a pass: every check above runs in the
  ordinary `npm test` or the documented QA commands.
