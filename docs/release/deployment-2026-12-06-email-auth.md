# Release record — e-mail reset, sign-in rebuild, staging deploy (2026-12-06)

Code commit: `8ff77d5` (local). No secret is present in the commit.

## 1. Scope shipped

| Area | Change |
|---|---|
| Sign-in | shared auth shell (`views/auth/partials/shell.php`), new `auth.css`, CSP-safe `auth.js`: paper/emerald/frosted layout, AR-first copy, language pill, password reveal, submit lock, recovery entry links |
| Password reset | `/forgot-password` and `/reset-password`: digest-only single-use tokens, 30-minute TTL, per-IP and per-account throttles, prior-link revocation, epoch bump, confirmation e-mail |
| Transactional e-mail | Resend transport (cURL), bilingual AR/EN templates, `email_outbox` with idempotency and backoff, `bin/email-outbox.php` drainer, Svix-verified `/webhooks/resend` |
| Honesty | when no provider is configured, the forgot page says e-mail reset is unavailable and points to recovery codes or the school office; it never claims a link was sent |
| Schema | migration `125_email_delivery.sql` (MySQL + PostgreSQL twins), `users.email_verified_at`, manifest updated (`email_outbox`, `password_reset_tokens`, column) |

## 2. Verification (this host)

| Suite | Result |
|---|---|
| `tests/password-reset.php` | 52 / 52 |
| `tests/architecture-contract.php` | 16 / 16 |
| `tests/route-integrity.php` | 7 / 7 |
| `tests/access-matrix.php` | 14 / 14 |
| `tests/i18n-parity.php` | 5 / 5 |
| `tests/docs-consistency.php` | 26 / 26 |
| `tests/http/run.php` | recorded in §4 (final clean run) |
| Playwright end to end | request → generic/unavailable notice → token → new password → sign-in → old password refused; AR/EN screenshots, 0 console errors |

## 3. Staging deployment

- `railway up --detach -s nizam-staging -e staging`
  (build `78d161b5-af05-42c9-8393-f318e54f7944`, then the honest-notice build
  `8c238550-026b-41d7-8422-c14499fdbe20`).
- Entrypoint: `Applying 125_email_delivery.sql ... OK`; all pending migrations
  applied; schema gate **127 migrations, 73 required tables, 8 seed files**.
- Probes: `/login` 200, `/forgot-password` 200 (new route),
  `/reset-password?token=…` 200 (invalid-link state), `/webhooks/resend`
  unsigned POST **503**, GET 404, `auth.css`/`auth.js` 200, service worker
  `nizam-v1.8.3-authmail`; the forgot page carries the info notice while no
  provider is configured.
- Variables set: `APP_PUBLIC_URL` (staging URL), `RESEND_FROM_EMAIL`.
  No provider key is present, so delivery is off by design.

## 4. Production

- Pre-change probe: `/login` 200, `/forgot-password` 404.
- Deployed the verified tree with `railway up -s nizam-school-system
  -e production` (build `e14e7aba-85ec-4358-8f12-e98b03ba1a65`).
- Boot log: `Applying 125_email_delivery.sql ... OK`; all pending migrations
  applied; schema gate **127 migrations, 73 required tables, 8 seed files**.
- Probes: `/healthz` 200, `/login` 200, `/forgot-password` 200,
  `/reset-password?token=…` 200 invalid state, `auth.css`/`auth.js` 200,
  `/webhooks/resend` unsigned POST **503**, service worker
  `nizam-v1.8.3-authmail`.
- Playwright (read-only): EN and AR/RTL sign-in render the new shell with the
  resolved eyebrow, the forgot page shows the honest notice, zero console or
  page errors. 390 px checks for login/forgot/reset: `scrollWidth ==
  clientWidth`, zero errors.
- Final local HTTP pipeline on this tree: **2243 passed, 0 failed, 0 skipped**.
- `APP_PUBLIC_URL=https://hadaba.online` is set on production; delivery stays
  off until a valid Resend key and verified domain exist
  (`docs/release/email-delivery-activation-2026-12-06.md`).

## 5. Blockers carried forward

- Resend key supplied on 2026-12-06 → 400 `API key is invalid`.
- Hostinger token supplied on 2026-12-06 → 401 `Unauthenticated`.
- Therefore: no `notify.hadaba.online` DNS records, no domain verification, no
  live test mail, no webhook registration, no drainer schedule yet. Nothing in
  the repository depends on those values; only environment variables remain.
