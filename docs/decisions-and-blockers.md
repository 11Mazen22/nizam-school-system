# Decisions and blockers

Every entry is either a **decision** (chosen here, with its reason and
consequences) or a **blocker** (cannot be resolved correctly with the material
available). Blockers are not quietly downgraded to assumptions: the affected
requirement stays `BL` in `docs/requirements-register.md`.

---

## D-001 — PostgreSQL migrations 060–061 exist without MySQL twins

**Status:** decided, accepted.

`database/migrations-pg/060_library_index_parity.sql` and
`061_grading_scale_bands.sql` correct defects in the *original* PostgreSQL twins
of MySQL migration 019: two missing secondary indexes and a default grading
scale shipped with zero bands. MySQL is the source of truth for both objects, so
the repair belongs on the PostgreSQL side only.

**Consequence:** the two directories may differ in file count while describing
the same logical schema. Parity is therefore asserted by
`tests/schema-parity.php` (32 assertions) and `tests/postgres-parity.php`
(60 assertions) — object-level, not filename-level — and this asymmetry must not
be "fixed" by back-filling MySQL with no-op migrations.

## D-002 — Migration numbering gap 037–040 is intentional

**Status:** decided, accepted.

MySQL migrations stop at 036 and resume at 041. The gap is historical, not a
missing file: 55 files exist, the highest number is 059, and 55 + 4 absent
numbers = 59. The tracking table holds exactly the same 55 names, with zero
orphans in either direction (measured 2026-11-26). Renumbering would invalidate
every existing installation's tracking rows, so the gap stays permanent.

## D-003 — Policy thresholds are configuration, not authority

**Status:** blocker for activation.

The specification cites a **60 % assessment-completion** condition and an
**85 % attendance** condition for Baccalaureate eligibility, alongside other
ministerial percentages. Neither has been verified against an original,
effective-dated source here, and the school's own applicability has not been
confirmed in writing.

**Resolved for the 60% condition (second pass).** Ministerial Decision
150/2026, dated 18/8/2026 and published in Al-Waqa'i' al-Misriyya issue 228 of
15/10/2026, states that from 2026/2027 a Baccalaureate learner enters the first
sitting only after completing **60% of the weekly and monthly assessments of
each subject**, and that each subject is marked out of 100 with the highest
selected attempt counting toward a 600 total. The engine now implements that
condition literally and per subject, and `REQ-5.3` and `REQ-32.6` are `VC`.

**Resolved in software for the attendance rule (2026-11-29).** `REQ-5.4` and
`REQ-28.C` are now `VC`: migration 108 adds effective-dated, year/grade/track
scoped attendance rules with explicit excused and lateness treatment, learner
overrides, approval and audit (`AttendancePolicyEngine`, `tests/attendance-policy.php`
77/77). The platform still does not invent a percentage: with no rule the answer
is "not configured", nothing is calculated and nothing gates an examination;
a rule is advisory until an authenticated approver records the decision. The
statutory question remains open — Decision 150/2026 treats attendance as the
10-mark behaviour-and-attendance component, not as an eligibility gate, so the
platform does not claim an 85% legal rule. The school records its own threshold
and authority, and only an approved rule gates anything.

## D-004 — Egyptian data-protection references are unverified

**Status:** blocker for compliance claims.

Personal Data Protection Law 151/2020 and Executive Regulations under Decree
816/2025 are referenced by the specification. During this pass the published
instruments were located (the Regulations appeared in *Al-Waqa'i' al-Misriyya*,
Issue 244 supplement, 1 November 2025, in force 2 November 2025), and the
software register they call for was built: consent with its lawful basis and
signed-form reference, data-subject requests with identity verification, and a
breach register that keeps discovery, containment, closure and the two
notifications as separate dated facts.

**Decision:** `docs/privacy-pdpl-mapping.md` maps each obligation to a control
and lists the six items that only counsel can answer (bases, child consent,
request kinds, incident fields, retention, notification period). No article
numbers are relied on in code. The engineering controls remain defensible on
their own, and the software makes **no** compliance claim. `REQ-18.6` stays
`BL` until that written review exists.

