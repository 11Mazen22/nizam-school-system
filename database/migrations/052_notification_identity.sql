-- Nizam School Management System
-- Migration 052: notification identity
--
-- A notification that represents a standing condition ("this support plan's
-- review date has passed") must be able to exist once per condition, not once
-- per page load, and must be able to stop being actionable when the condition
-- ends. dedupe_key identifies the condition; resolved_at marks it no longer
-- current. Both are nullable so every existing per-event notification keeps
-- working exactly as before.
--
-- The unique key is (user_id, dedupe_key). MySQL/MariaDB allow any number of
-- NULL dedupe_key rows in a unique index, so broadcast and per-event
-- notifications are unaffected.

ALTER TABLE notifications
  ADD COLUMN dedupe_key VARCHAR(120) NULL AFTER link,
  ADD COLUMN resolved_at DATETIME NULL AFTER is_read,
  ADD UNIQUE KEY uq_notifications_dedupe (user_id, dedupe_key);
