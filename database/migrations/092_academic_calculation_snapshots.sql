-- Nizam School Management System
-- Migration 092: academic calculation snapshots (historical-policy replay).
--
-- A grade band is configuration: an administrator can edit it at any time, and
-- until now a stored score was re-graded with whatever scale happened to be
-- active when the screen was opened. That makes a printed report card
-- unreproducible -- the same 82% could read B today and C after a settings
-- change, with nothing on record saying which policy produced the paper.
--
-- This table records the policy and the raw inputs behind each issued
-- calculation (one row per student, year, document and policy version):
--
--   policy_json   the exact grading scale, its bands, the rules-package
--                 version and the algorithm name;
--   policy_version a SHA-256 of that canonical JSON, used as the identity of
--                 the policy and as the idempotency key with the student;
--   inputs_json   the raw score/max/weight entries the result was computed
--                 from, so the result can be recalculated rather than merely
--                 re-labelled;
--   subjects_json the answer that was actually issued, per subject and overall.
--
-- A replay recalculates from inputs_json against policy_json, never against
-- the current configuration, and compares the answer with what was stored.
-- Nothing here is seeded; a row exists only after a report card is built.

CREATE TABLE IF NOT EXISTS academic_calculation_snapshots (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id         INT UNSIGNED NOT NULL,
  academic_year_id   INT UNSIGNED NOT NULL,
  document_key       VARCHAR(40) NOT NULL DEFAULT 'report-card',
  policy_version     CHAR(64) NOT NULL,
  rules_version      INT UNSIGNED NOT NULL,
  scale_id           INT UNSIGNED NULL,
  policy_json        MEDIUMTEXT NOT NULL,
  inputs_json        MEDIUMTEXT NOT NULL,
  subjects_json      MEDIUMTEXT NOT NULL,
  overall_percentage DECIMAL(6,2) NULL,
  overall_band       VARCHAR(20) NULL,
  overall_gpa        DECIMAL(3,2) NULL,
  overall_passing    TINYINT(1) NULL,
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_calc_snapshot_policy (student_id, academic_year_id, document_key, policy_version),
  KEY idx_calc_snapshot_student (student_id, created_at),
  KEY idx_calc_snapshot_year (academic_year_id, created_at),
  CONSTRAINT fk_calc_snapshot_student FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_calc_snapshot_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_calc_snapshot_scale FOREIGN KEY (scale_id) REFERENCES grading_scales(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
