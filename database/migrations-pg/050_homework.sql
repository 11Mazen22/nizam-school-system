-- Nizam -- homework assignments and per-student completion
-- (PostgreSQL twin of migration 050).
--
-- See database/migrations/050_homework.sql for the full reasoning. The weekly
-- assessment tables record marked work; homework is a different lifecycle with
-- different states, so it gets its own tables rather than a second meaning for
-- `assessments.status`.

CREATE TABLE homework_assignments (
  id                INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  academic_year_id  INTEGER      NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE CASCADE,
  term_id           INTEGER      NULL REFERENCES academic_terms(id) ON DELETE SET NULL ON UPDATE CASCADE,
  class_id          INTEGER      NOT NULL REFERENCES classes(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  subject_id        INTEGER      NOT NULL REFERENCES subjects(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  teacher_id        INTEGER      NULL REFERENCES teachers(id) ON DELETE SET NULL ON UPDATE CASCADE,
  title             VARCHAR(160) NOT NULL,
  instructions      TEXT         NULL,
  learning_outcomes TEXT         NULL,
  homework_type     VARCHAR(12)  NOT NULL DEFAULT 'written',
  assigned_on       DATE         NOT NULL,
  due_on            DATE         NOT NULL,
  status            VARCHAR(10)  NOT NULL DEFAULT 'draft',
  max_score         NUMERIC(6,2) NULL,
  created_by        INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_homework_type CHECK (homework_type IN (
    'written', 'worksheet', 'reading', 'research', 'practice', 'practical', 'project'
  )),
  CONSTRAINT chk_homework_status CHECK (status IN ('draft', 'published', 'closed'))
);

COMMENT ON COLUMN homework_assignments.max_score IS 'NULL = completion-only homework, no mark';

-- One homework with the same title for the same class, subject and due date
-- is almost always a double submission. Corrections edit the existing row.
CREATE UNIQUE INDEX uq_homework_slot ON homework_assignments (class_id, subject_id, due_on, title);
CREATE INDEX idx_homework_year_status ON homework_assignments (academic_year_id, status, due_on);
CREATE INDEX idx_homework_class ON homework_assignments (class_id, due_on);
CREATE INDEX idx_homework_subject ON homework_assignments (subject_id, due_on);

CREATE TRIGGER trg_homework_assignments_updated_at
  BEFORE UPDATE ON homework_assignments
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

-- One row per student per assignment. No row = not reviewed yet; 'pending' is
-- an explicit "still owed", which is why it is stored rather than assumed.
CREATE TABLE homework_submissions (
  id            INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  assignment_id INTEGER      NOT NULL REFERENCES homework_assignments(id) ON DELETE CASCADE ON UPDATE CASCADE,
  student_id    INTEGER      NOT NULL REFERENCES students(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  status        VARCHAR(10)  NOT NULL DEFAULT 'pending',
  score         NUMERIC(6,2) NULL,
  feedback      VARCHAR(255) NULL,
  submitted_on  DATE         NULL,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_homework_submission_status
    CHECK (status IN ('pending', 'submitted', 'late', 'missing', 'excused'))
);

COMMENT ON COLUMN homework_submissions.score IS 'NULL unless the assignment has a maximum score';

CREATE UNIQUE INDEX uq_homework_submission ON homework_submissions (assignment_id, student_id);
CREATE INDEX idx_homework_submission_student ON homework_submissions (student_id, status);

CREATE TRIGGER trg_homework_submissions_updated_at
  BEFORE UPDATE ON homework_submissions
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('homework.view', 'View homework', 'عرض الواجبات', 'homework'),
  ('homework.manage', 'Create and review homework', 'إنشاء ومراجعة الواجبات', 'homework')
ON CONFLICT (code) DO UPDATE
  SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner') AND p.code IN ('homework.view', 'homework.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('principal', 'director', 'teacher', 'class_teacher')
  AND p.code IN ('homework.view', 'homework.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'student_affairs', 'auditor') AND p.code = 'homework.view'
ON CONFLICT DO NOTHING;

ALTER TABLE public.homework_assignments ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.homework_assignments;
CREATE POLICY nizam_app_full_access ON public.homework_assignments FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.homework_submissions ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.homework_submissions;
CREATE POLICY nizam_app_full_access ON public.homework_submissions FOR ALL TO nizam_app USING (true) WITH CHECK (true);
