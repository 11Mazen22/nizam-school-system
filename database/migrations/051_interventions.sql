-- Nizam School Management System
-- Migration 051: academic support / intervention plans.
--
-- Additive only, and deliberately small: a plan records what was observed, what
-- the target is, who owns it, what has been done, and how it ended. It is not a
-- grade, and it never writes to assessments, attendance or behaviour -- those
-- remain the evidence it points at.
--
-- Permissions are the existing welfare.view / welfare.manage pair: support
-- planning is student welfare work, and inventing a second permission family
-- for it would split one responsibility across two switches.

CREATE TABLE intervention_plans (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  academic_year_id INT UNSIGNED NOT NULL,
  student_id       INT UNSIGNED NOT NULL,
  class_id         INT UNSIGNED NULL COMMENT 'enrolment snapshot when the plan was opened',
  subject_id       INT UNSIGNED NULL COMMENT 'focus subject, when the concern is subject-specific',
  reason           ENUM('attendance','performance','homework','behaviour','curriculum','other')
                   NOT NULL DEFAULT 'performance',
  concern          TEXT NOT NULL,
  baseline         VARCHAR(255) NULL COMMENT 'the measured starting point, in the school own words',
  target           VARCHAR(255) NOT NULL,
  owner_user_id    INT UNSIGNED NULL,
  started_on       DATE NOT NULL,
  review_on        DATE NULL,
  status           ENUM('open','monitoring','achieved','closed') NOT NULL DEFAULT 'open',
  outcome          TEXT NULL,
  closed_on        DATE NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_intervention_year_status (academic_year_id, status, review_on),
  KEY idx_intervention_student (student_id, status),
  KEY idx_intervention_owner (owner_user_id, status),
  CONSTRAINT fk_intervention_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_intervention_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_intervention_class
    FOREIGN KEY (class_id) REFERENCES classes(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_intervention_subject
    FOREIGN KEY (subject_id) REFERENCES subjects(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_intervention_owner
    FOREIGN KEY (owner_user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_intervention_created_by
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Every follow-up is appended, never edited over: the history of a support
-- plan is the point, not just its final line.
CREATE TABLE intervention_updates (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  intervention_id INT UNSIGNED NOT NULL,
  note            TEXT NOT NULL,
  progress        ENUM('on_track','improved','concern','no_change') NOT NULL DEFAULT 'on_track',
  recorded_on     DATE NOT NULL,
  recorded_by     INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_intervention_update_plan (intervention_id, recorded_on),
  CONSTRAINT fk_intervention_update_plan
    FOREIGN KEY (intervention_id) REFERENCES intervention_plans(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_intervention_update_user
    FOREIGN KEY (recorded_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
