# Mobile office & finance workflows (2026-12-05)

**Classification: B — implemented and locally verified; not deployed.**
This cut extends the native Flutter app so staff no longer need the web portal
for admissions, recovery-request review or finance. It adds the matching
bearer-auth endpoints to the existing PHP mobile API, reusing the same
services, repositories, permission codes and module gates the web routes use.
No production system was touched; staging was not redeployed in this pass.

Branch: `nizam/unified-platform-20261205` (based on `3d8ad27`).

---

## 1. What was added

### Backend (`app/controllers/MobileApiController.php`, `public/index.php`)

Twelve bearer-auth routes beside the existing homework ones:

| Method & path | Permission | Module gate | Service |
|---|---|---|---|
| `GET /api/v1/admissions[?status=&locale=]` | `admissions.view` | admissions | `AdmissionsRepository` |
| `GET /api/v1/admissions/{id}` | `admissions.view` | admissions | `AdmissionDocumentService::sheet` |
| `POST /api/v1/admissions/{id}/stage` | `admissions.manage` | admissions | `AdmissionDocumentService::moveStage` |
| `POST /api/v1/admissions/{id}/decision` | `admissions.manage` | admissions | `AdmissionDocumentService::decide` |
| `GET /api/v1/recovery-queue` | `users.manage` | — | `RecoveryRequestService::queue` |
| `POST /api/v1/recovery-queue/{id}/verify` | `users.manage` | — | `RecoveryRequestService::verify` |
| `POST /api/v1/recovery-queue/{id}/approve` | `users.manage` | — | `RecoveryRequestService::approve` |
| `POST /api/v1/recovery-queue/{id}/reject` | `users.manage` | — | `RecoveryRequestService::reject` |
| `GET /api/v1/finance` | staff `finance.view`, else family scope | finance (staff) | `FinanceRepository`, `PortalService::childProfile` |
| `GET /api/v1/finance/invoices[?status=]` | `finance.view` | finance | `FinanceRepository::allInvoices` |
| `GET /api/v1/finance/invoices/{id}` | `finance.view` | finance | `FinanceRepository` + `FinanceGovernanceRepository` |
| `POST /api/v1/finance/invoices/{id}/payments` | `finance.manage` | finance | `FinanceRepository::recordPayment` |

Rules enforced server-side, not merely in the app:

- An admission offer on an incomplete file is refused (`received`, 409) by
  `AdmissionDocumentService`; the sheet carries `decidable` and the checklist.
- Recovery approval requires an independent approver; the approver may not
  approve their own verification (`needs_independent_approver`, 409). Approval
  returns the one-time code exactly once.
- A payment may not exceed the balance, may not target a cancelled or settled
  invoice, and is refused in a locked period; receipts use the existing
  `REC-YYYY-NNNN` numbering and the transactional books.
- Family finance is computed from the learner/guardian identity links; staff
  finance requires `finance.view` and the enabled `finance` module.

### Flutter (`mobile/`)

| File | Purpose |
|---|---|
| `lib/src/data/office_models.dart` | Typed mirrors of every new contract |
| `lib/src/data/repositories.dart` | Cache-aware reads; online-only writes; recovery queue deliberately not cached |
| `lib/src/features/office/office_ui.dart` | Shared stage/status/money labels, chips, cached note, permission pane |
| `lib/src/features/office/admissions_page.dart` | Stage-filtered pipeline with server counts and Arabic/English grade names |
| `lib/src/features/office/admission_sheet_page.dart` | Guardian facts, checklist, assessment/decision, trail, offer/waitlist/reject and stage move |
| `lib/src/features/office/recovery_page.dart` | Officer queue, verify, approve with one-time code dialog + copy, reasoned reject |
| `lib/src/features/finance/finance_page.dart` | Staff books or family balances, decided by the server |
| `lib/src/features/finance/finance_invoices_page.dart` | Register by status |
| `lib/src/features/finance/finance_invoice_page.dart` | Invoice amounts, receipts, waivers, record-payment sheet |
| `lib/src/core/errors.dart` | New server codes mapped to exact messages (offer needs documents, independent approver, overpayment, settled, period locked, module disabled, …) |
| `lib/src/core/router.dart` | `/office/admissions[/:id]`, `/office/recovery`, `/finance[/invoices[/:id]]` |
| `lib/src/features/workspace/workspace_page.dart` | Permission-gated office shortcuts; learners/guardians always reach their own balance |

Design rules kept:

- Reads cache the last successful answer with its timestamp; writes are
  online-only and never appear saved on failure.
- The recovery queue has **no** offline fallback: an officer acting on a stale
  snapshot could verify the wrong person.
- No client-side role guess: destinations are shown from the lease's
  permissions, and the server re-checks every request.
- Icons, labels and strings come from `app_en.arb`/`app_ar.arb` (344 generated
  getters); Arabic builds read right-to-left through the existing theme.

---

## 2. Verification (2026-12-05, this tree)

| Check | Result |
|---|---|
| `php tests/mobile-api.php` | **69/69 passed** (403 denials, admissions lifecycle, independent-approver rule, one-time code, family scoping, overpayment/settled refusals, receipts) |
| `dart analyze lib test` | **No issues found** |
| `flutter test` (full suite) | **67/67 passed**, including the two live-server contract tests |
| New widget/contract tests (`test/office_finance_test.dart`) | 10/10 — locale-keyed queue, permission refusal without a request, offer refusal surfaced from the server, one-time code dialog, staff/family finance, receipt recorded, overpayment blocked client- and server-side, contract parsing, error mapping |
| `node tests/pwa-check.js` | **23/23** |
| `node tests/offline-check.js` | **5/5** (after the sign-out cache fix below) |
| `node tests/sync-client-check.js` | **26/26** |
| `php tests/http/run.php` | **2243/2243** |
| Debug APK from this tree | `app-debug.apk`, 190,695,975 bytes, SHA-256 `b8cfb75f360f4f057686ba69aed81b13f75d3a198971f141aa30555292d72077` (debug-signed; not a Play artifact) |

PWA fix in this cut: `public/sw.js` (`nizam-v1.8.1-localdata`) treats
`/sync/pull`, `/sync/status` and `/api/v1/sync/pull` as network-only. Those
answers carry the signed-in member's change stream, and a cached copy could
land after the sign-out purge; `/sync/workspace` remains cacheable because it
is a genuine offline surface. Offline acceptance went from 4/5 (`remaining=/sync/pull`)
to 5/5, and the sync and PWA harnesses stayed green afterwards.

Full regression table for this pass: `docs/release/outstanding-work-matrix-2026-12-05.md` §5.

Not claimed:

- No physical-device or emulator run (per instruction; the phone test is
  user-held). Widget tests are not device verification.
- The new backend routes are **not on staging**: staging still serves
  deployment `6eb366ae` (`b66b39b`). Deploying is a shared-state operator action
  and was not taken unilaterally.
- No Play artifact was produced for this cut; the upload keystore remains
  institutional property and absent by design.
- No production interaction of any kind.

---

## 3. Next actions

1. Operator approval to push the branch and redeploy staging (schema unchanged;
   routes only).
2. Physical-device pass over the new screens in Arabic and English, using the
   APK above.
3. The release AAB stays blocked on the upload keystore.
4. Re-capture web/PWA screenshots only if a web surface changes; the web
   portals themselves were not modified in this cut.
5. Re-run the PG-only suites (`schema-gate`, `schema-parity`) on CI or a
   PostgreSQL host before the cutover; this host has no PostgreSQL/Docker.
