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
- Mail activation builds: `cba17e4d-eaf7-4a9d-a420-690577d06762` (provider
  configured, drainer) and `e183140d-f0f2-42b3-acec-03f1a756e1b9` (scoped
  idempotency keys). Final staging build: `e183140d-…`.
- Entrypoint: `Applying 125_email_delivery.sql ... OK`; all pending migrations
  applied; schema gate **127 migrations, 73 required tables, 8 seed files**.
- Probes: `/login` 200, `/forgot-password` 200 with the form (no
  "unavailable" notice), `/reset-password?token=…` 200 (invalid-link state),
  `/webhooks/resend` unsigned POST **401**, `auth.css`/`auth.js` 200, service
  worker `nizam-v1.8.3-authmail`.
- Variables set: `APP_PUBLIC_URL` (staging URL), `RESEND_FROM_EMAIL`,
  `RESEND_API_KEY`, `RESEND_WEBHOOK_SECRET`. Boot log includes
  `E-mail outbox drainer started (every 120s).`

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
- Mail activation builds: `76d0ca3a-a88e-44e2-9991-e75abb09ed18` (provider
  configured) and `a0804dad-b730-4b87-8558-d7d3fbb0d35f` (scoped idempotency
  keys, final).
- Canonical domain: `hadaba.online` is attached to the production service
  (apex ALIAS to the Railway edge plus `_railway-verify` TXT). Certificate
  `CN=hadaba.online` (Let's Encrypt) is valid; `/healthz`, `/readyz`,
  `/login`, `/forgot-password` return 200 over HTTPS. `APP_PUBLIC_URL` is
  `https://hadaba.online`, so reset links target the live canonical host.
  `www.hadaba.online` remains without a certificate because the Railway plan
  allows one custom domain per service.

## 5. Activation result

Delivery is live (details and evidence in
`docs/release/email-delivery-activation-2026-12-06.md`): sending domain
`notify.hadaba.online` verified, webhooks registered for both environments,
drainer running every 120 s, test messages `delivered`, signed webhooks
accepted and unsigned refused (401). A live staging run took a disposable
member through request → link → reset → sign-in with the new password, with
the old password refused and the confirmation mail sent; the account was
removed afterwards.

During activation, Resend returned the same provider id for staging and
production outbox `#1` because the idempotency key was not installation-scoped.
Commit `4fe9ed8` fixes the key derivation and both environments now send
independently.