## D-005 — Real school data reconciliation (closed for the 2026/2027 package)

**Status:** closed 2026-12-02 for `REQ-6.5`. `REQ-26.1` stays open because it
asks for the school's own *source inventory*, a different deliverable (D-019).

The school's 2026/2027 registers are part of the release, not synthetic
fixtures: `database/official/` carries the 17 A1–A9 / B1–B8 rosters (778
populated source rows), the third-secondary spreadsheet (540 learners with
national IDs), the 17-subject catalogue, the pathway labels, the printed class
timetables (557 lessons) and 45 weekly assessment rows. `docs/source/` holds the
rendered roster pages, the timetable PDFs and the file checksums, and
`docs/source/source_reconciliation_report.json` records how the sources agree
with each other (combined versus individual timetable page match, one roster
page per class, assessment entries per class).

Reviewed exceptions are pinned in `database/official/roster-data-audit.json`
(version 7): the restored B5 L17 row, the 106 religion classifications the
school confirmed in writing from names, and the explicit rule that a birth date
or guardian is never inferred from a name or a class label.

All four legs of `REQ-6.5` are therefore present and proved: source inventory,
dry run (no row, no marker), exceptions, and a traceable idempotent import. The
proof is `php tests/official-seed.php` **48/48** on a throwaway database — 17
classes, 778 + 540 learners, 1 318 active enrolments, 557 slots, 45 assessment
rows, exact provenance, and a forced re-run that duplicates nothing — plus
`php tests/official-roster-data.php` **20/20** over the committed source files.

**Data the school still owns:** guardian relationships with contacts (the source
prints no guardian column), opening finance balances, and staff employment
records beyond the timetable's printed teachers. These are intake items under
`docs/institutional-handover-package.md` §A, not an unimplemented
reconciliation, and nothing was inferred to fill them.

## D-006 — A second writer is active in this working tree

**Status:** operational constraint.

Between the previous assistant turn and this one, files under `app/services`
(Baccalaureate), `database/official`, `docs/`, `lang/`, `tests/` and `views/`
changed (mtimes 01:18–01:29), and the HTTP suite count moved from 1 280 to
1 524 assertions with the same `tests/http/run.php`. The tree is therefore being
edited by another process or session.

**Decision:** the working tree was archived to
`I:/Nizam-Checkpoints/20261126-020007` (218 files, 1.7 MB, sha256
`fc157f081eeb6f721fb253f676b1905582b79f71120627bde4669ff0a1630d39`) before any
edit. Work in this session avoids the files that writer owns (Baccalaureate
service/repository/views, `docs/system-audit.md` beyond targeted count
corrections) and does not rewrite them wholesale.

**Consequence:** both measured HTTP counts are recorded in
`docs/verification-evidence.md`; the discrepancy is explained by concurrent
edits, not by a flaky test.

## D-007 — No deployment, commit, push or production contact

**Status:** superseded on 2026-11-29 by the owner's written release authorization
(recorded in D-020). The constraint below governed every pass up to that point
and is kept as history.

Nothing was committed, pushed, merged, deployed or executed against production.
Real school data was read only. External notifications and payment actions were
not triggered. Any requirement needing a live deployment stays `BL` or `IU`, and
the final report says so. `REQ-32.18` (fresh online install verified on a real
host) is therefore `BL`: no deployment target is authorized from this
environment.

## D-008 — UX decisions kept reversible

**Status:** decided.

Where the specification leaves matters of presentation open (e.g. whether a
rubric observation is editable after saving), the choice is stated on screen and
in code comments rather than left implicit: drafts are correctable, finalised
records are history. No hidden mutability.

## D-009 — Guardian Baccalaureate visibility follows school policy

**Status:** blocker for `REQ-P.9`.

The guardian portal can already explain a learner's own result and withhold
internal working. Whether, and how much of, the Baccalaureate calculation a
guardian may see is a **school policy decision** that has not been issued in
writing. The policy engine is implemented and gated; the row stays `BL` rather
than encoding an assumption about what a parent is entitled to see.

## D-010 — RPO/RTO are agreed targets, not an engineering wish

**Status:** blocker for `REQ-T.3`.

