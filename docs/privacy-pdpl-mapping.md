# Egyptian PDP Law 151/2020 — obligation-to-control mapping

**Status of this document:** a *prepared mapping*, not a legal opinion and not a
compliance statement. It was written by the engineering side so that the
school's legal reviewer has a concrete list to accept, correct or reject.

**REQ-18.6 remains `BL`** in `docs/requirements-register.md` until that written
review exists. The software below is complete and tested; it records facts and
enforces the register's own rules. It does **not** decide that any processing is
lawful, how long a record may be kept, whether a breach is notifiable, or which
transfers are permitted.

## 1. Sources

| Source | Use in this mapping |
|---|---|
| Law No. 151 of 2020 on the Protection of Personal Data (Egypt) | The obligations named below. |
| Executive Regulations issued by Minister of Communications and IT Decree No. 816 of 2025, published in *Al-Waqa'i' al-Misriyya*, Issue 244 (supplement), 1 November 2025, in force 2 November 2025 | The procedural detail (registers, requests, breach handling). |
| Personal Data Protection Center (PDPC) — <https://pdpc.gov.eg> | Supervisory authority named in the register. |

The publication date and one-year compliance window were confirmed from
secondary summaries during preparation. **The article-by-article reading is
exactly what the school's counsel must confirm**; no article numbers are relied
on in code or in the screens.

## 2. Mapping

| Obligation area | What Nizam now stores or enforces | Where | Proof |
|---|---|---|---|
| Lawful basis for processing | Every consent row names one of six bases; an unknown basis is refused | `privacy_consents.lawful_basis`, `PrivacyService::LAWFUL_BASES` | `tests/privacy-register.php` — invented basis refused |
| Consent evidence | Purpose, scope of use, paper/electronic form, signed-form reference, grant date, optional expiry, recording officer | `privacy_consents` | test: reference kept verbatim; expiry rules |
| One consent per purpose | A second live consent for the same subject and purpose is refused, even with a different basis; an expired or withdrawn one does not block a new consent | `PrivacyRepository::activeConsent()`, `registerConsent()` | test: duplicate refused; expired does not block |
| Withdrawal | A dated `withdrawn_on` + written reason on the **same row**; the row is never deleted or overwritten | `withdrawConsent()` | test: second withdrawal refused; original form reference survives |
| Child's data | A learner's consent requires the guardian's reference; no learner consent is accepted without it | `registerConsent()` | test: `guardian_reference_required` |
| Access / correction / erasure / restriction / objection | The six request kinds are a closed set; each request records its text, received date, the consent it concerns (withdrawal only), identity verification and the decision with reason | `privacy_requests` | test: every transition and refusal |
| Identity of the requester | No decision before a verification note and date are recorded; the request cannot skip that state | `verifyRequest()` | test: decide-before-verify refused |
| Fulfilling a withdrawal | The named consent is withdrawn **in the same transaction** as the request decision; a raced decision rolls the consent withdrawal back | `decideRequest()` + `DbTransaction` | test: stale decision leaves the consent live |
| Breach register | Discovery moment, description, affected categories, estimated records, containment action and time, closure time | `privacy_incidents` | test: discovery ≠ notification; close-before-contain refused |
| Breach notification | Regulator and data-subject notifications are two separately dated facts, each recorded once | `notified_center_at`, `notified_subjects_at` | test: second notification refused |
| Accountability | Every write is audited with its prior values by `ActivityLogger` | `activity_logs` | test: audit metadata assertions |
| Access control | `privacy.view` reads; `privacy.manage` writes; enforced on the route and again in the service | `public/index.php`, `PrivacyService` | test: read permission cannot write; every route guarded |
| No erasure of the register itself | No application code issues `DELETE FROM privacy_*` | all of `app/` | test: source scan |

## 3. Deliberately **not** implemented here

These are institutional or legal decisions, not missing code. They are listed so
that nobody reads the table above as full compliance.

| Item | Why it is not code |
|---|---|
| Retention periods per data class | A period must come from the school's legal schedule. The existing records-retention module can enforce a period once one is written down; the privacy register invents none. |
| Cross-border transfer register and safeguards | Depends on where the school hosts and who may access it. Railway/host region is a deployment decision (REQ-32.18). |
| Data Protection Officer identity and contact | A named person and a published channel. The register has no DPO field because inventing one would be a false record. |
| Prior permit / authorisation for sensitive processing | A filing with the regulator, not a database column. |
| Processor agreements | Contracts with hosting, SMS or storage providers. |
| Whether a specific incident is notifiable, and within what period | The register records the facts and the two notifications; the legal call stays with the school. |
| Whether a purpose is lawful without consent (e.g. legal obligation) | Chosen per row by the school; the software only refuses an unknown basis. |

## 4. Review checklist for counsel

1. Confirm the six lawful bases and their labels (Arabic and English).
2. Confirm that a learner is treated as a child for consent purposes and that
   the guardian reference is the right evidence.
3. Confirm the request kinds and that refusal must be written.
4. Confirm the incident fields are sufficient for the regulator's form.
5. State the retention periods and the notification period; these will be
   configured, not coded.
6. State whether any processing needs prior authorisation or a transfer
   safeguard; those become separate decisions, not silent defaults.

When items 1–6 are answered in writing, REQ-18.6 can move from `BL` to `VC` with
this document and `tests/privacy-register.php` as the evidence. Until then the
register is usable, but the claim is "we record what we were told", not "we are
compliant".
