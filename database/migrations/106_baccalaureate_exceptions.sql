-- Nizam -- Decision 150/2026, Article 10 exception cases.
--
-- Article 10 gives a learner a free second opportunity and, for illness,
-- counts the year as not consumed. Those outcomes are decisions with a
-- medical report and an approval, not an attendance status typed by a clerk.
-- The platform therefore keeps an explicit case file: the report that
-- supports it, who approved it and when, and whether a second opportunity was
-- granted and used. The year-not-counted and second-opportunity flags are
-- derived from *approved* cases only.
--
-- Four case types are recorded:
--   exceptional_absence  -- absence beyond the ordinary allowance
--   exam_illness        -- illness during the examination period
--   year_illness        -- illness that prevents the year from counting
--   sudden_illness_exam -- sudden illness during a sitting (two reports)

CREATE TABLE baccalaureate_exception_cases (
  id                        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id                INT UNSIGNED NOT NULL,
  academic_year_id          INT UNSIGNED NOT NULL,
  case_type                 ENUM('exceptional_absence', 'exam_illness', 'year_illness', 'sudden_illness_exam') NOT NULL,
  from_date                 DATE NOT NULL,
  to_date                   DATE NULL,
  report_reference          VARCHAR(120) NOT NULL COMMENT 'Medical report or official document reference',
  report_issuer             VARCHAR(160) NULL,
  approval_status           ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  approved_by               INT UNSIGNED NULL,
  approved_at               DATETIME NULL,
  rejection_reason          VARCHAR(255) NULL,
  second_opportunity_granted TINYINT(1) NOT NULL DEFAULT 0,
  second_opportunity_used_on DATE NULL,
  notes                     VARCHAR(500) NULL,
  created_by                INT UNSIGNED NULL,
  created_at                DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at                DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_bac_exception_student (student_id, academic_year_id, from_date),
  KEY idx_bac_exception_status (approval_status),
  CONSTRAINT fk_bac_exception_student FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_bac_exception_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_bac_exception_approver FOREIGN KEY (approved_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_bac_exception_creator FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
