-- Nizam School Management System
-- Migration 107: examination sittings, candidates and invigilators.
--
-- Until now an exam was only a name, a term and a maximum mark. It had no
-- date, no room, no invigilator and no way to invite one learner to a
-- replacement sitting -- so the Article 10 second opportunity could be
-- authorised (REQ-5.10) but never actually scheduled (REQ-5.11).
--
-- This adds the scheduling layer, deliberately separate from the entitlement:
--
--   exam_sittings              one dated sitting of an exam (regular,
--                              replacement or exceptional), with a room and
--                              an optional class/subject scope
--   exam_sitting_candidates    the learners invited to that sitting, their
--                              attempt number and attendance outcome
--   exam_sitting_invigilators  who supervises, and in which role
--
-- Authorising an opportunity stays in `baccalaureate_exception_cases`; a
-- replacement candidate must point at an approved case (or carry a written
-- authorisation reference), so scheduling can never invent an entitlement.
--
-- Nothing is hard-deleted: a sitting is cancelled, a candidacy is marked
-- cancelled, and an invigilator assignment is ended with a timestamp.
--
-- Permissions are the examination module's existing pair: exams.view reads,
-- exams.manage writes. No new permission family is invented.

CREATE TABLE IF NOT EXISTS exam_sittings (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  exam_id          INT UNSIGNED NOT NULL,
  academic_year_id INT UNSIGNED NOT NULL,
  subject_id       INT UNSIGNED NULL,
  class_id         INT UNSIGNED NULL,
  sitting_type     ENUM('regular','replacement','exceptional') NOT NULL DEFAULT 'regular',
  scheduled_date   DATE NOT NULL,
  start_time       TIME NOT NULL,
  end_time         TIME NOT NULL,
  room_id          INT UNSIGNED NULL,
  capacity         SMALLINT UNSIGNED NULL COMMENT 'NULL means no stated limit',
  status           ENUM('planned','open','completed','cancelled') NOT NULL DEFAULT 'planned',
  notes            VARCHAR(500) NULL,
  notified_at      DATETIME NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_exam_sittings_slot (academic_year_id, scheduled_date, start_time, end_time),
  KEY idx_exam_sittings_exam (exam_id, status),
  KEY idx_exam_sittings_room (room_id, scheduled_date),
  CONSTRAINT fk_exam_sittings_exam FOREIGN KEY (exam_id) REFERENCES exams(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_exam_sittings_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_exam_sittings_subject FOREIGN KEY (subject_id) REFERENCES subjects(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_exam_sittings_class FOREIGN KEY (class_id) REFERENCES classes(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_exam_sittings_room FOREIGN KEY (room_id) REFERENCES rooms(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_exam_sittings_creator FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_sitting_candidates (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sitting_id              INT UNSIGNED NOT NULL,
  student_id              INT UNSIGNED NOT NULL,
  attempt_number          SMALLINT UNSIGNED NULL COMMENT 'NULL for a first sitting; 2+ for a replacement',
  status                  ENUM('invited','confirmed','attended','absent','cancelled') NOT NULL DEFAULT 'invited',
  authorization_reference VARCHAR(160) NULL COMMENT 'Approved exception case or written school authorisation',
  notes                   VARCHAR(500) NULL,
  created_by              INT UNSIGNED NULL,
  created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_exam_sitting_candidate (sitting_id, student_id),
  KEY idx_exam_sitting_candidates_student (student_id),
  CONSTRAINT fk_exam_sitting_candidates_sitting FOREIGN KEY (sitting_id) REFERENCES exam_sittings(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_exam_sitting_candidates_student FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_exam_sitting_candidates_creator FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_sitting_invigilators (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  sitting_id   INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NOT NULL,
  role         ENUM('lead','assistant') NOT NULL DEFAULT 'assistant',
  assigned_by  INT UNSIGNED NULL,
  assigned_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  removed_at   DATETIME NULL,
  removed_by   INT UNSIGNED NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_exam_sitting_invigilator (sitting_id, user_id),
  KEY idx_exam_sitting_invigilators_user (user_id, removed_at),
  CONSTRAINT fk_exam_sitting_invigilators_sitting FOREIGN KEY (sitting_id) REFERENCES exam_sittings(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_exam_sitting_invigilators_user FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_exam_sitting_invigilators_assigner FOREIGN KEY (assigned_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_exam_sitting_invigilators_remover FOREIGN KEY (removed_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
