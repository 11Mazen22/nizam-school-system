# School data reconciliation report — 2026/2027

**What this is.** The reconciliation between the school's own registers (the
documents it supplied) and what the release imports and tests assert. It is
written from the committed source package and from commands run on 2026-12-02
against a disposable database; it is not a claim about any live production
database, whose counts have not been read.

- School: مدرسة هضبة الأهرام الثانوية الرسمية لغات
- Governing administration: إدارة الهرم التعليمية
- Academic year: 2026/2027
- Package version: 7 (`database/official/roster-data-audit.json`)

## 1. Sources and inventory

| Source | Content | Where it is pinned |
|---|---|---|
| Rendered official roster pages (17 pages, A1–A9 / B1–B8) | Names, class position, printed gender section, religion marker, second-language cell | `docs/source/rosters/`, images under `docs/source/rosters/{A,B}/` |
| `قوائم اولي 2027.pdf` (roster PDF) | 17 roster pages | `docs/source/source_reconciliation_report.json` → `roster_pages` |
| `School_Timetables_Combined_2026-2027.pdf` and the 17-class ZIP | 17 printed class timetables | `latest_individual_vs_combined_page_matches` (all 17 pages match by extracted text) |
| `third_secondary_students.xlsx` | 540 third-secondary learners with national IDs | `database/official/third_secondary_students.xlsx` + `third-secondary-audit.json` |
| Subject/pathway catalogue and weekly assessment sheets | 17 subjects, pathway labels, 45 assessment rows | `database/official/pathways.json`, `weekly_assessments_A1_A9.json` |
| File checksums | Every source file | `docs/source/SHA256SUMS.txt` |

## 2. Source-to-source reconciliation

- The 17-page combined timetable PDF and the 17 individual PDFs agree
  page-for-page by extracted text for **all 17 classes**.
- Each class's roster page is recorded with its source page, rendered image and
  row layout; blank name cells are documented as intentional source blanks and
  are never turned into learners.
- The 45 weekly assessment rows cover the nine A classes, as supplied.
- Third-secondary data is reconciled against its own audit file (national ID,
  gender, birth date and religion per learner).

### 2.1 Third-secondary class structure (corrected)

The spreadsheet has one class column, `الفصل`, and no class-name column. Its
values and row counts are: `1`–`11` with 524 learners (42–49 per section) and
`12` with 16 learners. The school confirms **eleven** third-secondary sections
and **no class C12**.

- Internal codes `C01`–`C11` mirror source values 1–11 exactly; the source
  prints no class name, so none is invented.
- The 16 learners whose source value is 12 are enrolled in the third-secondary
  grade with **no class** and `pending_school_confirmation`. They are not
  dropped, not reassigned, and not given an invented class.
- The class total is therefore **28** (17 A/B + 11 third-secondary), not 29.
- Audit version 2 (`database/official/third-secondary-audit.json`) pins this;
  the seeder fails if `C12` exists or the pending count is not 16.

## 3. Source-to-database reconciliation (disposable database)

`php tests/official-seed.php` — **53 passed, 0 failed** — builds a throwaway
MySQL database from the real migrations and seeds, then runs
`bin/seed-official-data.php` exactly as the production entrypoint does:

| Expected | Measured | Result |
|---|---|---|
| 17 official classes (A1–A9, B1–B8) with Arabic pathway labels | 17, all labelled | ok |
| 778 populated A/B source rows | 778 students, 778 active enrolments | ok |
| 540 third-secondary learners | 540 with national ID | ok |
| 11 third-secondary sections C01–C11 | 11, no class C12 | ok |
| 524 learners placed in a school section | 524 with `class_id` | ok |
| 16 learners pending a school-confirmed class | 16 with `class_id NULL` | ok |
| 1 318 students in the active year | 1 318, all enrolments active | ok |
| 17-subject catalogue | 17 | ok |
| 557 printed lessons as timetable slots | 557 | ok |
| 45 assessment rows | 45 | ok |
| Reviewed gender on every A/B learner | 778, provenance `official_roster_layout` | ok |
| Religion on every learner | 778 (672 source-backed + 106 school-confirmed by name) | ok |
| Second language proved by the source | 425 (printed cell, class heading or corrected typo) | ok |
| No invented birth date for A/B learners | 0 birth dates | ok |

## 4. Exceptions and how they were handled

| Exception | Resolution | Evidence |
|---|---|---|
| B5 line L17 printed but missing from the earlier transcription | Restored exactly once | `roster-data-audit.json` → `restored_source_rows`; seed test asserts one row |
| Spreadsheet `الفصل` value 12 on 16 learners, with no twelfth school class | Kept as source fact, enrolled with no class, marked `pending_school_confirmation`; no C12 created | `third-secondary-audit.json` v2 → `class_structure`; seed test asserts 16 pending |
| B6/B8 pages print specialisations, not religions | 106 learners classified from names under the school's written confirmation (4 Christian, 102 Muslim) | `roster-data-audit.json` → `source_rule_confirmations`, `name_inference_details` |
| B7 `م-`/`ج-` shorthand | Treated as a pathway/language code, never as a religion marker | `tests/official-roster-data.php` |
| Ten printed timetable cells double-book a teacher | Kept as printed (`printed_teacher`), never booked as a second teacher | seed test: 10 printed clashes, 0 teacher bookings |
| Birth date and guardian absent from the A/B source | Left null; never inferred | seed test asserts zero A/B birth dates |

## 5. Import behaviour

- **Dry run:** `bin/seed-official-data.php --dry-run` reports the whole package
  and writes no student, class, enrolment or timetable row and no marker. Proved
  in `tests/official-seed.php` (three dedicated checks).
- **Idempotency:** a forced second run creates no duplicate class, student,
  enrolment, timetable slot, assessment, subject or teacher.
- **Marker:** version 7, recording the year, the reviewed counts and the source;
  a later boot with the marker present is a clean no-op.

## 6. Gaps the school still owns

These were **not** inferred, and the software says so instead of filling them:

1. **Guardian relationships and contacts.** The roster prints no guardian
   column, so no guardian account can be created and no family portal can show
   a real child until the school supplies the links. Import path:
   `/import/guardians/template`.
2. **Opening finance balances.** Fee structures and invoices must be opened by
   the school; nothing is seeded.
3. **Staff employment records.** The timetable's printed teachers were created
   as teachers (29+), but contracts, positions and assignments beyond the
   timetable are the school's records.
4. **Dates of birth for A/B learners** where the school needs them (the source
   does not print them).
5. **The official section of the 16 learners the spreadsheet numbers 12.** The
   school confirms no class C12; these learners are enrolled without a class and
   marked `pending_school_confirmation` until the school names their section.

## 7. What this report does not claim

- It does not claim any live production database matches these counts; that
  comparison is a cutover step (see `docs/production-cutover-package.md` §3).
- It does not claim the school approved the name-based religion classification
  beyond the written confirmation recorded in the audit file.
- It does not replace the school's own signed reconciliation.
