-- Nizam School Management System
-- Migration 057: admissions depth -- documents, decisions and the stage trail.
--
-- The pipeline already had nine stages, an assessment score and one decision
-- note. Three questions could not be answered from it:
--
--   * Which papers has this family actually handed in? (admissions_documents)
--   * Who moved this application, when, and why? (admissions_history)
--   * How long has this child been waiting, and behind whom? (derived)
--
-- Additive only: two new tables, no column changed on admissions_applications.
-- The application row stays the current state; the history table is the record
-- of how it got there, and is never rewritten.

CREATE TABLE admissions_documents (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id   INT UNSIGNED NOT NULL,
  kind             ENUM('birth_certificate','identity','photo','previous_school','medical','report_card','other') NOT NULL,
  -- A document can be marked received without a scan (the family handed in
  -- paper), so the file columns are nullable by design.
  original_name    VARCHAR(200) NULL,
  stored_name      VARCHAR(255) NULL,
  mime_type        VARCHAR(120) NULL,
  size_bytes       INT UNSIGNED NULL,
  checksum_sha256  CHAR(64) NULL,
  is_received      TINYINT(1) NOT NULL DEFAULT 0,
  received_on      DATE NULL,
  verified_by      INT UNSIGNED NULL,
  notes            VARCHAR(255) NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  -- One checklist line per kind: "birth certificate" is either in or not, and
  -- re-uploading replaces the file rather than creating a second line that
  -- makes the checklist lie about its own completeness.
  UNIQUE KEY uq_admission_document (application_id, kind),
  KEY idx_admission_document_received (application_id, is_received),
  CONSTRAINT fk_admission_document_app
    FOREIGN KEY (application_id) REFERENCES admissions_applications(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_admission_document_verifier
    FOREIGN KEY (verified_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Append-only trail. A status change writes one row here and updates the
-- application; nothing ever edits or deletes a history row, so the trail
-- remains evidence even after the application moves on.
CREATE TABLE admissions_history (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id INT UNSIGNED NOT NULL,
  from_status    VARCHAR(20) NULL COMMENT 'NULL = the application was created in this stage',
  to_status      VARCHAR(20) NOT NULL,
  note           VARCHAR(500) NULL,
  actor_id       INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_admission_history_app (application_id, created_at),
  CONSTRAINT fk_admission_history_app
    FOREIGN KEY (application_id) REFERENCES admissions_applications(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_admission_history_actor
    FOREIGN KEY (actor_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Documents are managed by the same people who already run the pipeline, so
-- this reuses the existing permission family rather than adding a fourth
-- admission permission every role template would have to learn.
