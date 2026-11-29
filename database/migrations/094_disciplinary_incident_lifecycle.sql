-- Nizam -- disciplinary incident lifecycle (REQ-E.2).
--
-- A recorded incident is not a single free-text row that can be deleted. It
-- moves through a controlled sequence and every move is kept:
--
--   reported -> assessed -> responded -> resolved -> reviewed
--        \-> voided (only from reported, with a written reason)
--
-- The lifecycle is modelled in columns for the current state and in an
-- append-only `disciplinary_incident_events` table for the history. The
-- table is deliberately never updated or deleted from; a mistaken entry is
-- voided, not erased.

ALTER TABLE disciplinary_records
  ADD COLUMN status ENUM('reported','assessed','responded','resolved','reviewed','voided')
      NOT NULL DEFAULT 'reported' AFTER severity,
  ADD COLUMN owner_user_id INT UNSIGNED NULL AFTER status,
  ADD COLUMN assessed_at DATETIME NULL,
  ADD COLUMN responded_at DATETIME NULL,
  ADD COLUMN resolved_at DATETIME NULL,
  ADD COLUMN reviewed_at DATETIME NULL,
  ADD COLUMN voided_at DATETIME NULL,
  ADD COLUMN assessment_note TEXT NULL,
  ADD COLUMN response_summary TEXT NULL,
  ADD COLUMN resolution_summary TEXT NULL,
  ADD COLUMN review_outcome TEXT NULL,
  ADD COLUMN void_reason TEXT NULL,
  ADD CONSTRAINT fk_disciplinary_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL;

CREATE INDEX idx_disciplinary_status ON disciplinary_records (status, academic_year_id);

CREATE TABLE disciplinary_incident_events (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  record_id     INT UNSIGNED NOT NULL,
  from_status   VARCHAR(20) NOT NULL,
  to_status     VARCHAR(20) NOT NULL,
  actor_user_id INT UNSIGNED NULL,
  note          TEXT NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_incident_event_record FOREIGN KEY (record_id) REFERENCES disciplinary_records(id) ON DELETE CASCADE,
  CONSTRAINT fk_incident_event_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_incident_event_record (record_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Existing rows keep their history: the row itself was the report.
INSERT INTO disciplinary_incident_events (record_id, from_status, to_status, actor_user_id, note, created_at)
SELECT d.id, 'reported', d.status, d.reported_by,
       COALESCE(NULLIF(d.action_taken, ''), 'Record created before lifecycle tracking.'),
       COALESCE(d.created_at, NOW())
  FROM disciplinary_records d
 WHERE NOT EXISTS (SELECT 1 FROM disciplinary_incident_events e WHERE e.record_id = d.id);
