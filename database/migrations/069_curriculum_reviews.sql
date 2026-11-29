-- Nizam School Management System
-- Migration 069: curriculum reviews -- the "check" and "act" of the cycle.
--
-- A plan says what will be taught; records and coverage say what was taught.
-- A review is the department's judgement on that evidence: what worked, what
-- did not, and what will change. Completing a review stores the coverage at
-- that moment, because coverage keeps moving with every teaching record and a
-- review must remain readable years later exactly as it was written.
--
-- Additive only.

CREATE TABLE curriculum_reviews (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_id           INT UNSIGNED NOT NULL,
  academic_year_id  INT UNSIGNED NOT NULL,
  review_date       DATE NOT NULL,
  coverage_snapshot TINYINT UNSIGNED NULL COMMENT 'coverage % frozen when the review was completed',
  findings_en       TEXT NULL,
  findings_ar       TEXT NULL,
  actions_en        TEXT NULL,
  actions_ar        TEXT NULL,
  status            ENUM('draft','completed') NOT NULL DEFAULT 'draft',
  created_by        INT UNSIGNED NULL,
  completed_at      DATETIME NULL,
  completed_by      INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_curriculum_review_plan (plan_id, review_date),
  CONSTRAINT fk_curriculum_review_plan
    FOREIGN KEY (plan_id) REFERENCES curriculum_plans(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_curriculum_review_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_curriculum_review_created_by
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_curriculum_review_completed_by
    FOREIGN KEY (completed_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
