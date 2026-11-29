-- Nizam School Management System
-- Migration 108: configurable attendance policy (REQ-5.4, REQ-28.C).
--
-- Attendance was already recorded. What was missing was a *rule*: which
-- percentage, from when, for which year, grade and track, how excused absence
-- and lateness count, and -- the important part -- whether the rule merely
-- advises or actually gates an examination.
--
-- The engine deliberately has no built-in threshold. Until the school records
-- and approves a rule here, the answer is "no attendance requirement is
-- configured", never an invented 85%. Decision 150/2026's 60% assessment
-- completion condition is a different rule and is never derived from this
-- table.
--
-- Two tables:
--
--   attendance_policy_rules      scoped, effective-dated threshold and
--                                treatment rules; advisory until approved
--   attendance_policy_overrides  one learner, one authorised threshold and a
--                                written reason, with its own approval
--
-- Nothing is deleted: a rule is deactivated, an override is revoked.

CREATE TABLE IF NOT EXISTS attendance_policy_rules (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code                 VARCHAR(40) NOT NULL,
  name_en              VARCHAR(150) NOT NULL,
  name_ar              VARCHAR(150) NOT NULL,
  academic_year_id     INT UNSIGNED NULL COMMENT 'NULL = every academic year',
  grade_id             INT UNSIGNED NULL COMMENT 'NULL = every grade',
  track                VARCHAR(40) NULL COMMENT 'NULL = every track',
  threshold_percent    DECIMAL(5,2) NOT NULL,
  excused_treatment    ENUM('counts_attended','excluded','counts_absent') NOT NULL DEFAULT 'counts_attended',
  late_treatment       ENUM('counts_attended','counts_absent','excluded') NOT NULL DEFAULT 'counts_attended',
  enforcement          ENUM('advisory','enforced') NOT NULL DEFAULT 'advisory',
  effective_from       DATE NOT NULL,
  effective_to         DATE NULL,
  is_active            TINYINT(1) NOT NULL DEFAULT 1,
  approved_by          INT UNSIGNED NULL,
  approved_at          DATETIME NULL,
  notes                VARCHAR(500) NULL,
  created_by           INT UNSIGNED NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_attendance_policy_code (code),
  KEY idx_attendance_policy_scope (academic_year_id, grade_id, track, effective_from),
  CONSTRAINT fk_attendance_policy_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_attendance_policy_grade FOREIGN KEY (grade_id) REFERENCES grades(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_attendance_policy_approver FOREIGN KEY (approved_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_attendance_policy_creator FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance_policy_overrides (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id        INT UNSIGNED NOT NULL,
  academic_year_id  INT UNSIGNED NOT NULL,
  threshold_percent DECIMAL(5,2) NOT NULL,
  reason            VARCHAR(500) NOT NULL,
  effective_from    DATE NOT NULL,
  effective_to      DATE NULL,
  approved_by       INT UNSIGNED NULL,
  approved_at       DATETIME NULL,
  revoked_at        DATETIME NULL,
  revoked_by        INT UNSIGNED NULL,
  revocation_reason VARCHAR(255) NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_attendance_override_student (student_id, academic_year_id, effective_from),
  CONSTRAINT fk_attendance_override_student FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_attendance_override_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_attendance_override_approver FOREIGN KEY (approved_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_attendance_override_revoker FOREIGN KEY (revoked_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
