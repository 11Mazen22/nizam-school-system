-- Nizam School Management System
-- Migration 070: reasoned corrections to recorded exam scores.
--
-- Before this, saving the score sheet overwrote a mark and wrote one audit line
-- ("scores saved"). Nobody could tell which mark had changed, from what to what,
-- or why. A corrected mark is a fact about the school's judgement and must carry
-- its own record: old value, new value, reason and who made the change.
--
-- Append-only: rows here are never updated or deleted by the application.
--
-- Additive only.

CREATE TABLE exam_score_corrections (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  exam_id     INT UNSIGNED NOT NULL,
  student_id  INT UNSIGNED NOT NULL,
  subject_id  INT UNSIGNED NOT NULL,
  old_score   DECIMAL(5,2) NULL COMMENT 'NULL = no mark had been recorded',
  new_score   DECIMAL(5,2) NULL COMMENT 'NULL = the mark was removed',
  reason      VARCHAR(500) NOT NULL,
  corrected_by INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_score_correction_exam (exam_id, created_at),
  KEY idx_score_correction_student (student_id),
  CONSTRAINT fk_score_correction_exam
    FOREIGN KEY (exam_id) REFERENCES exams(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_score_correction_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_score_correction_subject
    FOREIGN KEY (subject_id) REFERENCES subjects(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_score_correction_by
    FOREIGN KEY (corrected_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
