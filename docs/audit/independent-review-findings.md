# Independent review — Nizam school management system

**Audit date:** 2026-11-29 (local), snapshot taken at **04:23**.
**Repository:** `I:\Nizam-School-System` (working tree dirty; another writer was active during the audit).
**Scope:** requirements honesty, authorization/IDOR, data integrity, Baccalaureate correctness, security, privacy, documentation drift, and test quality.
**Mode:** read-only. No application file, migration, database row, or installed copy (`C:\Program Files\Hadaba Al-Ahram School`) was modified. The only file written is this report.

---

## 1. Method and limits

**Method**

- Static read of the live tree: controllers, services, repositories, middleware, routes, views, migrations, tests, and the requirement register.
- Read-only SQL against the local MariaDB `nizam` database through the application bootstrap (role/permission joins, row counts, schema definitions).
- Read-only executions of suites that do not write:
  - `php tests/route-integrity.php` → **6/6**
  - `php tests/dead-actions.php` → **10/10**
  - `php tests/metric-catalogue.php` → **30/30**
  - `php tests/privacy-controls.php` → **30/30**
  - `php tests/data-classification.php` → **19/19**
  - `php tests/docs-consistency.php` → **24 passed, 2 failed**
- Sampling of 30+ register rows (sections 5, 8, 13, 18, 19, 21, 26, 32) against the code and tests they cite.

**Snapshot (04:23, while the tree was moving)**

| Fact | Value |
|---|---|
| Controllers / repositories / services | 96 / 89 / 140 |
| View templates / test files | 263 / 126 |
| Routes | 666 (252 GET + 414 POST) |
| Base tables / permissions / modules / roles | 188 / 133 / 40 / 19 |
| MySQL / PostgreSQL migration files | 104 / 110 (duplicate 104 and 105 prefixes in both trees) |
| English language keys | 6,920 |

The tree changed twice during the audit: at ~03:50 it measured 94/87/138/259 and 650 routes; at ~04:10, 95/88/139/262 and 662 routes. `docs/developer_guide.md` and `docs/system-audit.md` were rewritten by the other writer between two runs of `docs-consistency` (22/4 → 24/2). Findings below therefore cite **code paths and functions**, with line numbers as of the 04:23 snapshot; line numbers may shift.

**What was NOT verified**

- No HTTP server session, no browser, no screenshots, no visual/responsive checks.
- No database-mutating suite was run (`finance-governance`, `history-preservation`, `interventions`, `attendance-policy`, `baccalaureate-readiness`, `exam-attempts`, `backup-archive`, `http/run.php`).
- No PostgreSQL behaviour was exercised; only the MySQL database was inspected.
- No primary legal source (Ministerial Decision 150/2026, Articles 7/8/10) was available; the register's legal characterisations are taken as claims, not facts.
- Migration files were counted, not reconciled one-by-one against the `migrations` table.
- The question "should a teacher see every learner?" is a school policy decision; this report treats the register's explicit claims as the contract.

---

## 2. Findings

