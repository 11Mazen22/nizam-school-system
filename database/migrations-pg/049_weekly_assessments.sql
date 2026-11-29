-- Nizam -- weekly assessment recording (PostgreSQL twin of migration 049).
--
-- See database/migrations/049_weekly_assessments.sql for the full reasoning.
-- `assessment_schedules` (PostgreSQL 032) stores the official A1-A9 plan;
-- this migration adds the layer a teacher actually works with: one assessment
-- per class/subject/type/date and the per-student outcome. Nothing is seeded:
-- an empty table is the honest state of a fresh install.

CREATE TABLE assessments (
  id               INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  academic_year_id INTEGER      NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE CASCADE,
  term_id          INTEGER      NULL REFERENCES academic_terms(id) ON DELETE SET NULL ON UPDATE CASCADE,
  class_id         INTEGER      NOT NULL REFERENCES classes(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  subject_id       INTEGER      NOT NULL REFERENCES subjects(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  teacher_id       INTEGER      NULL REFERENCES teachers(id) ON DELETE SET NULL ON UPDATE CASCADE,
  assessment_type  VARCHAR(12)  NOT NULL DEFAULT 'weekly',
  title            VARCHAR(160) NULL,
  assessment_date  DATE         NOT NULL,
  week_number      SMALLINT     NULL,
  max_score        NUMERIC(6,2) NOT NULL DEFAULT 20.00,
  learning_outcomes TEXT        NULL,
  notes            TEXT         NULL,
  created_by       INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_assessment_type CHECK (assessment_type IN ('weekly', 'monthly', 'classroom', 'project')),
  CONSTRAINT chk_assessment_week CHECK (week_number IS NULL OR week_number >= 1)
);

COMMENT ON COLUMN assessments.week_number IS 'School week inside the covering term, 1-based';

-- One assessment per class, subject, type and date. A teacher who needs a
-- second assessment of the same subject on the same day records it under a
-- different type, so "weekly assessment not entered" stays a meaningful signal.
CREATE UNIQUE INDEX uq_assessment_slot
  ON assessments (academic_year_id, class_id, subject_id, assessment_type, assessment_date);
CREATE INDEX idx_assessment_year_date ON assessments (academic_year_id, assessment_date);
-- Named with the _date suffix (unlike the MySQL twin's idx_assessment_class)
-- because Postgres index names live in one schema-wide namespace, and
-- migration 032 already owns the name idx_assessment_class on
-- assessment_schedules. Same enforcement, different name.
CREATE INDEX idx_assessment_class_date ON assessments (class_id, assessment_date);
CREATE INDEX idx_assessment_subject_date ON assessments (subject_id, assessment_date);

CREATE TRIGGER trg_assessments_updated_at
  BEFORE UPDATE ON assessments
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

-- One row per student per assessment. A student with no row has simply not
-- been recorded yet; that difference between "not entered" and "absent" is the
-- whole point of this table, so 'absent' is never treated as 0.
CREATE TABLE assessment_scores (
  id            INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  assessment_id INTEGER      NOT NULL REFERENCES assessments(id) ON DELETE CASCADE ON UPDATE CASCADE,
  student_id    INTEGER      NOT NULL REFERENCES students(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  status        VARCHAR(8)   NOT NULL DEFAULT 'scored',
  score         NUMERIC(6,2) NULL,
  feedback      VARCHAR(255) NULL,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_assessment_score_status
    CHECK (status IN ('scored', 'absent', 'excused', 'missing', 'exempt')),
  -- A mark exists only when a mark was actually given.
  CONSTRAINT chk_assessment_score_value CHECK (score IS NULL OR status = 'scored')
);

COMMENT ON COLUMN assessment_scores.score IS 'NULL unless status = scored';

CREATE UNIQUE INDEX uq_assessment_score_student ON assessment_scores (assessment_id, student_id);
CREATE INDEX idx_assessment_score_student ON assessment_scores (student_id, status);

CREATE TRIGGER trg_assessment_scores_updated_at
  BEFORE UPDATE ON assessment_scores
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

ALTER TABLE public.assessments ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.assessments;
CREATE POLICY nizam_app_full_access ON public.assessments FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.assessment_scores ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.assessment_scores;
CREATE POLICY nizam_app_full_access ON public.assessment_scores FOR ALL TO nizam_app USING (true) WITH CHECK (true);
