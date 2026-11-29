-- Nizam -- Baccalaureate track changes and inclusion categories.
--
-- Decision 150/2026:
--   Article 6 -- a third-year Baccalaureate learner may change track provided
--   the learner studies the new track's specialisation: the second-year
--   specialisation subject plus the two third-year specialisation subjects.
--   Article 9 -- learners enrolled at Al-Nour schools for the blind, or
--   integrated blind learners, are placed in the Arts/Humanities or Business
--   track; other inclusion categories choose the track that suits them.
--
-- The platform has no subject-registration ledger for past years, so the
-- decree's prerequisite cannot be computed from records it does not hold. The
-- change therefore requires an explicit, referenced prerequisite statement
-- from the school (what was studied and the document that proves it) instead
-- of assuming it. The change itself is an append-only history row.

ALTER TABLE students
  ADD COLUMN inclusion_category ENUM('none', 'blind', 'other') NOT NULL DEFAULT 'none' AFTER religion,
  ADD KEY idx_student_inclusion (inclusion_category);

CREATE TABLE student_track_changes (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id            INT UNSIGNED NOT NULL,
  academic_year_id      INT UNSIGNED NOT NULL,
  from_class_id         INT UNSIGNED NOT NULL,
  to_class_id           INT UNSIGNED NOT NULL,
  from_pathway_code     VARCHAR(40)  NOT NULL,
  to_pathway_code       VARCHAR(40)  NOT NULL,
  prerequisite_subjects VARCHAR(255) NOT NULL COMMENT 'The subjects studied in the new track, as recorded by the school',
  prerequisite_evidence VARCHAR(255) NOT NULL COMMENT 'Document or register that proves the prerequisite',
  reason                VARCHAR(255) NOT NULL,
  changed_on            DATE NOT NULL,
  changed_by            INT UNSIGNED NULL,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_track_change_student (student_id, changed_on),
  CONSTRAINT fk_track_change_student FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_track_change_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_track_change_from FOREIGN KEY (from_class_id) REFERENCES classes(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_track_change_to FOREIGN KEY (to_class_id) REFERENCES classes(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_track_change_actor FOREIGN KEY (changed_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