| ID | Severity | Area | File:line | What is wrong | Evidence | Fix | Regression risk |
|---|---|---|---|---|---|---|---|
| **F-01** | **High** | Privacy / authorization | `app/controllers/StudentController.php:161-164`; `views/students/show.php:762,798-807`; `app/helpers/functions.php:328` | `/students/{id}` loads and renders health records under `welfare.view`. `teacher` and `class_teacher` hold `welfare.view` and `students.view` but not `health.view`, so every teacher can read any learner's medical title and details. The sidebar Health link is gated by `welfare.view`, so teachers see a link that the `/welfare/health` route then refuses with 403 — data visible where the gate says it should not be, and a dead link where it should be. | The controller fetches `healthForStudent($id)` inside `if (hasPermission('welfare.view'))`; the view renders `healthRecords` inside the same welfare card, including `$record['details']`. Live role query: teacher = `exams.view, reports.view, students.view, welfare.view` (no `health.view`). Route `/welfare/health` requires `health.view` (`public/index.php:1036`). The privacy suite only asserts the route guard and the role bit (`tests/privacy-controls.php:109-111`), not the profile render path. Contradicts REQ-8.4 (line 150), REQ-F.1, REQ-18.4 (line 252), REQ-32.15 (line 388). | Gate the health block (and the welfare card's health section) on `health.view`; keep discipline on `welfare.view`. Gate the sidebar item on `health.view`. Add a regression assertion that a teacher's `GET /students/{id}` contains no health title or details. | Teachers lose medical data on the profile — which is the stated intent of REQ-8.4. Health officers and student affairs keep it. |
| **F-02** | **High** | Authorization / IDOR | `public/index.php:662,721`; `app/controllers/StudentController.php:124-246`; `app/controllers/DocumentController.php:284-320`; `app/services/Documents/Types/ReportCardDocument.php:31-34`; `app/controllers/ExamController.php` (`scores`, `ranking`) | Record-scoped screens are guarded by a module permission only; there is no ownership, class, or assignment check. Any `students.view` holder can open any learner by id. Any `exams.view` holder can render any learner's report card through `/documents/report-card?student_id=N` and can open any class's score sheet or ranking with `?class_id=N`. The register claims foreign identifiers are refused. | `StudentController::show` calls `students->find($id)` with no scope. `DocumentController::authorize()` checks only the document type's permission plus its classification; `ReportCardDocument::permission()` is `exams.view` and builds from the query's `student_id` with no owner check. `ExamController::scores`/`ranking` accept any `class_id` in the active year. Register REQ-32.27 (line 400) says "Every record-scoped route sits behind a permission guard, and the IDOR block proves foreign identifiers are refused"; REQ-14.7 and `docs/security-asvs-review.md:113` rely on the same idea. | Decide the policy explicitly: scope staff screens to homeroom/subject assignments, or add `students.view.all` / `exams.view.all` for office roles. Enforce per-record ownership in the document types. Extend the IDOR suite to staff routes, not only portals. | Teachers lose access to learners outside their classes; principal/registrar need an explicit school-wide permission. |
| **F-03** | **High** | Authorization / privacy | `public/index.php:435`; `app/controllers/ApprovalController.php:22-33`; `app/repositories/ApprovalRepository.php:53-67,84-96`; `app/services/ApprovalService.php:159-177,328-338` | `/approvals` requires only authentication. `history(50)` and `counts()` are unfiltered, so parent and student accounts see the last 50 decisions, including subject labels (student names on finance waivers, teacher names and leave types on HR), notes, actors, and timestamps. `pending()` is permission-filtered, which hides the problem from a casual test. | Route: `RoleGuardMiddleware::requiresAuth()` only. Controller passes `$service->history(50)` to the view, which renders every column. `ApprovalRepository::history()` has no WHERE on source or permission; `counts()` groups all sources. `subjectLabel()` composes `student_name` and `teacher_name`. | Filter history and counts with the same `canDecide()` source map used by `pending()`, or require an approvals permission on the route and hide the history card from portal roles. Add a test that a parent/student session gets no decision rows. | Office roles keep their filtered history; portal roles lose a screen they should never have reached. |
| **F-04** | **High** | Baccalaureate correctness | `app/repositories/BaccalaureateReadinessRepository.php:564-594`; `app/services/BaccalaureateReadinessService.php:421`; `app/repositories/ExamRepository.php:375-393`; `app/services/ExamRetakeService.php:60-80` | The certificate total ignores the configured retake rule. `highestSubjectMarks()` unions the effective `exam_scores.score` with every `exam_attempts` row and orders by percentage DESC; the first row per subject wins. The result is always the **highest** attempt, even when the school configured `first` or `latest`. The service's own docblock says the decree "requires the selected attempt per subject". | The SQL's `ORDER BY (score / max_score) DESC` and the per-subject "first row wins" loop. `setEffectiveScore()` overwrites `exam_scores.score` with the rule-selected value, so the union re-admits every attempt. `select()` implements `first` / `latest` / `highest`. Register REQ-5.5 (line 113) says the rule is a school setting and "recomputes the reported result". | Select one attempt per subject with `ExamRetakeService::select()` (base + attempts in order), or read the effective score only. Add a test that sets `rule=first` and `rule=latest` and asserts the certificate total and printed document. | Totals change for learners with retakes. Run a controlled recompute and show old/new values in the audit trail. |
| **F-05** | **High** | Data integrity | `app/controllers/ExamController.php:251-252`; `app/services/ExamRetakeService.php:189-205,170-182`; `app/repositories/ExamRepository.php:375-393` | Changing `exam.retake_rule` writes the setting and then loops over every score row for the active year, rewriting `exam_scores.score` in separate statements with **no transaction** and **no per-row correction log**. A failure mid-loop leaves the year mixed under two rules, and the setting is already committed. Only the rule-set row and one aggregate rewrite row are logged; no per-mark old/new/reason is kept. | `setRetakeRule()` calls `setRule()` then `recomputeYear()`; `recomputeYear()` loops `scoreRowsForYear()` and calls `recompute()` per row; `recompute()` returns old/new but writes via `setEffectiveScore()` without `logCorrection()`. `record()` does log corrections; the bulk rewrite does not. | Wrap `setRule` + `recomputeYear` in `DbTransaction::run`, compute all new values first, write in one pass, and log one correction per changed row (old, new, reason `retake_rule`, actor). Refuse or explicitly warn when the target year is closed. | More audit rows and a longer write lock; acceptable for a rule change. |
| **F-06** | **Medium** | Data integrity | `app/repositories/WelfareRepository.php:196-199`; `app/services/WelfareService.php:181-185`; `app/repositories/AssessmentRepository.php:255-259,390-395`; `app/services/WeeklyAssessmentService.php:301-330`; `tests/history-preservation.php:86-93` | Health records and weekly assessments (with their scores) are **hard-deleted**. Health deletion leaves only an activity row with the id, no content. Assessment deletion copies the scores into the activity context (so the values are in the log), but the rows themselves are gone and the log is not a restorable record. `history-preservation` declares that history tables have no destructive DELETE but scans only eight tables, so these deletes sit outside its claim. | `DELETE FROM health_records` and `DELETE FROM assessments` / `assessment_scores`. Routes: `POST /welfare/health/{id}/delete` (`public/index.php:1038`, `health.manage`) and `POST /assessments/weekly/{id}/delete` (`public/index.php:579`, `exams.manage`). The protected list is students, users, teachers, guardians, payments, student_invoices, exam_scores, exam_attempts. | Soft-delete or cancel with a reason and actor; keep the scores. Add `health_records`, `assessments`, `assessment_scores` to the static scan. Require a written reason and a confirmation. | UI needs archived/void states; storage grows. |
| **F-07** | **Medium** | Baccalaureate correctness | `app/services/ExamRetakeService.php:121-125,60-80`; `app/repositories/ExamRepository.php:364-372` | A retake can be recorded when no first-sitting row exists. `freezeBase()` is an UPDATE that silently affects 0 rows, `appendAttempt()` writes attempt number 2, and `select(base=null, attempts, 'first')` then returns the retake as the "first" result. The ledger has a gap at #1 and the `first` policy is wrong for that learner. | `record()` never checks `baseScoreFor()` before `freezeBase()` + `appendAttempt()`. `maxAttemptNumber()` returns 1 with no rows, and the code forces `max(2, ...)`. `select()` treats a null base as "no first sitting" and lets attempt 2 become `$all[0]`. | Require a recorded first sitting before accepting a retake, or insert a base row with an explicit reason. Enforce attempt-number continuity. | Staff must enter the first sitting first; add a refusal test. |
| **F-08** | **Medium** | Requirements honesty | `docs/requirements-register.md:112` (REQ-5.4), `:111` (REQ-5.3) | REQ-5.4 is marked **VC** while its own text says "the statutory 85% question is still not answered by the platform". REQ-5.3's text says "REQ-5.4 stays BL". Rule 3 says policy, legal, and threshold requirements default to BL. The register contradicts itself and inflates the VC count. | The two quoted rows. `docs/implementation-status.md` reports 253 VC / 9 BL, generated from these statuses. | Set REQ-5.4 to BL, or split it: "structure implemented and tested" (VC) from "statutory threshold confirmed" (BL). Correct the 5.3 cross-reference. | Completion percentage drops by one row; no code change. |
| **F-09** | **Medium** | Documentation / contract | `database/official/academic-rules.json:228`; `app/services/AcademicRulesService.php:317`; `docs/requirements-register.md:111` | The register documents `gate_scope` values `weekly_monthly_per_subject` and `all_year_work`. The shipped policy and code use `weekly_monthly`. The code treats anything other than `all_year_work` as per-subject, so a typo is silently accepted and the documented identifier is not what ships. | JSON line 228 `"gate_scope": "weekly_monthly"`; service default at line 317; `BaccalaureateReadinessService.php:797` branches only on `all_year_work`. | Align the identifier (and the JSON comment), validate the enum in `gateScope()`, and add a test for an unknown value. | Settings that stored the old string keep working via the default branch; validation may reject a typo that used to pass. |
| **F-10** | **Low** | Requirements honesty | `database/official/academic-rules.json:249`; `app/services/AcademicRulesService.php:289`; `docs/requirements-register.md:112` | REQ-5.4 says "There is deliberately no built-in threshold ... nothing gates an examination", but the shipped policy carries `min_attendance_percent: 85` and the service falls back to 85. It is used only for the school's attendance alert (`meets_attendance_threshold`), not the exam gate, but the register's unqualified claim is false and the two uses are not distinguished. | JSON line 249; service line 289 `SettingsService::get('academic.attendance_min_percent', $rules['min_attendance_percent'] ?? 85)`; `AttendancePolicyService.php:134-137` says it is "deliberately not called eligible". | State the distinction explicitly ("alert default 85; no eligibility gate"), or remove the default and require a school setting. Add a test that no rule means no gate and no percentage. | Alerting behaviour changes if the default is removed. |
| **F-11** | **Medium** | Documentation drift | `HANDOFF.md:85-86`; `docs/requirements-register.md:77,375,398`; `docs/developer_guide.md:170-184`; `docs/system-audit.md:27-41`; `tests/docs-consistency.php:260-265` | The canonical documents present different inventories. At 04:23 the live tree is 96/89/140/263 views, 252+414=666 routes, 133 permissions, 188 tables. HANDOFF says 129 permissions, 184 tables, 94/87 controllers/repositories, 245+388 routes. REQ-2.2 says 84/76/120/242 views, 232+358, 127 permissions, 163 tables. REQ-32.2 says 89 capabilities / 624 processes / 243+381 / 90 controllers. REQ-32.25 says 236 templates / 82 controllers. `php tests/docs-consistency.php` returns **24 passed, 2 failed** (HANDOFF permission and base-table counts), while REQ-2.2 claims **13/13**. | The run output and the quoted lines. Earlier in this audit the same command returned 22/4 before the guides were rewritten, so this is live drift, not a one-off. The register rows were unchanged while the guides moved. | Make one generator the source and have the register cite it by reference, not copy numbers. Fix or generate HANDOFF. Include the register's inventory claims in `docs-consistency`. | None. |
| **F-12** | **Medium** | Test quality | `tests/access-matrix.php:138-148`; `docs/requirements-register.md:150` | The governance suite hardcodes 19 roles, **129** permissions, **39** modules, and **128** admin grants. At the 04:23 snapshot the live catalogue is 19 / **133** / **40** / **132**, so at least three checks fail and the doc-match check cannot pass after regeneration. REQ-8.4's "13/13" is not true at audit time. Adding a permission breaks governance tests by design. | Static checks at lines 139-148; live counts; `renderMatrix()` builds from the live `permissions` table. The test was not run because it rewrites `docs/access-matrix.md`. | Assert invariants instead of absolute counts: admin holds every permission except `reflections.write`; every module is non-empty; role sets are exact. Compare the doc to a freshly rendered matrix. | Tests tolerate legitimate catalogue growth. |
| **F-13** | **Medium** | Test quality / coverage | `tests/privacy-controls.php:72-86,109-111`; `tests/history-preservation.php:86-93`; register rows 32.15 and 32.8 | The privacy suite asserts the health **route** guard and the teacher **role bit**, but not the alternate render path that leaks health (F-01). The history suite's protected list omits `health_records`, `assessments`, and `assessment_scores` (F-06). Both suites pass while the defects exist, and the register cites them as proof. | The sensitive-route map includes `/welfare/health` but not `/students/{id}`; the teacher assertion checks `in_array('welfare.view') && !in_array('health.view')`. The static scan list is eight tables. | Add a render/HTTP assertion that a teacher's student profile contains no health data, and add the delete routes/tables to the history scan. | The suites will fail until the defects are fixed (intended). |
| **F-14** | **Low** | Data governance | `app/services/DataClassificationService.php:73-82`; live `data_domains` / `data_dictionary_fields` | The classification matrix renders "the live count of documented fields per level" from an empty dictionary, so every level shows **0 fields**. The control is enforced by hard-coded document levels, not by a populated field registry; the register reads as if fields are classified. | DB counts at 04:23: `data_domains = 0`, `data_dictionary_fields = 0`; `matrixWithCounts()` reads `sensitivityCounts()`. | Seed the dictionary for health, discipline, finance, guardian, and exam fields, or label the matrix as declarative and the counts as zero until populated. | Data-only seeding. |
| **F-15** | **Low** | UX / authorization surface | `app/helpers/functions.php:328`; `public/index.php:1036` | The sidebar Health item is gated by `welfare.view` while the route requires `health.view`; teachers see a link that returns 403. This is the mirror image of F-01. | Nav definition uses `welfare.view`; the GET route uses `health.view`. | Gate the nav item on `health.view`. | Teachers lose a dead link. |
| **F-16** | **Low** | Test isolation | `tests/fixture-isolation.php:71-83` | The QA signature scan covers seven tables (students, teachers, classes, invoices, payments, roles, users). Suites that create rows in newer tables (assessments, exam_attempts, baccalaureate_exception_cases, attendance_policy_rules) can leave data the scan will not see. A live scan of the listed signatures returned 0, so no current contamination was found. | The signature list; live `baccalaureate_exception_cases`, `exam_attempts`, `assessments`, `attendance_policy_rules` all 0 rows. | Derive signatures from every table a writing suite touches; add the newer fixtures. | None. |

