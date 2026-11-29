-- Nizam School Management System
-- Migration 091: front-office SLA escalation and the unified request desk.
--
-- The front-office register already had an SLA clock (`due_at`) and an overdue
-- list, but no way to hand a breached request to a manager. This adds the
-- escalation record on the existing request row:
--
--   escalated_at, escalated_to, escalated_by, escalation_reason,
--   escalation_count
--
-- Escalation reassigns the request to a manager who holds
-- `front_office.manage`, keeps the original SLA deadline (so the breach is not
-- erased), appends an `escalated` event to the request trail, and notifies the
-- manager. There is no new status: the request stays in `assigned` /
-- `in_progress` and is worked by the manager.
--
-- The unified desk (`/requests`) is a read-only projection over this register
-- and `executive_requests`; it needs no schema of its own.

ALTER TABLE front_office_requests
  ADD COLUMN escalated_at DATETIME NULL AFTER closed_by,
  ADD COLUMN escalated_to INT UNSIGNED NULL AFTER escalated_at,
  ADD COLUMN escalated_by INT UNSIGNED NULL AFTER escalated_to,
  ADD COLUMN escalation_reason VARCHAR(255) NULL AFTER escalated_by,
  ADD COLUMN escalation_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER escalation_reason,
  ADD KEY idx_front_office_escalated (escalated_to, escalated_at),
  ADD CONSTRAINT fk_front_office_escalated_to FOREIGN KEY (escalated_to) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT fk_front_office_escalated_by FOREIGN KEY (escalated_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE;

-- Escalation is a new kind of step in the request trail, so the append-only
-- event enum must name it. Only `escalated` is added; existing values stay.
ALTER TABLE front_office_request_events
  MODIFY COLUMN event ENUM('submitted','assigned','reassigned','started','resolved','closed','escalated') NOT NULL;
