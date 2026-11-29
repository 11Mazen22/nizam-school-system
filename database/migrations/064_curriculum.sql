-- Nizam School Management System
-- Migration 064: curriculum planning and actual teaching records.
--
-- The school already knows what is *timetabled* (timetables), what is *set*
-- (homework, assessments, projects) and what a learner *achieved* (marks).
-- It could not answer the question an academic director asks first: what was
-- planned for this subject this term, what was actually taught, and what is
-- behind? These four tables add that chain without duplicating any existing
-- record:
--
--   curriculum_plans          one plan per (year, grade, subject, term)
--   curriculum_units          ordered units inside a plan, with week bounds
--   curriculum_lessons        ordered lessons inside a unit, with planned periods
--   curriculum_lesson_records dated proof that a lesson was taught to a class
--
-- Coverage is never stored: it is planned periods vs recorded periods, so a
-- plan can be edited and the coverage moves with it. A record is one lesson,
-- one class, one date -- posting the same lesson twice to the same class on
-- the same day is rejected rather than silently doubling the taught count.
--
-- status: draft -> approved -> archived. Only an approved plan accepts teaching
-- records; approving is a separate permission from editing, because approving
-- is the point at which the plan becomes the school's commitment.

CREATE TABLE IF NOT EXISTS curriculum_plans (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  academic_year_id INT UNSIGNED NOT NULL,
  grade_id         INT UNSIGNED NOT NULL,
  subject_id       INT UNSIGNED NOT NULL,
  term_no          TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = whole year, 1..3 = term',
  title            VARCHAR(190) NULL,
  status           ENUM('draft','approved','archived') NOT NULL DEFAULT 'draft',
  created_by       INT UNSIGNED NULL,
  approved_by      INT UNSIGNED NULL,
  approved_at      DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_curriculum_plan (academic_year_id, grade_id, subject_id, term_no),
  KEY idx_curriculum_plan_status (academic_year_id, status),
  CONSTRAINT fk_curriculum_plan_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_curriculum_plan_grade
    FOREIGN KEY (grade_id) REFERENCES grades(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_curriculum_plan_subject
    FOREIGN KEY (subject_id) REFERENCES subjects(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_curriculum_plan_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_curriculum_plan_approver
    FOREIGN KEY (approved_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curriculum_units (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_id         INT UNSIGNED NOT NULL,
  sequence_no     SMALLINT UNSIGNED NOT NULL,
  title_en        VARCHAR(190) NOT NULL,
  title_ar        VARCHAR(190) NULL,
  objectives      TEXT NULL,
  competencies    VARCHAR(500) NULL COMMENT 'skills/competencies the unit builds',
  planned_periods SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  start_week      TINYINT UNSIGNED NULL,
  end_week        TINYINT UNSIGNED NULL,
  status          ENUM('planned','in_progress','completed') NOT NULL DEFAULT 'planned',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_curriculum_unit_sequence (plan_id, sequence_no),
  CONSTRAINT fk_curriculum_unit_plan
    FOREIGN KEY (plan_id) REFERENCES curriculum_plans(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curriculum_lessons (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  unit_id         INT UNSIGNED NOT NULL,
  sequence_no     SMALLINT UNSIGNED NOT NULL,
  title           VARCHAR(190) NOT NULL,
  objectives      TEXT NULL,
  resources       VARCHAR(500) NULL,
  planned_periods SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_curriculum_lesson_sequence (unit_id, sequence_no),
  CONSTRAINT fk_curriculum_lesson_unit
    FOREIGN KEY (unit_id) REFERENCES curriculum_units(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curriculum_lesson_records (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  lesson_id   INT UNSIGNED NOT NULL,
  class_id    INT UNSIGNED NOT NULL,
  taught_on   DATE NOT NULL,
  periods     SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  coverage    ENUM('full','partial') NOT NULL DEFAULT 'full',
  notes       VARCHAR(500) NULL,
  recorded_by INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_curriculum_record (lesson_id, class_id, taught_on),
  KEY idx_curriculum_record_class (class_id, taught_on),
  CONSTRAINT fk_curriculum_record_lesson
    FOREIGN KEY (lesson_id) REFERENCES curriculum_lessons(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_curriculum_record_class
    FOREIGN KEY (class_id) REFERENCES classes(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_curriculum_record_user
    FOREIGN KEY (recorded_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Legacy databases may already have a curriculum permission family from an
-- abandoned experiment; INSERT IGNORE keeps this migration idempotent.
INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('curriculum.view', 'View curriculum plans and coverage', 'عرض خطط المنهج ونسب التغطية', 'academics'),
  ('curriculum.manage', 'Create and edit curriculum plans', 'إنشاء خطط المنهج وتعديلها', 'academics'),
  ('curriculum.approve', 'Approve or archive curriculum plans', 'اعتماد خطط المنهج أو أرشفتها', 'academics');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('curriculum.view', 'curriculum.manage', 'curriculum.approve');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('teacher', 'class_teacher', 'registrar')
  AND p.code IN ('curriculum.view', 'curriculum.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('student_affairs')
  AND p.code = 'curriculum.view';