**Totals:** 5 High, 7 Medium, 4 Low (16 findings).

---

## 3. The five most serious, in plain terms

1. **F-01 — The medical register is not actually restricted.** The `/welfare/health` route is gated correctly, but the same rows are printed on `/students/{id}` for anyone with `welfare.view`. Every teacher has that permission; teachers do not have `health.view`. So the control the register describes as "health is now a gate of its own" is bypassed by the profile screen, and the sidebar even advertises the health page to teachers.
2. **F-02 — "Record-scoped" authorization is a permission check, not an ownership check.** A teacher can open any learner's profile, any report card, and any class's score sheet or ranking by changing an id. The register's claim that foreign identifiers are refused is true for portals, not for staff screens.
3. **F-03 — The approval inbox leaks decision history to every logged-in account.** Parents and learners can open `/approvals` and read student names, HR leave details, notes, and approvers from the last 50 decisions, because only authentication guards the route and history/counts are unfiltered.
4. **F-04 — The Baccalaureate certificate can contradict the school's retake policy.** The certificate total always takes the best attempt, even when the school configured `first` or `latest`; the score sheet and the printed certificate can therefore disagree for the same learner.
5. **F-05 — Changing the retake rule rewrites the year without a transaction or a per-mark reason.** A mid-loop failure can leave part of the year on the old rule and part on the new, and the audit shows one aggregate row instead of the marks that changed.

