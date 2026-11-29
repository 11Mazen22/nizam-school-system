-- Nizam -- correspondence dispatch and acknowledgment (PostgreSQL twin of 081).

ALTER TABLE executive_correspondence
  ADD COLUMN dispatched_on DATE NULL,
  ADD COLUMN dispatched_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD COLUMN dispatch_note VARCHAR(500) NULL,
  ADD COLUMN acknowledged_on DATE NULL,
  ADD COLUMN acknowledged_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD COLUMN acknowledgment_reference VARCHAR(60) NULL,
  ADD COLUMN acknowledgment_note VARCHAR(500) NULL;

CREATE INDEX idx_executive_correspondence_ack ON executive_correspondence (acknowledged_on, dispatched_on);
