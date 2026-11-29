-- Nizam -- projects and project-based learning (PostgreSQL twin of migration 054).
--
-- See database/migrations/054_projects.sql for the full reasoning. A project is
-- a piece of work carried out over time: objectives, a supervisor, milestones,
-- submissions with evidence, an evaluation and feedback, then completion.
--
-- Two modelling rules worth keeping in mind:
--  1. Progress is appended, never overwritten: `project_progress` is a log.
--  2. An evaluation reuses the classroom-rubric vocabulary instead of inventing
--     a second scale. Nothing here writes to `assessments` or `exam_scores`.
--
-- Additive only. Nothing is seeded.

CREATE TABLE projects (
  id                    INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  academic_year_id      INTEGER      NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE CASCADE,
  title_en              VARCHAR(180) NOT NULL,
  title_ar              VARCHAR(180) NOT NULL,
  description_en        TEXT         NULL,
  description_ar        TEXT         NULL,
  project_type          VARCHAR(16)  NOT NULL DEFAULT 'group',
  class_id              INTEGER      NULL REFERENCES classes(id) ON DELETE SET NULL ON UPDATE CASCADE,
  grade_id              INTEGER      NULL REFERENCES grades(id) ON DELETE SET NULL ON UPDATE CASCADE,
  subject_id            INTEGER      NULL REFERENCES subjects(id) ON DELETE SET NULL ON UPDATE CASCADE,
  rubric_id             INTEGER      NULL REFERENCES rubric_templates(id) ON DELETE SET NULL ON UPDATE CASCADE,
  supervisor_teacher_id INTEGER      NULL REFERENCES teachers(id) ON DELETE SET NULL ON UPDATE CASCADE,
  supervisor_user_id    INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  starts_on             DATE         NOT NULL,
  due_on                DATE         NOT NULL,
  status                VARCHAR(10)  NOT NULL DEFAULT 'draft',
  completed_on          DATE         NULL,
  created_by            INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_project_type CHECK (project_type IN ('individual', 'group', 'interdisciplinary')),
  CONSTRAINT chk_project_status CHECK (status IN ('draft', 'active', 'submitted', 'completed', 'archived'))
);

COMMENT ON COLUMN projects.subject_id IS 'the lead subject; NULL for an interdisciplinary project';
COMMENT ON COLUMN projects.rubric_id IS 'optional rubric used as the evaluation criteria';

CREATE INDEX idx_project_year_status ON projects (academic_year_id, status, due_on);
CREATE INDEX idx_project_class ON projects (class_id, due_on);
CREATE INDEX idx_project_supervisor ON projects (supervisor_teacher_id, status);

CREATE TRIGGER trg_projects_updated_at
  BEFORE UPDATE ON projects
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

-- What the project is meant to achieve, stated before it starts.
CREATE TABLE project_objectives (
  id           INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  project_id   INTEGER      NOT NULL REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
  sort_order   INTEGER      NOT NULL DEFAULT 0,
  objective_en VARCHAR(255) NOT NULL,
  objective_ar VARCHAR(255) NOT NULL
);

CREATE INDEX idx_project_objective_order ON project_objectives (project_id, sort_order);