---

## 4. Claims verified true

These are the register/README claims I could reproduce or confirm in the live tree:

| Claim | Evidence |
|---|---|
| Every registered route resolves to a real controller method and every rendered view has a template | `php tests/route-integrity.php` → **6/6**, 666 handlers, 229 controller-rendered views |
| No dead GET links, dead POST forms, missing CSRF fields, or placeholder markers in screens/controllers/copy | `php tests/dead-actions.php` → **10/10**, 134 GET destinations, 400 POST forms, 142 POST destinations, 71 sidebar destinations, 0 placeholders |
| The dashboard/report/metric numbers reproduce from direct SQL | `php tests/metric-catalogue.php` → **30/30** |
| Privacy controls: route-level register gates, exact learner/guardian role sets, portal child scoping, two-officer disposal, legal holds | `php tests/privacy-controls.php` → **30/30** (coverage caveat in F-13) |
| The four-level classification matrix, document levels, and the `restricted` → `data.manage` gate | `php tests/data-classification.php` → **19/19**; `DataClassificationService::allows()` |
| CSRF coverage on browser forms | Only 7 POST routes lack `$csrf` on the same line: six machine endpoints (one `/backups/scheduled` and five `/scheduled/*`, all Bearer-token protected) plus the token-protected recovery console API |
| Session fixation and cookie hardening | `AuthService::attempt`/`verifyMfa` call `session_regenerate_id(true)`; session cookie is HttpOnly, SameSite=Lax, Secure on HTTPS; `use_strict_mode=1` (`app/middleware/SessionMiddleware.php:46-54`) |
| SQL injection resistance | No user-controlled interpolation found; `ORDER BY` columns are whitelisted (roster, executive status counts, account-link static map) |
| Upload/traversal resistance | `UploadService` normalises the basename, strips control characters, validates the real MIME with `finfo`, and uses `safeRelative()` for retrieve/delete |
| No hardcoded secrets in `app/` | Scan for literal password/api-key/secret/token assignments returned 0; no `.env` or key file is tracked |
| Payment integrity | `FinanceRepository::recordPayment` runs in a transaction, locks the invoice `FOR UPDATE`, validates the balance and closed periods; waiver decisions run in `DbTransaction` and apply once |
| Exam deletion protects recorded results | `ExamService::deleteExam()` refuses with `has_results` when `exam_scores` or `exam_attempts` exist; marks survive |
| Scheduled jobs are not open endpoints | `/scheduled/*` and `/backups/scheduled` call `ScheduledTokenGuard` (timing-safe `hash_equals` on a Bearer token) |
| Documents enforce type permission and classification, and exports are audited | `DocumentController::authorize()` checks the type permission and `allows($level)`; export writes a `document.export` activity row with format/bytes/pages |
| Portal child access is scoped to verified relationships | `/portal/family` resolves children from the guardian relationship rows; parent/student roles cannot open `/students/{id}` or `/finance` |
| Register arithmetic matches the generated summary | 262 rows, 253 VC, 9 BL — matches `docs/implementation-status.md` (the arithmetic, not the truth of each VC) |

