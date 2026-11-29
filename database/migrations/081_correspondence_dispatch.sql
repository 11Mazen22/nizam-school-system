-- Nizam School Management System
-- Migration 081: correspondence dispatch and acknowledgment.
--
-- The register already holds the reference and the letter itself. This adds
-- the two dated facts that close the loop: when the letter left the office
-- (dispatch) and when the other side confirmed receipt (acknowledgment).
--
-- Both are recorded facts, never defaults:
--   dispatched_on    >= doc_date, never in the future, recorded once
--   acknowledged_on  >= dispatched_on, never in the future, recorded once
--
-- Attachments are already carried by executive_documents +
-- executive_document_links (entity_type = 'correspondence').

ALTER TABLE executive_correspondence
  ADD COLUMN dispatched_on     DATE NULL AFTER body,
  ADD COLUMN dispatched_by     INT UNSIGNED NULL AFTER dispatched_on,
  ADD COLUMN dispatch_note     VARCHAR(500) NULL AFTER dispatched_by,
  ADD COLUMN acknowledged_on   DATE NULL AFTER dispatch_note,
  ADD COLUMN acknowledged_by   INT UNSIGNED NULL AFTER acknowledged_on,
  ADD COLUMN acknowledgment_reference VARCHAR(60) NULL AFTER acknowledged_by,
  ADD COLUMN acknowledgment_note VARCHAR(500) NULL AFTER acknowledgment_reference,
  ADD KEY idx_executive_correspondence_ack (acknowledged_on, dispatched_on),
  ADD CONSTRAINT fk_executive_correspondence_dispatcher
    FOREIGN KEY (dispatched_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT fk_executive_correspondence_acknowledger
    FOREIGN KEY (acknowledged_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE;