A recovery-point/recovery-time objective is a school decision about acceptable
data loss and downtime. No such agreement exists here, and inventing a number
would create a false guarantee. Backups, restores and integrity checks are
verified (`tests/backup-restore`, `tests/retention`); the documented objective
stays `BL` until the school agrees one.

## D-011 — The final completeness audit must be independent

**Status:** blocker for `REQ-W.1`.

An institutional completeness audit signed by the team that built the system is
not independent evidence. The audit pack is reproducible (the reconciled
register, the generated institutional map, the access matrix, the role guides and
the green suites), but the sign-off requires an external auditor. The row stays
`BL` rather than self-certified.

## D-012 — Three optional capabilities await a written scope decision

**Status:** blocker for `REQ-F.2`, `REQ-I.2`, `REQ-L.3`.

The specification makes medication/first-aid events, curriculum resource
collections and budgets/procurement/petty cash conditional on the school
operating them. No written confirmation of scope exists. Implementing them now
would create an unowned process and, for medication and money, a workflow with
no accountable operator. The rows stay `BL` until the school confirms in writing
that it operates the capability and names its owner; they are not "not started"
work the team can pick up on its own.

## D-013 — Article 8 lists six components but conditions 60% on weekly and monthly only

**Status:** resolved as a configurable policy, not as one interpretation.

Article 8 names six categories — project, weekly assessment, homework/classroom
performance, behaviour/attendance, monthly assessment 1, monthly assessment 2 —
and then makes the first sitting conditional on completing 60% of the weekly and
monthly assessments *of each subject*. The literal condition and the six-part
structure are different rules, and the text does not settle which one governs
the gate. The platform therefore does not choose for the school:

- `eligibility.gate_scope = weekly_monthly_per_subject` (default) applies the
  literal per-subject weekly+monthly rule.
- `eligibility.gate_scope = all_year_work` applies the same 60% threshold to
  the weighted six-component record.
- `eligibility.counted_statuses` (default `["scored"]`) decides what "completed"
  means: a zero mark counts, an absence, excuse, exemption or missing paper does
  not, and a cancelled assessment leaves both numerator and denominator.

Both scopes produce one eligibility status, one student explanation and one
printed rule table. The decision is recorded so that changing the school's
reading later is a policy edit, not a code change.

## D-014 — Article 7 preserves all attempts but does not settle the year scope

**Status:** resolved as a configurable policy.

Article 7 requires every attempt to be preserved and the highest mark per
subject to count. It does not say whether the best mark from an earlier year
carries into a repeat year. `final_result.attempt_scope` defaults to
`same_year` (only attempts whose exam belongs to the current year) and can be
switched to `all_years`. The certificate total now reads the union of
`exam_scores` and the append-only `exam_attempts` ledger, so a retake recorded
only in the ledger reaches the total; before this pass it did not.

## D-015 — Article 6's prerequisite cannot be computed from the records held

**Status:** resolved as an explicit, evidenced statement.

Article 6 permits a third-year track change only after the learner studies the
new track's specialisation (the second-year specialisation subject plus the two
third-year specialisation subjects). The platform holds no subject-registration
ledger for previous years, so it cannot prove this from data. The track-change
screen requires the school to name the subjects studied and the document that
proves it, and refuses the change without both. The alternative — inferring the
prerequisite from a class label — would invent the very fact the article makes
conditional.

## D-016 — Replacement-examination scheduling is an external boundary, not a hidden gap

**Status:** implemented and tested; `REQ-5.11` is `VC`. One operational question
remains and is no longer a software blocker.

Article 10 gives a free second opportunity. The platform records the case, the
medical report, the approval, the grant and the date the opportunity is used,
and it refuses a second use; it also flags excused attendance with no approved
case.

