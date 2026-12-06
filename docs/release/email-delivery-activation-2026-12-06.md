# E-mail delivery activation — completed 2026-12-06

Transactional e-mail is **live on staging and production**. Members can reset
their password by e-mail; delivery events flow back into `email_outbox` through
a signature-verified webhook. No secret is stored in this repository.

## 1. Sending domain

Resend domain `notify.hadaba.online` (region `eu-west-1`) reports **verified**
for all four records:

| Type | Name | Purpose | Status |
|---|---|---|---|
| TXT | `resend._domainkey.notify` | DKIM | verified |
| TXT | `send.notify` | SPF (`v=spf1 include:amazonses.com ~all`) | verified |
| MX | `send.notify` (priority 10) | bounce feedback | verified |
| CNAME | `rsend.notify` → `send.forge.rmta.net` | Resend return path | verified |

They were written to the Hostinger `hadaba.online` zone through the DNS API
with `overwrite: false`, so the existing apex, `www`, `send`, `rsend` and
`resend._domainkey` records were untouched. A zone backup was taken first and
kept outside the repository.

From-address: `NIZAM <no-reply@notify.hadaba.online>`.
`RESEND_REPLY_TO` is intentionally unset: no monitored school mailbox address
is recorded in this repository, and inventing one would send replies nowhere.

## 2. Environment variables

Set on `nizam-staging`/`staging` and `nizam-school-system`/`production`
(values supplied through the Railway CLI from stdin, never printed):

- `RESEND_API_KEY`
- `RESEND_FROM_EMAIL=NIZAM <no-reply@notify.hadaba.online>`
- `RESEND_WEBHOOK_SECRET` (one per environment)
- `APP_PUBLIC_URL` — staging URL, and `https://hadaba.online` for production

## 3. Webhooks

Two endpoints are registered with Resend, each with its own Svix secret:

- `https://nizam-staging-staging.up.railway.app/webhooks/resend`
- `https://hadaba.online/webhooks/resend`

Events: `email.delivered`, `email.bounced`, `email.complained`,
`email.failed`, `email.delivery_delayed`. The application refuses unsigned,
mis-signed or replayed (older than 300 s) deliveries with 401.

## 4. Retry drainer

`packaging-online/entrypoint.sh` starts a background loop when
`RESEND_API_KEY` is present:

```sh
php /var/www/html/bin/email-outbox.php --limit=25   # every 120 seconds
```

Both boot logs print `E-mail outbox drainer started (every 120s).` The inline
send path still attempts delivery during the request; the loop recovers
messages that failed or were queued while the provider was unavailable
(backoff 2/10/30/120 minutes, five attempts). Only counts are logged.

## 5. Verification evidence (2026-12-06)

| Check | Result |
|---|---|
| `GET /domains` (Resend) | 200; `notify.hadaba.online` `verified` |
| Test message to `delivered@resend.dev` | accepted; `last_event=delivered` |
| Staging dispatcher send | outbox `#2` `sent`; provider id `01a249b4-…` |
| Production dispatcher send | outbox `#2` `sent`; provider id `01a249b5-…` |
| Signed webhook (Svix) | staging 200, production 200 `{"status":"recorded"}` |
| Unsigned webhook | 401 on both |
| Canonical HTTPS | certificate `CN=hadaba.online`; `/healthz`, `/readyz`, `/login`, `/forgot-password` 200 |
| Boot gate | `127 migrations, 73 required tables, 8 seed files` on both |
| Live reset acceptance (staging) | request → link → reset → new password → `/dashboard`; old password refused; spent link invalid; `session_epoch` 0→1; reset + confirmation mails `sent` |

The disposable acceptance member and its rows were deleted afterwards.

### Defect found and fixed during activation

Resend deduplicates on the `Idempotency-Key` header alone, and staging shares
the Resend account with production. With keys of the form `outbox-<id>`, the
second environment's outbox `#1` was answered with the first environment's
message instead of sending. Keys are now
`nizam-<sha256(publicUrl|outbox id)>` (`app/services/mail/EmailDispatcher.php`,
commit `4fe9ed8`); after redeployment both environments produced distinct
provider message ids.

## 6. Operating notes

- Rotating the Resend key: set `RESEND_API_KEY` on both services, redeploy (the
  drainer restarts with the new value).
- Rotating a webhook secret: recreate the endpoint in Resend, set the new
  `RESEND_WEBHOOK_SECRET`, redeploy. Until then deliveries are rejected 401 by
  design.
- Password reset links are scoped by `APP_PUBLIC_URL`; it must remain an
  origin that actually serves production.
- `www.hadaba.online` CNAMEs to the apex, but the Railway plan permits one
  custom domain per service, so `www` has no certificate. The apex is the
  canonical address; a plan upgrade or a `www` forwarder completes the alias.
