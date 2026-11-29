-- Nizam (PostgreSQL) -- disciplinary incident lifecycle, twin of 094.
-- See database/migrations/094_disciplinary_incident_lifecycle.sql.

ALTER TABLE disciplinary_records
  ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'reported'
      CHECK (status IN ('reported','assessed','responded','resolved','reviewed','voided')),
  ADD COLUMN owner_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  ADD COLUMN assessed_at TIMESTAMP NULL,
  ADD COLUMN responded_at TIMESTAMP NULL,
  ADD COLUMN resolved_at TIMESTAMP NULL,
  ADD COLUMN reviewed_at TIMESTAMP NULL,
  ADD COLUMN voided_at TIMESTAMP NULL,
  ADD COLUMN assessment_note TEXT NULL,
  ADD COLUMN response_summary TEXT NULL,
  ADD COLUMN resolution_summary TEXT NULL,
  ADD COLUMN review_outcome TEXT NULL,
  ADD COLUMN void_reason TEXT NULL;

CREATE INDEX idx_disciplinary_status ON disciplinary_records (status, academic_year_id);

CREATE TABLE disciplinary_incident_events (
  id            INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  record_id     INTEGER NOT NULL REFERENCES disciplinary_records(id) ON DELETE CASCADE,
  from_status   VARCHAR(20) NOT NULL,
  to_status     VARCHAR(20) NOT NULL,
  actor_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  note          TEXT NOT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_incident_event_record ON disciplinary_incident_events (record_id, id);

INSERT INTO disciplinary_incident_events (record_id, from_status, to_status, actor_user_id, note, created_at)
SELECT d.id, 'reported', d.status, d.reported_by,
       COALESCE(NULLIF(d.action_taken, ''), 'Record created before lifecycle tracking.'),
       COALESCE(d.created_at, CURRENT_TIMESTAMP)
  FROM disciplinary_records d
 WHERE NOT EXISTS (SELECT 1 FROM disciplinary_incident_events e WHERE e.record_id = d.id);

ALTER TABLE public.disciplinary_incident_events ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.disciplinary_incident_events;
CREATE POLICY nizam_app_full_access ON public.disciplinary_incident_events FOR ALL TO nizam_app USING (true) WITH CHECK (true);

