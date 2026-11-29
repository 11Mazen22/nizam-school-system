-- Nizam -- learner exit register and alumni state (REQ-6.2).
--
-- The learner lifecycle already runs inquiry -> admission -> enrollment ->
-- progression. This closes it: a learner leaves the school for a stated reason,
-- on a stated date, and the exit is a record, not a status flip that nobody can
-- explain a year later.
--
--   student_exits  one row per exit; never deleted
--
-- Deliberate limits:
--   * the exit reason is chosen from a closed list the school administers; no
--     reason is invented for the operator;
--   * a written explanation is required -- "withdrawn" alone explains nothing;
--   * an exit may be reversed only with a written reason, and the original row
--     stays (a reversal is evidence that a mistake was corrected, not erasure);
--   * a learner may hold only one unreversed exit at a time;
--   * graduating is what makes a learner an alumnus; the other exits do not.

CREATE TABLE IF NOT EXISTS student_exits (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id     INT UNSIGNED NOT NULL,
  exit_type      ENUM('graduated','transferred','withdrawn','other') NOT NULL,
  exit_date      DATE NOT NULL,
  destination    VARCHAR(160) NULL,
  reason         TEXT NOT NULL,
  academic_year_id INT UNSIGNED NULL,
  recorded_by    INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL,
  reversed_at    DATETIME NULL,
  reversed_by    INT UNSIGNED NULL,
  reverse_reason VARCHAR(255) NULL,
  PRIMARY KEY (id),
  KEY idx_exits_student (student_id, reversed_at),
  KEY idx_exits_type (exit_type, exit_date),
  CONSTRAINT fk_exits_student FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_exits_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_exits_recorder FOREIGN KEY (recorded_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_exits_reverser FOREIGN KEY (reversed_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