---

## 5. Claims I could not verify

| Claim | Why not |
|---|---|
| HTTP suite **1,524** (and later **2,136**) assertions, 0 failed | Not run: it writes to the database and needs a live HTTP server |
| Browser QA: 27 screens at 360/390/768/1024/1366/1920, 465 checks, screenshots in `storage/qa/shots` | No browser session; no visual inspection |
| Performance figures (dashboard 64.5/68.8 ms, profile 90.6/116.9 ms, p95 ≤ 1000 ms) | Not run; the report file was not re-measured |
| `tests/backup-archive.php` 24/24 restores into a new database | Not run: it creates a database |
| `tests/finance-governance.php` 49/49, `tests/history-preservation.php` 19/19, `tests/interventions.php` 90/90, `tests/attendance-policy.php` 77/77, `tests/exam-sittings.php` 74/74, `tests/baccalaureate-readiness.php` 76/76 | Not run: they write data. Static call-site counts differ from the claimed totals because some checks sit inside loops, so the executed totals cannot be reproduced without running them |
| PostgreSQL twin behaviour (migrations, `ON CONFLICT`, constraints) | Only MySQL was inspected |
| Every migration file is applied and matches the `migrations` table | Files were counted (104 MySQL / 110 PG), not reconciled row-by-row |
| Legal/statutory content of Decision 150/2026 and Articles 7/8/10 | No primary source available in this environment |
| Whether teachers are *intended* to see all learners' profiles | Policy question; the register says no (REQ-8.4/32.27), the code says yes |
| `tests/access-matrix.php` 13/13 | Not run (it rewrites `docs/access-matrix.md`); statically it cannot pass at 133 permissions because it asserts exactly 129 |

