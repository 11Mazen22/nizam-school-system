-- Nizam -- classroom-performance rubrics and observations
-- (PostgreSQL twin of migration 053).
--
-- See database/migrations/053_rubrics.sql for the full reasoning. This is
-- deliberately NOT the marks system: an observation records what a teacher saw
-- against named criteria and named levels. It never writes to `assessments`,
-- never produces a subject mark and never feeds a term result.
--
-- Additive only. Nothing is seeded: an empty table is the honest state of a
-- fresh install.

CREATE TABLE rubric_templates (
  id               INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  academic_year_id INTEGER      NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE CASCADE,
  name_en          VARCHAR(150) NOT NULL,
  name_ar          VARCHAR(150) NOT NULL,
  description_en   TEXT         NULL,
  description_ar   TEXT         NULL,
  subject_id       INTEGER      NULL REFERENCES subjects(id) ON DELETE SET NULL ON UPDATE CASCADE,
  grade_id         INTEGER      NULL REFERENCES grades(id) ON DELETE SET NULL ON UPDATE CASCADE,
  is_active        SMALLINT     NOT NULL DEFAULT 1,
  created_by       INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_rubric_active CHECK (is_active IN (0, 1))
);

CREATE INDEX idx_rubric_year_active ON rubric_templates (academic_year_id, is_active);

CREATE TRIGGER trg_rubric_templates_updated_at
  BEFORE UPDATE ON rubric_templates
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

-- Criteria belong to one rubric and are never shared across rubrics: editing a
-- rubric must not silently change what an old observation was judged against.
CREATE TABLE rubric_criteria (
  id         INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  rubric_id  INTEGER      NOT NULL REFERENCES rubric_templates(id) ON DELETE CASCADE ON UPDATE CASCADE,
  sort_order INTEGER      NOT NULL DEFAULT 0,
  name_en    VARCHAR(160) NOT NULL,
  name_ar    VARCHAR(160) NOT NULL
);

CREATE INDEX idx_rubric_criterion_order ON rubric_criteria (rubric_id, sort_order);

-- Levels are stored per rubric, not hard-coded, so a school can name its own
-- scale while the score keeps a fixed numeric order.
CREATE TABLE rubric_levels (
  id        INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  rubric_id INTEGER      NOT NULL REFERENCES rubric_templates(id) ON DELETE CASCADE ON UPDATE CASCADE,
  code      VARCHAR(30)  NOT NULL,
  name_en   VARCHAR(100) NOT NULL,
  name_ar   VARCHAR(100) NOT NULL,
  score     SMALLINT     NOT NULL
);

CREATE UNIQUE INDEX uq_rubric_level ON rubric_levels (rubric_id, code);
CREATE INDEX idx_rubric_level_score ON rubric_levels (rubric_id, score);

-- One observation: this rubric, this class, this subject, this day, by this
-- observer. draft -> final. A final observation is history: it is never
-- reopened or rewritten, so a later observation is a new record.
CREATE TABLE rubric_observations (
  id               INTEGER     GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  academic_year_id INTEGER     NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE CASCADE,
  rubric_id        INTEGER     NOT NULL REFERENCES rubric_templates(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  class_id         INTEGER     NOT NULL REFERENCES classes(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  subject_id       INTEGER     NULL REFERENCES subjects(id) ON DELETE SET NULL ON UPDATE CASCADE,
  teacher_id       INTEGER     NULL REFERENCES teachers(id) ON DELETE SET NULL ON UPDATE CASCADE,
  observed_on      DATE        NOT NULL,
  notes            TEXT        NULL,
  status           VARCHAR(6)  NOT NULL DEFAULT 'draft',
  created_by       INTEGER     NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  finalised_at     TIMESTAMP   NULL,
  finalised_by     INTEGER     NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_rubric_observation_status CHECK (status IN ('draft', 'final'))
);

COMMENT ON COLUMN rubric_observations.teacher_id IS 'teacher whose lesson was observed, when known';

CREATE INDEX idx_rubric_observation_year ON rubric_observations (academic_year_id, observed_on);
CREATE INDEX idx_rubric_observation_class ON rubric_observations (class_id, observed_on);

CREATE TRIGGER trg_rubric_observations_updated_at
  BEFORE UPDATE ON rubric_observations
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

CREATE TABLE rubric_observation_scores (
  id             INTEGER  GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  observation_id INTEGER  NOT NULL REFERENCES rubric_observations(id) ON DELETE CASCADE ON UPDATE CASCADE,
  student_id     INTEGER  NOT NULL REFERENCES students(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  criterion_id   INTEGER  NOT NULL REFERENCES rubric_criteria(id) ON DELETE CASCADE ON UPDATE CASCADE,
  level_id       INTEGER  NOT NULL REFERENCES rubric_levels(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  score          SMALLINT NOT NULL
);

CREATE UNIQUE INDEX uq_rubric_score ON rubric_observation_scores (observation_id, student_id, criterion_id);
CREATE INDEX idx_rubric_score_student ON rubric_observation_scores (student_id, observation_id);

-- Classroom observation is assessment work, but it is explicitly not grading.
INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('rubrics.view', 'View classroom-performance rubrics', 'عرض بطاقات الأداء الصفي', 'rubrics'),
  ('rubrics.manage', 'Record classroom observations', 'تسجيل الملاحظات الصفية', 'rubrics')
ON CONFLICT (code) DO UPDATE
  SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner') AND p.code IN ('rubrics.view', 'rubrics.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('principal', 'director', 'teacher', 'class_teacher', 'supervisor')
  AND p.code IN ('rubrics.view', 'rubrics.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'student_affairs', 'auditor') AND p.code = 'rubrics.view'
ON CONFLICT DO NOTHING;

ALTER TABLE public.rubric_templates ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.rubric_templates;
CREATE POLICY nizam_app_full_access ON public.rubric_templates FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.rubric_criteria ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.rubric_criteria;
CREATE POLICY nizam_app_full_access ON public.rubric_criteria FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.rubric_levels ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.rubric_levels;
CREATE POLICY nizam_app_full_access ON public.rubric_levels FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.rubric_observations ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.rubric_observations;
CREATE POLICY nizam_app_full_access ON public.rubric_observations FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.rubric_observation_scores ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.rubric_observation_scores;
CREATE POLICY nizam_app_full_access ON public.rubric_observation_scores FOR ALL TO nizam_app USING (true) WITH CHECK (true);
