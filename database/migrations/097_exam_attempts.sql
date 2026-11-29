-- Nizam -- examination attempts and retakes (REQ-5.5).
--
-- A sitting that has already been recorded is never overwritten. A retake is
-- a new numbered row; the original mark stays readable for ever.
--
-- exam_scores keeps its meaning (the result the rest of the system reads) and
-- gains `base_score`: the first sitting. The effective result is selected from
-- base + retakes by the school's configured rule ('highest' by default), so
-- changing the rule changes the result without ever destroying evidence.
--
-- Existing marks become the first sitting; no result changes.

ALTER TABLE exam_scores
  ADD COLUMN base_score DECIMAL(5,2) NULL COMMENT 'First-sitting mark; NULL on legacy rows means fall back to score' AFTER score;

UPDATE exam_scores SET base_score = score WHERE base_score IS NULL;

CREATE TABLE exam_attempts (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  exam_id        INT UNSIGNED NOT NULL,
  student_id     INT UNSIGNED NOT NULL,
  subject_id     INT UNSIGNED NOT NULL,
  attempt_number TINYINT UNSIGNED NOT NULL COMMENT '2 or later; attempt 1 is exam_scores.base_score',
  score          DECIMAL(5,2) NOT NULL,
  notes          VARCHAR(255) NULL,
  recorded_by    INT UNSIGNED NULL,
  recorded_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_exam_attempt (exam_id, student_id, subject_id, attempt_number),
  KEY idx_exam_attempts_exam (exam_id, student_id, subject_id),
  CONSTRAINT fk_exam_attempt_exam FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
  CONSTRAINT fk_exam_attempt_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_exam_attempt_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
  CONSTRAINT fk_exam_attempt_actor FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