---

## 6. Notes for the next pass

- The tree is a moving target. Re-run `php tests/docs-consistency.php` and re-read the register rows before quoting any count; the guides were rewritten during this audit.
- Fixing F-01 and F-02 is a policy decision as much as a code change. The safest sequence is: gate health on `health.view` (F-01), add a school-wide “view all learners” permission for the office roles, and scope teachers to their classes (F-02). Add the regression tests in the same change.
- F-04 and F-05 should be fixed together: one selection function, one transactional recompute, one correction row per changed mark. Otherwise the certificate and the score sheet will keep diverging.
- F-08 through F-12 are documentation/contract issues. They are cheap to fix and they materially improve the credibility of the register: a VC that cites a failing test is worse than an honest BL.

---

## Appendix — register sample (33 rows)

Legend: **P** = confirmed in this audit (static path plus the named check where it was run). **U** = the code path exists but the named evidence was not run, so the claim is unconfirmed. **F** = contradicted or defective; the finding is named.

| Register row | Verdict | What I checked |
|---|---|---|
| REQ-5.1 Frameworks separated | U | `AcademicRulesService::FRAMEWORKS` exists; the cited tests were not run |
| REQ-5.2 Policy versioning | U | Snapshot service and migration 092 exist; replay test not run |
| REQ-5.3 Gate scope | F | Documented `weekly_monthly_per_subject` is not the shipped `weekly_monthly` (F-09); the 76/76 claim itself was not run |
| REQ-5.4 Attendance threshold | F | VC while its own text says the threshold is unanswered; 85 fallback (F-08, F-10) |
| REQ-5.5 Retakes and highest score | F | Certificate total ignores `first`/`latest`; retake can precede a first sitting (F-04, F-07) |
| REQ-5.6 Policy replay | U | Replay service exists; test not run |
| REQ-5.7 No unreviewed legal claim | P | The row points at `docs/decisions-and-blockers.md`; the document exists and records the open decisions |
| REQ-5.8 Track change | U | `TrackChangeService` and migration 105 exist; `tests/track-change.php` not run |
| REQ-5.9 Track-change history | U | Append-only table exists; test not run |
| REQ-5.10 Article 10 exceptions | U | `BaccalaureateExceptionService` and migration 106 exist; test not run |
| REQ-5.11 Exam sittings | U | Sittings service exists; the 74/74 claim was not run and the static call count is lower because of loops |
| REQ-8.4 Health restricted | F | Teachers read health through `/students/{id}` (F-01) |
| REQ-13.1 Only real fees | U | `FeeApplicabilityService` and `tests/finance-applicability.php` exist; test not run |
| REQ-13.2 Balances traceable | P | Payment path is transactional with `FOR UPDATE` and balance/period validation |
| REQ-13.3 Waiver rules | P | `FinanceGovernanceService` enforces amount, limit, reason, self-approval and one-time application; static inspection |
| REQ-13.4 Governance tables | P | Migration 083 tables exist and are intentionally unseeded; code paths match |
| REQ-13.5 Guardian projection | U | `tests/portal-family-balance.php` not run |
| REQ-18.1 Permission enforcement | U | `tests/roles-governance.php` not run |
| REQ-18.2 CSRF | P | Only the 7 machine/token endpoints lack the browser token; all browser POST forms carry it |
| REQ-18.3 Upload safety | P | `safeRelative`, real-MIME validation, basename normalisation; the 23/23 sweep was not run but the code guard is present |
| REQ-18.4 Classification enforcement | P | `restricted` requires `data.manage`; document types declare levels; exports are audited. Field counts are empty (F-14) |
| REQ-18.5 ASVS review | U | The document exists; the underlying controls were not re-tested |
| REQ-18.6 PDP Law | P | Correctly BL with a named open decision; no invented retention period found |
| REQ-19.2 Append-only follow-up | U | The interventions test was not run |
| REQ-19.4 Reasoned mark correction | U | `tests/exam-integrity.php` was not run; the correction path exists |
| REQ-21.1 One metric source | P | `php tests/metric-catalogue.php` → 30/30 |
| REQ-26.2 Import dry run | U | Preview/commit transaction code exists; the HTTP import block was not run |
| REQ-32.2 Subsystems not placeholders | F | Inventory figures are stale and disagree with the live tree (F-11); `dead-actions` itself passes 10/10 |
| REQ-32.3 Academic engine | F | Cites `baccalaureate-readiness.php` 63/63 while REQ-5.3 cites 76/76 for the same file (F-11/F-04); the run was not performed |
| REQ-32.8 History preserved | F | The static guarantee covers only eight tables; health and assessments are hard-deleted (F-06) |
| REQ-32.9 Portals scoped | P | Guardian children resolve from relationship rows; parent/student cannot open staff registers |
| REQ-32.15 Privacy controls | F | The suite passes 30/30 but misses the profile health path and the hard deletes (F-01, F-06, F-13) |
| REQ-32.19 Backup restore | U | `tests/backup-archive.php` creates a database; not run |
| REQ-32.25 No placeholders | P | `php tests/dead-actions.php` → 10/10, 0 markers; the row's 236/82 counts are stale (F-11) |
| REQ-32.27 No unauthorized record access | F | Staff routes are permission-only, not record-scoped (F-02) |

---

*Report produced read-only. The only file created is this one. No credentials, secrets, or personal student data are reproduced here.*