-- A team belongs to one project. Individual projects have no teams.
CREATE TABLE project_teams (
  id         INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  project_id INTEGER      NOT NULL REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
  name       VARCHAR(120) NOT NULL,
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX uq_project_team_name ON project_teams (project_id, name);

-- One row per student per project. `contribution` records the individual's
-- stated part, so a group mark never erases who did what.
CREATE TABLE project_members (
  id           INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  project_id   INTEGER      NOT NULL REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
  team_id      INTEGER      NULL REFERENCES project_teams(id) ON DELETE SET NULL ON UPDATE CASCADE,
  student_id   INTEGER      NOT NULL REFERENCES students(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  role         VARCHAR(80)  NULL,
  contribution VARCHAR(255) NULL,
  joined_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX uq_project_member ON project_members (project_id, student_id);
CREATE INDEX idx_project_member_student ON project_members (student_id);
CREATE INDEX idx_project_member_team ON project_members (team_id);

-- Milestones are the checkpoints a supervisor expects; progress notes are what
-- actually happened. Keeping them apart stops a note from silently ticking a
-- milestone.
CREATE TABLE project_milestones (
  id         INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  project_id INTEGER      NOT NULL REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
  sort_order INTEGER      NOT NULL DEFAULT 0,
  title_en   VARCHAR(160) NOT NULL,
  title_ar   VARCHAR(160) NOT NULL,
  due_on     DATE         NULL,
  status     VARCHAR(8)   NOT NULL DEFAULT 'pending',
  done_on    DATE         NULL,
  CONSTRAINT chk_project_milestone_status CHECK (status IN ('pending', 'done'))
);

CREATE INDEX idx_project_milestone_order ON project_milestones (project_id, sort_order, due_on);

-- Append-only progress log.
CREATE TABLE project_progress (
  id           INTEGER   GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  project_id   INTEGER   NOT NULL REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
  note         TEXT      NOT NULL,
  progress_pct SMALLINT  NULL,
  recorded_on  DATE      NOT NULL,
  recorded_by  INTEGER   NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_project_progress_pct CHECK (progress_pct IS NULL OR progress_pct BETWEEN 0 AND 100)
);

COMMENT ON COLUMN project_progress.progress_pct IS 'supervisor estimate 0-100, when given';

CREATE INDEX idx_project_progress_project ON project_progress (project_id, recorded_on);

-- Evidence: the deliverable files themselves, stored through UploadService and
-- streamed back only through an authorised route.
CREATE TABLE project_attachments (
  id              INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  project_id      INTEGER      NOT NULL REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
  original_name   VARCHAR(200) NOT NULL,
  stored_name     VARCHAR(255) NOT NULL,
  mime_type       VARCHAR(120) NOT NULL,
  size_bytes      INTEGER      NOT NULL,
  checksum_sha256 CHAR(64)     NOT NULL,
  uploaded_by     INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_project_attachment_project ON project_attachments (project_id);

-- An evaluation is per student, or -- with student_id NULL -- the overall
-- project judgement. draft -> final: a final evaluation is history.
CREATE TABLE project_evaluations (
  id           INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  project_id   INTEGER      NOT NULL REFERENCES projects(id) ON DELETE CASCADE ON UPDATE CASCADE,
  student_id   INTEGER      NULL REFERENCES students(id) ON DELETE CASCADE ON UPDATE CASCADE,
  rubric_id    INTEGER      NULL REFERENCES rubric_templates(id) ON DELETE SET NULL ON UPDATE CASCADE,
  score        NUMERIC(5,2) NULL,
  feedback     TEXT         NULL,
  status       VARCHAR(6)   NOT NULL DEFAULT 'draft',
  evaluated_by INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  evaluated_on DATE         NOT NULL,
  finalised_at TIMESTAMP    NULL,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_project_evaluation_status CHECK (status IN ('draft', 'final')),
  CONSTRAINT chk_project_evaluation_score CHECK (score IS NULL OR (score >= 0 AND score <= 100))
);

COMMENT ON COLUMN project_evaluations.score IS '0-100 project score, not a subject mark';

CREATE UNIQUE INDEX uq_project_evaluation ON project_evaluations (project_id, student_id);

CREATE TRIGGER trg_project_evaluations_updated_at
  BEFORE UPDATE ON project_evaluations
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

-- Criteria-level detail behind a project evaluation, reusing the rubric's own
-- criteria and levels rather than a parallel scale.
CREATE TABLE project_evaluation_scores (
  id            INTEGER  GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  evaluation_id INTEGER  NOT NULL REFERENCES project_evaluations(id) ON DELETE CASCADE ON UPDATE CASCADE,
  criterion_id  INTEGER  NOT NULL REFERENCES rubric_criteria(id) ON DELETE CASCADE ON UPDATE CASCADE,
  level_id      INTEGER  NOT NULL REFERENCES rubric_levels(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  score         SMALLINT NOT NULL
);

CREATE UNIQUE INDEX uq_project_eval_score ON project_evaluation_scores (evaluation_id, criterion_id);

-- `projects.evaluate` is separate from `projects.manage` so a supervisor can be
-- given the evaluation duty without the right to create or delete projects.
INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('projects.view', 'View projects', 'عرض المشاريع', 'projects'),
  ('projects.manage', 'Create and manage projects', 'إنشاء المشاريع وإدارتها', 'projects'),
  ('projects.evaluate', 'Evaluate project work', 'تقييم أعمال المشاريع', 'projects')
ON CONFLICT (code) DO UPDATE
  SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner') AND p.code IN ('projects.view', 'projects.manage', 'projects.evaluate')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('principal', 'director')
  AND p.code IN ('projects.view', 'projects.manage', 'projects.evaluate')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('teacher', 'class_teacher', 'supervisor')
  AND p.code IN ('projects.view', 'projects.evaluate')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'student_affairs', 'auditor') AND p.code = 'projects.view'
ON CONFLICT DO NOTHING;

ALTER TABLE public.projects ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.projects;
CREATE POLICY nizam_app_full_access ON public.projects FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.project_objectives ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.project_objectives;
CREATE POLICY nizam_app_full_access ON public.project_objectives FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.project_teams ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.project_teams;
CREATE POLICY nizam_app_full_access ON public.project_teams FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.project_members ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.project_members;
CREATE POLICY nizam_app_full_access ON public.project_members FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.project_milestones ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.project_milestones;
CREATE POLICY nizam_app_full_access ON public.project_milestones FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.project_progress ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.project_progress;
CREATE POLICY nizam_app_full_access ON public.project_progress FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.project_attachments ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.project_attachments;
CREATE POLICY nizam_app_full_access ON public.project_attachments FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.project_evaluations ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.project_evaluations;
CREATE POLICY nizam_app_full_access ON public.project_evaluations FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.project_evaluation_scores ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.project_evaluation_scores;
CREATE POLICY nizam_app_full_access ON public.project_evaluation_scores FOR ALL TO nizam_app USING (true) WITH CHECK (true);
