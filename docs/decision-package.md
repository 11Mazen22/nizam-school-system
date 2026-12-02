# Consolidated decision package

**Purpose.** This is the single list of decisions Nizam cannot make on the
school's behalf. Each item below is either an external fact (source files, a
legal opinion, an auditor's sign-off, a deployment authorization) or an
institutional choice (scope of an optional capability, agreed recovery
targets). None is missing engineering work, and the software must not invent
the answer.

**How to use it.** The school (or its counsel/auditor) answers each item in
writing. When an answer exists, the corresponding row in
`docs/requirements-register.md` moves from `BL` to `VC` with that written answer
plus the named suite as evidence. Nothing here is pre-approved, and no signature
is implied by this document.

**Measured state at the time of writing:** register **262 rows — 253 `VC` /
0 `IU` / 9 `BL` / 0 `NS`** (re-measured 2026-12-02); HTTP suite **2 181 passed /
0 failed / 0 skipped**; MySQL and PostgreSQL fresh-install/upgrade suites green,
and the release is installed and accepted on staging (deployment `27f48730`).
`docs/verification-evidence.md` §23–§27 have the counts; the consolidated input
list is `docs/institutional-handover-package.md`, and the production runbook is
`docs/production-cutover-package.md`.

## D-005 — Real source files for reconciliation (`REQ-6.5`) — ANSWERED

| | |
|---|---|
| **Status** | Answered 2026-12-02. The school's 2026/2027 student, class, subject and timetable package is in the release and reconciled; `REQ-6.5` is `VC` with `tests/official-seed.php` 48/48. |
| **What was supplied** | 17 reviewed rosters (778 populated source rows), the third-secondary spreadsheet (540 learners), the 17-subject catalogue with pathway labels, the printed class timetables (557 lessons) and 45 weekly assessment rows, with rendered source pages and checksums under `docs/source/`. |
| **Exceptions** | Recorded in `database/official/roster-data-audit.json` v7: one restored source row, 106 school-confirmed name-based religion classifications, and an explicit ban on inferring birth dates or guardians. |
| **Still needed from the school** | Guardian relationships with contacts (the source prints no guardian column), opening finance balances, and staff employment records beyond the timetable's printed teachers. These are intake items, not reconciliation work: nothing is inferred to fill them. |
| **Then** | Import those files through the same dry run, record exceptions and their resolution, and attach the result to this package. |

## D-004 — Written legal review of the privacy register (`REQ-18.6`)

| | |
|---|---|
| **What is needed** | A qualified Egyptian lawyer's review of `docs/privacy-pdpl-mapping.md` against Law 151/2020 and Executive Regulations Decree 816/2025. |
| **Why it is blocked** | The software can record consent, requests and incidents; only counsel can say whether a purpose is lawful, which retention period applies, whether an incident is notifiable and within what period, and whether a transfer safeguard is needed. |
| **What is already built** | Consent register (six lawful bases, signed-form reference, guardian reference for a learner, expiry, dated withdrawal on the same row), six data-subject request kinds with an identity-verification gate, incident register with discovery/containment/closure and separate regulator/subject notifications, audit trail, `privacy.view` / `privacy.manage`, and `tests/privacy-register.php` (81/81). The mapping names exactly six questions for counsel. |
| **What the school supplies** | Signed answers to the six questions in §4 of the mapping, including retention periods and the notification period. Those become configuration, not code. |
| **Then** | Record the answers, set the periods, and move `REQ-18.6` only if counsel's written opinion supports the word "compliant". Until then the honest claim is: "we record what we were told". |

## D-019 — The school's own source inventory (`REQ-26.1`)

| | |
|---|---|
| **What is needed** | One row per place records live: name, kind, owner, location, whether personal data is held and which categories, how it is reached, last review, next review (optional). |
| **Why it is blocked** | Code cannot guess which spreadsheets, shelves and inboxes the school actually uses. A seeded list would be worse than an empty one. |
| **What is already built** | `/sources` — the register, with review history, retirement with a reason (never deletion), overdue-review count, `sources.view` / `sources.manage`, and `tests/source-registry.php` (48/48). The register ships empty. |
| **What the school supplies** | The inventory itself and the owner of each source. |
| **Then** | Enter it; review dates and retirement are recorded from then on. |

## D-007 — Deployment authorization (`REQ-32.18`)

| | |
|---|---|
| **What is needed** | A written decision to deploy, naming the environment, the data to be loaded, the responsible operator and the date. |
| **Why it is blocked** | The release is committed and pushed (`e381549`), CI is green, and staging is deployed and installed (`0a9440cc`). Production still serves the previous release (`bca12f69`, `cf4a53f`); promoting this one is an institutional act gated by the remaining approvals, not an engineering default. |
| **What is already built** | One production image, `packaging-online/Dockerfile` (digest-pinned PHP 8.3 + Apache, vendor rebuilt from `composer.lock`, OPcache, GD, Intl, ZIP, cURL, `pdo_pgsql`), `packaging-online/entrypoint.sh` (validates variables, migrates under an advisory lock, switches to the least-privilege `nizam_app` role, runs `bin/schema-gate.php` and `bin/production-smoke.php` before Apache), `railway.json` (`build.dockerfilePath` set to that image, `/healthz`, restart on failure, one replica), a complete PostgreSQL migration tree with manifest, `/healthz` and `/readyz`, and `docs/deployment-railway.md` with the runbook in `packaging-online/README.md`. Verified by `tests/online-readiness.php` and the CI `container` job, which build the same path. |
| **What the school supplies** | The authorization and the operator's name. |
| **Then** | Deploy the exact commit to staging, run the smoke list, then deploy production and record the result. Do not load real data before the volume, the runtime role password and the backup token are in place. |

