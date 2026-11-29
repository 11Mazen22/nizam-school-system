-- Nizam -- curriculum planning and actual teaching records
-- (PostgreSQL twin of migration 064; see the MySQL file for the reasoning).
--
-- Planned periods live on the plan's units and lessons; actual teaching lives
-- in dated records. Coverage is derived (taught / planned), never stored, so
-- editing a plan immediately changes what "behind" means. status is
-- draft -> approved -> archived, and only an approved plan accepts records.

CREATE TABLE curriculum_plans (
  id               INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  academic_year_id INTEGER      NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE CASCADE,
  grade_id         INTEGER      NOT NULL REFERENCES grades(id) ON DELETE CASCADE ON UPDATE CASCADE,
  subject_id       INTEGER      NOT NULL REFERENCES subjects(id) ON DELETE CASCADE ON UPDATE CASCADE,
  term_no          SMALLINT     NOT NULL DEFAULT 0,
  title            VARCHAR(190) NULL,
  status           VARCHAR(12)  NOT NULL DEFAULT 'draft',
  created_by       INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  approved_by      INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  approved_at      TIMESTAMP    NULL,
  created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_curriculum_plan UNIQUE (academic_year_id, grade_id, subject_id, term_no),
  CONSTRAINT chk_curriculum_plan_status CHECK (status IN ('draft', 'approved', 'archived')),
  CONSTRAINT chk_curriculum_plan_term CHECK (term_no BETWEEN 0 AND 3)
);

COMMENT ON COLUMN curriculum_plans.term_no IS '0 = whole year, 1..3 = term';

CREATE INDEX idx_curriculum_plan_status ON curriculum_plans (academic_year_id, status);

CREATE TABLE curriculum_units (
  id              INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  plan_id         INTEGER      NOT NULL REFERENCES curriculum_plans(id) ON DELETE CASCADE ON UPDATE CASCADE,
  sequence_no     SMALLINT     NOT NULL,
  title_en        VARCHAR(190) NOT NULL,
  title_ar        VARCHAR(190) NULL,
  objectives      TEXT         NULL,
  competencies    VARCHAR(500) NULL,
  planned_periods SMALLINT     NOT NULL DEFAULT 0,
  start_week      SMALLINT     NULL,
  end_week        SMALLINT     NULL,
  status          VARCHAR(12)  NOT NULL DEFAULT 'planned',
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_curriculum_unit_sequence UNIQUE (plan_id, sequence_no),
  CONSTRAINT chk_curriculum_unit_status CHECK (status IN ('planned', 'in_progress', 'completed')),
  CONSTRAINT chk_curriculum_unit_weeks CHECK (
    start_week IS NULL OR end_week IS NULL OR end_week >= start_week
  )
);

COMMENT ON COLUMN curriculum_units.competencies IS 'skills/competencies the unit builds';

CREATE TABLE curriculum_lessons (
  id              INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  unit_id         INTEGER      NOT NULL REFERENCES curriculum_units(id) ON DELETE CASCADE ON UPDATE CASCADE,
  sequence_no     SMALLINT     NOT NULL,
  title           VARCHAR(190) NOT NULL,
  objectives      TEXT         NULL,
  resources       VARCHAR(500) NULL,
  planned_periods SMALLINT     NOT NULL DEFAULT 1,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_curriculum_lesson_sequence UNIQUE (unit_id, sequence_no)
);

CREATE TABLE curriculum_lesson_records (
  id          INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  lesson_id   INTEGER      NOT NULL REFERENCES curriculum_lessons(id) ON DELETE CASCADE ON UPDATE CASCADE,
  class_id    INTEGER      NOT NULL REFERENCES classes(id) ON DELETE CASCADE ON UPDATE CASCADE,
  taught_on   DATE         NOT NULL,
  periods     SMALLINT     NOT NULL DEFAULT 1,
  coverage    VARCHAR(8)   NOT NULL DEFAULT 'full',
  notes       VARCHAR(500) NULL,
  recorded_by INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_curriculum_record UNIQUE (lesson_id, class_id, taught_on),
  CONSTRAINT chk_curriculum_record_coverage CHECK (coverage IN ('full', 'partial'))
);

CREATE INDEX idx_curriculum_record_class ON curriculum_lesson_records (class_id, taught_on);

ALTER TABLE public.curriculum_plans ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.curriculum_plans;
CREATE POLICY nizam_app_full_access ON public.curriculum_plans
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.curriculum_units ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.curriculum_units;
CREATE POLICY nizam_app_full_access ON public.curriculum_units
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.curriculum_lessons ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.curriculum_lessons;
CREATE POLICY nizam_app_full_access ON public.curriculum_lessons
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.curriculum_lesson_records ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.curriculum_lesson_records;
CREATE POLICY nizam_app_full_access ON public.curriculum_lesson_records
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('curriculum.view', 'View curriculum plans and coverage', 'عرض خطط المنهج ونسب التغطية', 'academics'),
  ('curriculum.manage', 'Create and edit curriculum plans', 'إنشاء خطط المنهج وتعديلها', 'academics'),
  ('curriculum.approve', 'Approve or archive curriculum plans', 'اعتماد خطط المنهج أو أرشفتها', 'academics')
ON CONFLICT (code) DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('curriculum.view', 'curriculum.manage', 'curriculum.approve')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('teacher', 'class_teacher', 'registrar')
  AND p.code IN ('curriculum.view', 'curriculum.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('student_affairs')
  AND p.code = 'curriculum.view'
ON CONFLICT DO NOTHING;
