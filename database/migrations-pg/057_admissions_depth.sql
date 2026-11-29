-- Nizam -- admissions depth: documents, decisions and the stage trail
-- (PostgreSQL twin of migration 057).
--
-- See database/migrations/057_admissions_depth.sql for the full reasoning.
-- Three questions the pipeline could not answer:
--   * Which papers has this family actually handed in? (admissions_documents)
--   * Who moved this application, when, and why? (admissions_history)
--   * How long has this child been waiting, and behind whom? (derived)
--
-- Additive only: two new tables, no column changed on admissions_applications.
-- The application row stays the current state; the history table is the record
-- of how it got there, and is never rewritten.

CREATE TABLE admissions_documents (
  id              INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  application_id  INTEGER      NOT NULL REFERENCES admissions_applications(id) ON DELETE CASCADE ON UPDATE CASCADE,
  kind            VARCHAR(20)  NOT NULL,
  -- A document can be marked received without a scan (the family handed in
  -- paper), so the file columns are nullable by design.
  original_name   VARCHAR(200) NULL,
  stored_name     VARCHAR(255) NULL,
  mime_type       VARCHAR(120) NULL,
  size_bytes      INTEGER      NULL,
  checksum_sha256 CHAR(64)     NULL,
  is_received     SMALLINT     NOT NULL DEFAULT 0,
  received_on     DATE         NULL,
  verified_by     INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  notes           VARCHAR(255) NULL,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_admission_document_kind CHECK (kind IN (
    'birth_certificate', 'identity', 'photo', 'previous_school',
    'medical', 'report_card', 'other'
  )),
  CONSTRAINT chk_admission_document_received CHECK (is_received IN (0, 1))
);

-- One checklist line per kind: "birth certificate" is either in or not, and
-- re-uploading replaces the file rather than creating a second line that makes
-- the checklist lie about its own completeness.
CREATE UNIQUE INDEX uq_admission_document ON admissions_documents (application_id, kind);
CREATE INDEX idx_admission_document_received ON admissions_documents (application_id, is_received);

CREATE TRIGGER trg_admissions_documents_updated_at
  BEFORE UPDATE ON admissions_documents
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

-- Append-only trail. A status change writes one row here and updates the
-- application; nothing ever edits or deletes a history row, so the trail
-- remains evidence even after the application moves on.
CREATE TABLE admissions_history (
  id             INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  application_id INTEGER      NOT NULL REFERENCES admissions_applications(id) ON DELETE CASCADE ON UPDATE CASCADE,
  from_status    VARCHAR(20)  NULL,
  to_status      VARCHAR(20)  NOT NULL,
  note           VARCHAR(500) NULL,
  actor_id       INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

COMMENT ON COLUMN admissions_history.from_status IS 'NULL = the application was created in this stage';

CREATE INDEX idx_admission_history_app ON admissions_history (application_id, created_at);

-- Documents are managed by the same people who already run the pipeline, so
-- this reuses the existing permission family rather than adding a fourth
-- admission permission every role template would have to learn. No permissions
-- are seeded here.

ALTER TABLE public.admissions_documents ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.admissions_documents;
CREATE POLICY nizam_app_full_access ON public.admissions_documents FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.admissions_history ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.admissions_history;
CREATE POLICY nizam_app_full_access ON public.admissions_history FOR ALL TO nizam_app USING (true) WITH CHECK (true);