## D-012a — Scope of medication/first-aid (`REQ-F.2`)

| | |
|---|---|
| **What is needed** | A written statement of whether the school operates a medication/first-aid service, who is accountable for it, and what may be recorded (medicine, dose, administering staff, guardian notification). |
| **Why it is blocked** | Decision D-012. Implementing it now would create an unowned clinical process; the specification itself makes it conditional. |
| **What is already built** | The general health record (`/welfare/health`) for allergies, conditions and clinic visits. It is not a medication-administration register and does not pretend to be. |
| **What the school supplies** | The scope decision and the accountable operator. |
| **Then** | Only after that: design the register with the operator, then build it. |

## D-012b — Scope of curriculum resource collections (`REQ-I.2`)

| | |
|---|---|
| **What is needed** | A written statement of whether the school publishes curated resource collections, who owns them, who may see each collection, and whether versions must be retained. |
| **Why it is blocked** | Same decision (D-012): an unowned publishing workflow would be invented. |
| **What is already built** | Lesson-level resources inside the curriculum module. |
| **What the school supplies** | The scope decision, the owner and the audience rules. |
| **Then** | Build the versioned collections against those rules. |

## D-012c — Scope of budgets, procurement and petty cash (`REQ-L.3`)

| | |
|---|---|
| **What is needed** | A written statement of whether the school runs budgets, procurement approvals and petty cash in Nizam, who approves each stage, and the thresholds that apply. |
| **Why it is blocked** | Decision D-012. Money workflows with invented thresholds or no accountable approver are unsafe. |
| **What is already built** | Student finance (invoices, receipts, balances, waivers) with `tests/finance-governance.php` (60/60). No budget or procurement ledger exists. |
| **What the school supplies** | The scope decision, the approvers and the thresholds (which are configuration, never defaults). |
| **Then** | Build the ledger and approval chain against the written thresholds. |

## D-010 — Agreed and measured RPO/RTO (`REQ-T.3`)

| | |
|---|---|
| **What is needed** | The school's accepted recovery point and recovery time, and confirmation that the measured drill meets them. |
| **Why it is blocked** | An engineering wish is not a recovery objective. |
| **What is already built** | Encrypted-at-rest platform backups, a verified backup/restore drill, and `tests/backup-archive.php` (26/26) measuring **7.33 s** to produce a 14.11 MB archive of 188 tables and **34.88 s** to replay it on the final chain (an earlier run on the same host measured 4.05 s / 26.71 s / 13.75 MB, which is why the school must set the target, not the measurement). `docs/disaster-recovery.md` defines RPO/RTO, the drill, the runbook and the school decisions. |
| **What the school supplies** | The accepted RPO/RTO and who declares a disaster. |
| **Then** | Compare the measured drill to the accepted targets and record the comparison. |

## D-011 - Independent completeness audit (`REQ-W.1`)

| | |
|---|---|
| **What is needed** | An auditor who did not build the system reviews the evidence pack and signs a statement. |
| **Why it is blocked** | Self-certification is not independence. |
| **What is already built** | The reproducible pack: `docs/requirements-register.md`, `docs/institutional-map.md`, `docs/access-matrix.md`, `docs/role-guides.md`, `docs/verification-evidence.md`, and the suites they name. |
| **What the school supplies** | The auditor's name and signed statement, including any exceptions found. |
| **Then** | Record the sign-off and triage every exception; do not edit the register to match a passing narrative. |

## D-018 — Staff access to learner records (`REQ-14.7`, `REQ-32.27`)

| | |
|---|---|
| **What is needed** | A written rule for staff screens: may any teacher open any learner's profile, report card, class score sheet or ranking (today's behaviour), or is a teacher limited to the classes they teach or lead? If limited, who receives school-wide access (principal, registrar, exams office, counsellor)? |
| **Why it is blocked** | The software already proves that portal users cannot reach another family's child. It does not limit staff screens by ownership, because "which staff may see which learner" is an institutional policy, not a technical default. Inventing it would silently remove access the school may rely on. |
| **What is already built** | Authentication, permission and CSRF gates on every route; the portal IDOR block and `tests/portal-workspaces.php`; class, subject and homeroom assignment data that an ownership rule can be built on. |
| **What the school supplies** | The rule (all staff / own classes only / named roles get school-wide access) and the named roles that keep school-wide access. |
| **Then** | Implement the ownership check in the same place as the permission gate, add it to the IDOR suite for staff routes, and move `REQ-14.7` / `REQ-32.27` to `VC`. |

## Sign-off block

Complete only what applies. An empty line is an open decision, not a silent
approval.

| Decision | Answer (yes/no + scope) | Decided by | Role | Date | Reference |
|---|---|---|---|---|---|
| D-005 source files | | | | | |
| D-004 legal review | | | | | |
| D-019 source inventory | | | | | |
| D-007 deployment | | | | | |
| D-012a medication scope | | | | | |
| D-012b resource collections | | | | | |
| D-012c budgets/procurement | | | | | |
| D-010 RPO/RTO | | | | | |
| D-011 independent audit | | | | | |
| D-018 staff record scope | | | | | |
