-- Nizam School Management System
-- Migration 053: classroom-performance rubrics and observations.
--
-- This is deliberately NOT the marks system. A rubric observation records what
-- a teacher saw in a lesson against named criteria and named levels of
-- performance. It never writes to `assessments`, never produces a subject mark,
-- and never feeds a term result. Grades remain in the assessment tables under
-- their own rules; this table answers a different question -- "what did we
-- observe, against which criteria, on which day" -- and keeps every
-- observation it ever recorded.
--
-- Additive only. No existing table, row or school record is altered, and no
-- rubric is seeded: an empty table is the honest state of a fresh install.

CREATE TABLE rubric_templates (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  academic_year_id INT UNSIGNED NOT NULL,
  name_en          VARCHAR(150) NOT NULL,
  name_ar          VARCHAR(150) NOT NULL,
  description_en   TEXT NULL,
  description_ar   TEXT NULL,
  subject_id       INT UNSIGNED NULL COMMENT 'optional: a subject-specific rubric',
  grade_id         INT UNSIGNED NULL COMMENT 'optional: a rubric for one grade band',
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_rubric_year_active (academic_year_id, is_active),
  CONSTRAINT fk_rubric_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_rubric_subject
    FOREIGN KEY (subject_id) REFERENCES subjects(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_rubric_grade
    FOREIGN KEY (grade_id) REFERENCES grades(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_rubric_created_by
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Criteria belong to one rubric and are never shared across rubrics: editing a
-- rubric must not silently change what an old observation was judged against.
CREATE TABLE rubric_criteria (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  rubric_id  INT UNSIGNED NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  name_en    VARCHAR(160) NOT NULL,
  name_ar    VARCHAR(160) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_rubric_criterion_order (rubric_id, sort_order),
  CONSTRAINT fk_rubric_criterion_rubric
    FOREIGN KEY (rubric_id) REFERENCES rubric_templates(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Levels are stored per rubric, not hard-coded, so a school can name its own
-- scale while the score keeps a fixed numeric order.
CREATE TABLE rubric_levels (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  rubric_id INT UNSIGNED NOT NULL,
  code      VARCHAR(30) NOT NULL,
  name_en   VARCHAR(100) NOT NULL,
  name_ar   VARCHAR(100) NOT NULL,
  score     TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rubric_level (rubric_id, code),
  KEY idx_rubric_level_score (rubric_id, score),
  CONSTRAINT fk_rubric_level_rubric
    FOREIGN KEY (rubric_id) REFERENCES rubric_templates(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- One observation: this rubric, this class, this subject, this day, by this
-- observer. draft -> final. A final observation is history: it is never
-- reopened or rewritten, so a later observation is a new record, not a silent
-- overwrite of what was seen before.
CREATE TABLE rubric_observations (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  academic_year_id INT UNSIGNED NOT NULL,
  rubric_id        INT UNSIGNED NOT NULL,
  class_id         INT UNSIGNED NOT NULL,
  subject_id       INT UNSIGNED NULL,
  teacher_id       INT UNSIGNED NULL COMMENT 'teacher whose lesson was observed, when known',
  observed_on      DATE NOT NULL,
  notes            TEXT NULL,
  status           ENUM('draft','final') NOT NULL DEFAULT 'draft',
  created_by       INT UNSIGNED NULL,
  finalised_at     DATETIME NULL,
  finalised_by     INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_rubric_observation_year (academic_year_id, observed_on),
  KEY idx_rubric_observation_class (class_id, observed_on),
  CONSTRAINT fk_rubric_obs_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_rubric_obs_rubric
    FOREIGN KEY (rubric_id) REFERENCES rubric_templates(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_rubric_obs_class
    FOREIGN KEY (class_id) REFERENCES classes(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_rubric_obs_subject
    FOREIGN KEY (subject_id) REFERENCES subjects(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_rubric_obs_teacher
    FOREIGN KEY (teacher_id) REFERENCES teachers(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_rubric_obs_created_by
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_rubric_obs_finalised_by
    FOREIGN KEY (finalised_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE rubric_observation_scores (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  observation_id INT UNSIGNED NOT NULL,
  student_id     INT UNSIGNED NOT NULL,
  criterion_id   INT UNSIGNED NOT NULL,
  level_id       INT UNSIGNED NOT NULL,
  score          TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rubric_score (observation_id, student_id, criterion_id),
  KEY idx_rubric_score_student (student_id, observation_id),
  CONSTRAINT fk_rubric_score_observation
    FOREIGN KEY (observation_id) REFERENCES rubric_observations(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_rubric_score_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_rubric_score_criterion
    FOREIGN KEY (criterion_id) REFERENCES rubric_criteria(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_rubric_score_level
    FOREIGN KEY (level_id) REFERENCES rubric_levels(id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Classroom observation is assessment work, but it is explicitly not grading.
-- Reusing the exam pair keeps one switch for "academic assessment" instead of
-- inventing a fourth permission family for the same staff.
INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('rubrics.view', 'View classroom-performance rubrics', 'عرض بطاقات الأداء الصفي', 'rubrics'),
  ('rubrics.manage', 'Record classroom observations', 'تسجيل الملاحظات الصفية', 'rubrics');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner') AND p.code IN ('rubrics.view', 'rubrics.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code IN ('principal', 'director', 'teacher', 'class_teacher', 'supervisor')
  AND p.code IN ('rubrics.view', 'rubrics.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code IN ('staff', 'student_affairs', 'auditor') AND p.code = 'rubrics.view';
