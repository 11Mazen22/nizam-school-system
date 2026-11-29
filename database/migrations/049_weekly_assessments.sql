-- Nizam School Management System
-- Migration 049: weekly assessment recording.
--
-- Additive only. `assessment_schedules` (migration 024) stores the official
-- A1-A9 distribution: which subjects are assessed on which weekday. That is a
-- plan, not a result. This migration adds the layer a teacher actually works
-- with: one assessment per class/subject/date and the per-student outcome.
--
-- No existing table, row or school record is altered, and nothing is seeded:
-- an empty `assessments` table is the honest state of a fresh install.

CREATE TABLE assessments (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  academic_year_id  INT UNSIGNED NOT NULL,
  term_id           INT UNSIGNED NULL,
  class_id          INT UNSIGNED NOT NULL,
  subject_id        INT UNSIGNED NOT NULL,
  teacher_id        INT UNSIGNED NULL,
  assessment_type   ENUM('weekly','monthly','classroom','project') NOT NULL DEFAULT 'weekly',
  title             VARCHAR(160) NULL,
  assessment_date   DATE NOT NULL,
  week_number       TINYINT UNSIGNED NULL COMMENT 'School week inside the covering term, 1-based',
  max_score         DECIMAL(6,2) NOT NULL DEFAULT 20.00,
  learning_outcomes TEXT NULL,
  notes             TEXT NULL,
  created_by        INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  -- One assessment per class, subject, type and date. A teacher who needs a
  -- second assessment of the same subject on the same day records it under a
  -- different type (classroom/performance) instead of duplicating a weekly
  -- one, so "weekly assessment not entered" stays a meaningful signal.
  UNIQUE KEY uq_assessment_slot (academic_year_id, class_id, subject_id, assessment_type, assessment_date),
  KEY idx_assessment_year_date (academic_year_id, assessment_date),
  KEY idx_assessment_class (class_id, assessment_date),
  KEY idx_assessment_subject (subject_id, assessment_date),
  CONSTRAINT fk_weekly_assessment_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_weekly_assessment_term
    FOREIGN KEY (term_id) REFERENCES academic_terms(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_weekly_assessment_class
    FOREIGN KEY (class_id) REFERENCES classes(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_weekly_assessment_subject
    FOREIGN KEY (subject_id) REFERENCES subjects(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_weekly_assessment_teacher
    FOREIGN KEY (teacher_id) REFERENCES teachers(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_weekly_assessment_created_by
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- One row per student per assessment. A student with no row has simply not
-- been recorded yet; that difference between "not entered" and "absent" is
-- the whole point of this table, so 'absent' is never treated as 0.
CREATE TABLE assessment_scores (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  assessment_id INT UNSIGNED NOT NULL,
  student_id    INT UNSIGNED NOT NULL,
  status        ENUM('scored','absent','excused','missing','exempt') NOT NULL DEFAULT 'scored',
  score         DECIMAL(6,2) NULL COMMENT 'NULL unless status = scored',
  feedback      VARCHAR(255) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_assessment_score_student (assessment_id, student_id),
  KEY idx_assessment_score_student (student_id, status),
  CONSTRAINT fk_weekly_score_assessment
    FOREIGN KEY (assessment_id) REFERENCES assessments(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_weekly_score_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