**What changed on 2026-11-29.** Migration 107 adds the sitting layer that was
missing: `exam_sittings`, `exam_sitting_candidates` and
`exam_sitting_invigilators`, with a PostgreSQL twin. `ExamSittingService` owns
the rules — a real date and time window, an optional room/subject/class scope,
room and invigilator overlap refusal, learner overlap refusal, capacity,
replacement candidates that require an approved, unused Article 10 opportunity
or a written authorisation reference, publication only with candidates and a
lead invigilator, notices to invigilators and linked learner accounts,
attendance for every candidate before completion, and cancellation with a
written reason. Nothing is deleted; assignments are ended and sittings are
cancelled. `/exams/{id}/sittings` and `/exam-sittings/{id}` are AR/EN and linked
from the exam list. `tests/exam-sittings.php` **74/74** proves every rule.

Authorising the opportunity (`REQ-5.10`) and scheduling the sitting
(`REQ-5.11`) remain distinct records: the scheduler cannot invent an
entitlement, and the case file does not silently become a timetable.

**Operational question for the school (not a software blocker):** who operates
the scheduler — the school's examinations office or the ministry — and who may
approve and publish a replacement sitting. Nizam now provides the tool; the
school's procedure governs its use. The timetable stores period numbers without
clock times, so a teaching-versus-sitting clock conflict cannot be computed and
is not claimed; sitting-versus-sitting room, invigilator and candidate conflicts
are enforced.

## D-017 — Baccalaureate rollout is year-dependent, and the tests must respect it

**Status:** measured behaviour, not a defect.

`grade_tracks` enables the Baccalaureate framework for grades 1–2 in 2026/2027
and adds grade 3 in 2027/2028; the school's own class data agrees (grade 2 has
the six Baccalaureate pathways, grade 3 is general secondary in the active
year). As a consequence, a third-year Baccalaureate class created in 2026/2027
is correctly excluded from the Baccalaureate read model, and a readiness
document or track change for it is refused. The document-artifact fixture was
moved to grade 2 for this reason; the rules were not changed to make a test
pass.

## D-018 — Staff record scope is a school policy, not a technical default

**Status:** open decision; `REQ-14.7` and `REQ-32.27` are `BL` until it is answered.

Portal users cannot reach another family's child: the HTTP IDOR block and
`tests/portal-workspaces.php` prove the refusal. Staff office screens are
permission-scoped, not ownership-scoped — any `students.view` holder may open any
learner profile and any `exams.view` holder any class's score sheet or ranking.
Whether a teacher should be limited to the classes they teach or lead, and which
roles keep school-wide access, is the school's decision. No ownership rule was
invented, because doing so would silently remove access the school may rely on.
The consolidated question and sign-off row are in `docs/decision-package.md`
(D-018). When answered, implement the rule beside the permission gate, extend
the IDOR suite to staff routes, and move both rows to `VC`.

## D-019 — The source inventory is written by the school

**Status:** open decision; `REQ-26.1` is `BL` until the inventory exists.

The register at `/sources` (migration 105, `tests/source-registry.php` 48/48)
records sources, owners, review dates and retirement. It ships empty because a
seeded list of spreadsheets, shelves and inboxes would be fiction. The school
supplies the list; the software supplies the register, the review history and
the overdue count.

## D-020 — The owner authorized the release, staging and a conditional production deploy

**Status:** decided; production still gated by the external approvals.

The owner authorized, in writing, the Git commit/push/promotion, the build of the
production artifact, a staging deployment, a production deployment **only** after
the mandatory gates pass, production migrations after a backup and a validated
rollback, smoke tests, and fixing genuine release-blocking defects. Railway
authentication and a Docker runtime were installed to do that work. The
authorization does not create the missing external facts: legal review
(`REQ-18.6`), staff record scope (`REQ-14.7`/`REQ-32.27`), agreed RPO/RTO
(`REQ-T.3`), the independent audit (`REQ-W.1`) and the school roster
(`REQ-6.5`/`REQ-26.1`) remain open, so production stays on the last verified
deployment and is not used as a test bed.

Measured facts under this decision: release commit `692ed9d` pushed; staging
environment `staging` built and served from the release line; production's live
deployment remains `bca12f69` (2026-11-23, commit `cf4a53f`). A production build
of `692ed9d` was attempted on 2026-11-29 and **failed** (`e43aadca`); it never
served traffic and is not reported as a deployment. Production auto-deploy is
disabled on the service so a push cannot silently replace the live deployment.

## D-021 — The board template is read-only oversight

