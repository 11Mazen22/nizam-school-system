-- Nizam -- homework evidence files (PostgreSQL twin of migration 059).
--
-- See database/migrations/059_homework_attachments.sql for the full reasoning.
-- Evidence can arrive before a student is matched to it (student_id NULL, a pile
-- of paper handed in at the front desk), and one submission may carry more than
-- one file. Files are stored through UploadService and streamed back only
-- through a permission-checked route.

CREATE TABLE homework_attachments (
  id              INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  assignment_id   INTEGER      NOT NULL REFERENCES homework_assignments(id) ON DELETE CASCADE ON UPDATE CASCADE,
  student_id      INTEGER      NULL REFERENCES students(id) ON DELETE CASCADE ON UPDATE CASCADE,
  original_name   VARCHAR(200) NOT NULL,
  stored_name     VARCHAR(255) NOT NULL,
  mime_type       VARCHAR(120) NOT NULL,
  size_bytes      INTEGER      NOT NULL,
  checksum_sha256 CHAR(64)     NOT NULL,
  note            VARCHAR(255) NULL,
  uploaded_by     INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_homework_attachment_assignment ON homework_attachments (assignment_id, student_id);
CREATE INDEX idx_homework_attachment_student ON homework_attachments (student_id);

-- The same bytes for the same assignment and student is a double upload, not a
-- second piece of evidence. Postgres treats NULLs as distinct in a unique index,
-- which is exactly right here: two unmatched piles of paper are both allowed.
CREATE UNIQUE INDEX uq_homework_attachment_file
  ON homework_attachments (assignment_id, student_id, checksum_sha256);

ALTER TABLE public.homework_attachments ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.homework_attachments;
CREATE POLICY nizam_app_full_access ON public.homework_attachments FOR ALL TO nizam_app USING (true) WITH CHECK (true);
