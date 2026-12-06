# E-mail delivery activation — 2026-12-06

The application now ships the full e-mail reset stack. Delivery is **off until
a valid Resend key and a verified sending domain exist**; until then the forgot
page says so and points to recovery codes or the school office. This note is
the operator runbook for turning it on.

## 1. What is already deployed (staging)

- Build uploaded 2026-12-06 (`railway up -s nizam-staging -e staging`,
  build `78d161b5-af05-42c9-8393-f318e54f7944`).
- Migration `125_email_delivery.sql` applied by the entrypoint:
  `password_reset_tokens`, `email_outbox`, `users.email_verified_at`.
- Schema gate: **127 migrations, 73 required tables, 8 seed files**.
- Probes: `/login` 200, `/forgot-password` 200, `/reset-password?token=…` 200
  (invalid-link state), `/webhooks/resend` unsigned POST **503**, GET 404,
  service worker `nizam-v1.8.3-authmail`, `auth.css`/`auth.js` 200.
- Staging variables set: `APP_PUBLIC_URL=https://nizam-staging-staging.up.railway.app`,
  `RESEND_FROM_EMAIL=NIZAM <no-reply@notify.hadaba.online>`.
- Production is **not** deployed with this build yet: with no valid key the
  reset entry would be a dead end for members.

## 2. Why activation is blocked

On 2026-12-06 both credentials supplied for this work were rejected by their
providers:

- Resend: `GET https://api.resend.com/domains` → 400 `API key is invalid`.
- Hostinger: `GET https://developers.hostinger.com/api/dns/v1/zones/hadaba.online`
  → 401 `Unauthenticated`.

No secret is stored in the repository. When fresh values are supplied, the
steps below complete the work.

## 3. Resend: verify the sending domain

1. With a valid key, create the domain (once):
   `POST https://api.resend.com/domains` with `{"name":"notify.hadaba.online","region":"eu-west-1"}`.
2. Read the DNS records Resend returns (DKIM TXT/CNAME, SPF TXT, optional MX
   for bounces).
3. Add **only those records** to the `hadaba.online` zone through the Hostinger
   API (`POST https://developers.hostinger.com/api/dns/v1/zones/hadaba.online/records`),
   leaving the existing root/`www`/`staging` records untouched.
4. Trigger verification: `POST https://api.resend.com/domains/{id}/verify`.
   Status must become `verified`.
5. Send a test: `POST https://api.resend.com/emails` to `delivered@resend.dev`
   from `NIZAM <no-reply@notify.hadaba.online>`.

## 4. Railway variables (staging, then production)

Set without printing values:

```bash
railway variables -s nizam-staging -e staging --skip-deploys \
  --set "RESEND_API_KEY=…" \
  --set "RESEND_FROM_EMAIL=NIZAM <no-reply@notify.hadaba.online>" \
  --set "RESEND_REPLY_TO=<school office address>" \
  --set "RESEND_WEBHOOK_SECRET=…" \
  --set "APP_PUBLIC_URL=https://nizam-staging-staging.up.railway.app"
```

For production use `APP_PUBLIC_URL=https://hadaba.online` (or the production
Railway URL until DNS is live). Then redeploy and check the boot log for
`Schema contract verified` and that `bin/email-outbox.php` reports
`"transport":"resend"`.

`RESEND_WEBHOOK_SECRET` is the Svix signing secret (`whsec_…`) shown by Resend
when the webhook endpoint is created; the app refuses events without a valid
signature and a 5-minute timestamp window.

## 5. Webhook and drainer

1. Register `https://<host>/webhooks/resend` in Resend for the events
   `email.delivered`, `email.bounced`, `email.complained`, `email.failed`,
   `email.delivery_delayed`.
2. Schedule the drainer every 5 minutes:
   `php bin/email-outbox.php --limit=25` (Railway cron or Task Scheduler on a
   school server). It prints counts only, never recipients or bodies.
3. Fresh outbox rows are retried with backoff 2/10/30/120 minutes, five
   attempts maximum; bounces and complaints mark the row `failed`.

## 6. Acceptance after activation

- Request a reset for a real member address; confirm the message arrives with
  the branded AR/EN template and a 30-minute link.
- Open the link, set a new password, sign in, and confirm the old password is
  refused and other sessions end (`session_epoch` bump).
- Confirm the `password_changed` notice arrives and that the outbox row moves
  to `sent`; then trigger a bounce test address and confirm
  `status=failed, failure_category=bounced`.
- Re-run `php tests/password-reset.php` and `php tests/http/run.php` on the
  deployed commit.