**Status:** decided; the shipped seed is the definition.

A fresh install grants the `owner` template every `*.view` permission plus
`reports.export` and `backups.run` — 111 rights. The developer database carried
21 additional hand-granted management rights on that template. Those were drift,
not design (the same drift migration 021's header describes for `admin`), and
they made every generated document describe a school no installer produces. The
developer database was aligned to the shipped baseline; the release code was not
widened. Oversight means reading and exporting, not administering.

## D-022 — A learner's reflection is written only by the learner

**Status:** decided; enforced for new and existing installs.

`reflections.write` belongs to `student` alone. The administrator's
self-maintaining seed grant used to include it, which let an adult author a
learner's private reflection on a clean install. The seed cross-join now excludes
the permission, and migration `113_learner_only_reflection_write` revokes it from
every non-learner role on an install that already holds it. `tests/access-matrix.php`
asserts the resulting grant map on both a fresh and an upgraded database.

A later path had the same effect: saving the Administrator role rebuilt its
authority from the whole catalogue, so any edit or rename of that role silently
re-granted the right. `RoleService` now rebuilds the administrator's authority
from every code **except** the learner-exclusive ones, and `tests/roles-governance.php`
fails if an edit ever hands `reflections.write` back to an adult. Found by the
clean-install HTTP suite, not by the upgraded developer database.

## D-023 — One production image

**Status:** decided.

Railway builds `packaging-online/Dockerfile`; the root `Dockerfile` and the
`docker/` directory were removed so there is exactly one artifact to verify. The
root `railway.json` sets `build.dockerfilePath`, the `/healthz` health check, one
replica and restart-on-failure. Railway's `builder` enum has no `DOCKERFILE`
value, so the dockerfile path is set directly on the service instance.

## D-024 — A fresh install must grant exactly what an upgrade grants

**Status:** decided; regression-tested.

The shipped install and an upgraded install are the same school. Migrations that
grant by role code must therefore run after those roles exist, or a fresh install
silently drops grants an upgraded install keeps. The legacy `admin` and `staff`
templates are created inside the migration that creates the other seventeen role
templates, before any module grant runs. The portability fixes in `047`, `048`,
`099`, `111` and `112` follow the same rule: a guarantee is kept, but a MySQL 8.4
incompatibility is removed rather than the guarantee.

## D-025 — Railway config-as-code: keep `railway.json`, the service already pins the build

**Status:** decided for this release; revisit when the IaC DSL can express a Dockerfile path.

Railway's CLI warns that `railway.json` is deprecated and prints a **2026-12-01**
date, while the current documentation says existing files keep working until
**2027-01-01** (hard cutoff) and that new services cannot opt into Config as Code.
The replacement is `.railway/railway.ts`.

Measured on 2026-11-30: `railway config migrate` (dry run, CLI 5.57.7) emits
`service(...)` with the health check, timeout and replicas, but writes the
dockerfile path only as a comment — the DSL has no field for it. Applying the
migration and deleting `railway.json` would therefore drop the one setting that
makes the build produce the verified image. The build settings are not only in
the file: `serviceInstanceUpdate` already stores `dockerfilePath =
packaging-online/Dockerfile`, `healthcheckPath = /healthz`,
`healthcheckTimeout = 120`, `restartPolicyType = ON_FAILURE` and
`restartPolicyMaxRetries = 5` on both the production and staging service
instances, confirmed by GraphQL on the same date. The file and the service agree.

So the repository keeps its single `railway.json` for this release, and the
migration is deferred until the authoring DSL can declare the image build or the
service setting is the sole source of truth. No `.railway/` file is committed
half-migrated, because a plan generated from it would not describe the build that
was verified.

## Open questions for the school (not blocking current implementation)

1. Which educational frameworks are actually in use per grade, in writing?
2. Are fees, waivers and instalments administered in Nizam, and with what
   approval limits?
3. Is payroll, procurement or transport administered by the school itself, or
   only referenced?
4. Who owns retention decisions for admissions, examination and safeguarding
   records, and for how long?
5. Is a gate/pickup operation run with staffed supervision that Nizam should
   record?
