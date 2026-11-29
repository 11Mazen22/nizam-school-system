-- Nizam School Management System
-- Migration 054: projects and project-based learning.
--
-- A project is a piece of work a class (or part of one) carries out over time:
-- objectives, a supervisor, milestones, submissions with evidence, an
-- evaluation and feedback, then completion. It is not homework (a single
-- assignment) and it is not an exam (a timed paper): it has a lifecycle, teams
-- and evidence.
--
-- Additive only. No existing table or row is touched and nothing is seeded.
--
-- Two modelling rules worth stating because they are easy to get wrong:
--
--  1. Progress is appended, never overwritten. `project_progress` is a log, so
--     the history of how a project got where it is stays readable.
--  2. An evaluation reuses the classroom-rubric vocabulary (criteria + levels)
--     instead of inventing a second scoring scale. A project score is its own
--     number, deliberately NOT a subject mark: nothing here writes to
--     `assessments` or `exam_scores`.

CREATE TABLE projects (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  academic_year_id    INT UNSIGNED NOT NULL,
  title_en            VARCHAR(180) NOT NULL,
  title_ar            VARCHAR(180) NOT NULL,
  description_en      TEXT NULL,
  description_ar      TEXT NULL,
  project_type        ENUM('individual','group','interdisciplinary') NOT NULL DEFAULT 'group',
  class_id            INT UNSIGNED NULL,
  grade_id            INT UNSIGNED NULL,
  subject_id          INT UNSIGNED NULL COMMENT 'the lead subject; NULL for an interdisciplinary project',
  rubric_id           INT UNSIGNED NULL COMMENT 'optional rubric used as the evaluation criteria',
  supervisor_teacher_id INT UNSIGNED NULL,
  supervisor_user_id  INT UNSIGNED NULL,
  starts_on           DATE NOT NULL,
  due_on              DATE NOT NULL,
  status              ENUM('draft','active','submitted','completed','archived') NOT NULL DEFAULT 'draft',
  completed_on        DATE NULL,
  created_by          INT UNSIGNED NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_project_year_status (academic_year_id, status, due_on),
  KEY idx_project_class (class_id, due_on),
  KEY idx_project_supervisor (supervisor_teacher_id, status),
  CONSTRAINT fk_project_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_project_class
    FOREIGN KEY (class_id) REFERENCES classes(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_project_grade
    FOREIGN KEY (grade_id) REFERENCES grades(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_project_subject
    FOREIGN KEY (subject_id) REFERENCES subjects(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_project_rubric
    FOREIGN KEY (rubric_id) REFERENCES rubric_templates(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_project_supervisor_teacher
    FOREIGN KEY (supervisor_teacher_id) REFERENCES teachers(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_project_supervisor_user
    FOREIGN KEY (supervisor_user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_project_created_by
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- What the project is meant to achieve, stated before it starts.
CREATE TABLE project_objectives (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id  INT UNSIGNED NOT NULL,
  sort_order  INT NOT NULL DEFAULT 0,
  objective_en VARCHAR(255) NOT NULL,
  objective_ar VARCHAR(255) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_project_objective_order (project_id, sort_order),
  CONSTRAINT fk_project_objective_project
    FOREIGN KEY (project_id) REFERENCES projects(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- A team belongs to one project. Individual projects have no teams.
CREATE TABLE project_teams (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id INT UNSIGNED NOT NULL,
  name       VARCHAR(120) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_project_team_name (project_id, name),
  CONSTRAINT fk_project_team_project
    FOREIGN KEY (project_id) REFERENCES projects(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- One row per student per project. `contribution` records the individual's
-- stated part, so a group mark never erases who did what.
CREATE TABLE project_members (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id       INT UNSIGNED NOT NULL,
  team_id          INT UNSIGNED NULL,
  student_id       INT UNSIGNED NOT NULL,
  role             VARCHAR(80) NULL,
  contribution     VARCHAR(255) NULL,
  joined_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_project_member (project_id, student_id),
  KEY idx_project_member_student (student_id),
  KEY idx_project_member_team (team_id),
  CONSTRAINT fk_project_member_project
    FOREIGN KEY (project_id) REFERENCES projects(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_project_member_team
    FOREIGN KEY (team_id) REFERENCES project_teams(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_project_member_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Milestones are the checkpoints a supervisor expects; progress notes are what
-- actually happened. Keeping them apart stops a note from silently ticking a
-- milestone.
CREATE TABLE project_milestones (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id  INT UNSIGNED NOT NULL,
  sort_order  INT NOT NULL DEFAULT 0,
  title_en    VARCHAR(160) NOT NULL,
  title_ar    VARCHAR(160) NOT NULL,
  due_on      DATE NULL,
  status      ENUM('pending','done') NOT NULL DEFAULT 'pending',
  done_on     DATE NULL,
  PRIMARY KEY (id),
  KEY idx_project_milestone_order (project_id, sort_order, due_on),
  CONSTRAINT fk_project_milestone_project
    FOREIGN KEY (project_id) REFERENCES projects(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Append-only progress log.
CREATE TABLE project_progress (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id     INT UNSIGNED NOT NULL,
  note           TEXT NOT NULL,
  progress_pct   TINYINT UNSIGNED NULL COMMENT 'supervisor estimate 0-100, when given',
  recorded_on    DATE NOT NULL,
  recorded_by    INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_project_progress_project (project_id, recorded_on),
  CONSTRAINT fk_project_progress_project
    FOREIGN KEY (project_id) REFERENCES projects(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_project_progress_user
    FOREIGN KEY (recorded_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Evidence: the deliverable files themselves. Stored through UploadService on
-- local disk (or the configured cloud branch) and streamed back only through
-- an authorised route.
CREATE TABLE project_attachments (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id      INT UNSIGNED NOT NULL,
  original_name   VARCHAR(200) NOT NULL,
  stored_name     VARCHAR(255) NOT NULL,
  mime_type       VARCHAR(120) NOT NULL,
  size_bytes      INT UNSIGNED NOT NULL,
  checksum_sha256 CHAR(64) NOT NULL,
  uploaded_by     INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_project_attachment_project (project_id),
  CONSTRAINT fk_project_attachment_project
    FOREIGN KEY (project_id) REFERENCES projects(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_project_attachment_user
    FOREIGN KEY (uploaded_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- An evaluation is per student (an individual's outcome) or, with student_id
-- NULL, the overall project judgement. draft -> final, same as a rubric
-- observation: a final evaluation is history.
CREATE TABLE project_evaluations (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id   INT UNSIGNED NOT NULL,
  student_id   INT UNSIGNED NULL,
  rubric_id    INT UNSIGNED NULL,
  score        DECIMAL(5,2) NULL COMMENT '0-100 project score, not a subject mark',
  feedback     TEXT NULL,
  status       ENUM('draft','final') NOT NULL DEFAULT 'draft',
  evaluated_by INT UNSIGNED NULL,
  evaluated_on DATE NOT NULL,
  finalised_at DATETIME NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_project_evaluation (project_id, student_id),
  CONSTRAINT fk_project_eval_project
    FOREIGN KEY (project_id) REFERENCES projects(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_project_eval_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_project_eval_rubric
    FOREIGN KEY (rubric_id) REFERENCES rubric_templates(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_project_eval_user
    FOREIGN KEY (evaluated_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Criteria-level detail behind a project evaluation, reusing the rubric's own
-- criteria and levels rather than a parallel scale.
CREATE TABLE project_evaluation_scores (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  evaluation_id INT UNSIGNED NOT NULL,
  criterion_id  INT UNSIGNED NOT NULL,
  level_id      INT UNSIGNED NOT NULL,
  score         TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_project_eval_score (evaluation_id, criterion_id),
  CONSTRAINT fk_project_eval_score_eval
    FOREIGN KEY (evaluation_id) REFERENCES project_evaluations(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_project_eval_score_criterion
    FOREIGN KEY (criterion_id) REFERENCES rubric_criteria(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_project_eval_score_level
    FOREIGN KEY (level_id) REFERENCES rubric_levels(id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Project work is academic work with a lifecycle, distinct from marking a
-- paper. `projects.evaluate` is separate from `projects.manage` so a
-- supervisor can be given the evaluation duty without the right to create or
-- delete projects.
INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('projects.view', 'View projects', 'عرض المشاريع', 'projects'),
  ('projects.manage', 'Create and manage projects', 'إنشاء المشاريع وإدارتها', 'projects'),
  ('projects.evaluate', 'Evaluate project work', 'تقييم أعمال المشاريع', 'projects');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner') AND p.code IN ('projects.view', 'projects.manage', 'projects.evaluate');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code IN ('principal', 'director')
  AND p.code IN ('projects.view', 'projects.manage', 'projects.evaluate');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code IN ('teacher', 'class_teacher', 'supervisor')
  AND p.code IN ('projects.view', 'projects.evaluate');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code IN ('staff', 'student_affairs', 'auditor') AND p.code = 'projects.view';
