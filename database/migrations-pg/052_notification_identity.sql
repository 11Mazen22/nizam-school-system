-- Nizam -- notification identity (PostgreSQL twin of migration 052).
--
-- See database/migrations/052_notification_identity.sql for the full reasoning.
-- A notification that represents a standing condition must be able to exist
-- once per condition, not once per page load, and must be able to stop being
-- actionable when the condition ends. dedupe_key identifies the condition;
-- resolved_at marks it no longer current. Both are nullable so every existing
-- per-event notification keeps working exactly as before.

ALTER TABLE notifications
  ADD COLUMN dedupe_key  VARCHAR(120) NULL,
  ADD COLUMN resolved_at TIMESTAMP    NULL;

-- Postgres unique indexes also allow any number of NULL keys, so broadcast and
-- per-event notifications (dedupe_key IS NULL) are unaffected.
CREATE UNIQUE INDEX uq_notifications_dedupe ON notifications (user_id, dedupe_key);
