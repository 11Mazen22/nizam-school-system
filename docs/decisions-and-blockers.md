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

## D-005 — Real school data reconciliation needs source files

**Status:** blocker for `REQ-6.5`, `REQ-26.1`.

The live database holds authentic records (1 318 students, 38 teachers, 29
classes, 81 permissions, 103 tables), and the import machinery with dry-run,
duplicate detection and audit exists. A *reconciliation report* requires the
school's original registers to compare against; they were not supplied, and
fabricating them is forbidden.

**Decision:** import tooling is verified with synthetic fixtures in disposable
databases; the real database is read-only for this work.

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

**Status:** standing constraint (from the specification and the plan).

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
