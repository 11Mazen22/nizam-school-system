-- Nizam -- front-office SLA escalation (PostgreSQL twin of 091).
--
-- See database/migrations/091_request_escalation.sql for the full reasoning.
-- Additive only: five nullable/defaulted columns on the existing request row.

ALTER TABLE front_office_requests
  ADD COLUMN escalated_at TIMESTAMP NULL,
  ADD COLUMN escalated_to INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD COLUMN escalated_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD COLUMN escalation_reason VARCHAR(255) NULL,
  ADD COLUMN escalation_count INTEGER NOT NULL DEFAULT 0;

CREATE INDEX idx_front_office_escalated ON front_office_requests (escalated_to, escalated_at);

-- Escalation is a new kind of step in the append-only request trail.
ALTER TABLE front_office_request_events DROP CONSTRAINT IF EXISTS front_office_request_events_event_check;
ALTER TABLE front_office_request_events ADD CONSTRAINT front_office_request_events_event_check
  CHECK (event IN ('submitted','assigned','reassigned','started','resolved','closed','escalated'));
