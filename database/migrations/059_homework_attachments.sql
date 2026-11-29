-- Nizam School Management System
-- Migration 059: homework evidence files.
--
-- The homework chain already runs create -> publish -> review -> feedback. What
-- it could not do was hold the work itself: a teacher marking a worksheet had no
-- way to keep what the student handed in, so feedback pointed at nothing and a
-- re-mark could never be checked against the paper it judged.
--
-- Additive only. One new table, nothing existing altered, nothing seeded.
--
-- Why a table and not a column on homework_submissions: a submission row exists
-- only once a student has been reviewed, but evidence can arrive before that --
-- and one submission may legitimately carry more than one file (a scanned page
-- and a photo of the model, say). Uploaded files are stored through
-- UploadService and streamed back only through a permission-checked route, never
-- from a path the browser supplies.

CREATE TABLE homework_attachments (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  assignment_id   INT UNSIGNED NOT NULL,
  -- NULL while the file has arrived but no student has been matched to it yet
  -- (a pile of paper handed in at the front desk).
  student_id      INT UNSIGNED NULL,
  original_name   VARCHAR(200) NOT NULL,
  stored_name     VARCHAR(255) NOT NULL,
  mime_type       VARCHAR(120) NOT NULL,
  size_bytes      INT UNSIGNED NOT NULL,
  checksum_sha256 CHAR(64) NOT NULL,
  note            VARCHAR(255) NULL,
  uploaded_by     INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_homework_attachment_assignment (assignment_id, student_id),
  KEY idx_homework_attachment_student (student_id),
  -- The same file (identical bytes) for the same assignment and student is a
  -- double upload, not a second piece of evidence.
  UNIQUE KEY uq_homework_attachment_file (assignment_id, student_id, checksum_sha256),
  CONSTRAINT fk_homework_attachment_assignment
    FOREIGN KEY (assignment_id) REFERENCES homework_assignments(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_homework_attachment_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_homework_attachment_user
    FOREIGN KEY (uploaded_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Uploading evidence is reviewing homework, so it rides on the existing
-- homework.manage permission rather than inventing a fourth switch for the same
-- staff. No permissions are seeded here.
