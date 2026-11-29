-- Nizam -- per-user notification preferences (PostgreSQL).
--
-- Logical twin of database/migrations/062_notification_preferences.sql:
-- same key (user_id, category), same default (enabled), same cascade on user
-- deletion, same rule that `system` is not mutable (enforced in the service).
-- Types are the platform equivalents: BOOLEAN instead of TINYINT(1), TIMESTAMP
-- instead of DATETIME, no engine/charset clause.

CREATE TABLE IF NOT EXISTS notification_preferences (
  user_id    INT NOT NULL,
  category   VARCHAR(50) NOT NULL,
  is_enabled BOOLEAN NOT NULL DEFAULT TRUE,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, category),
  CONSTRAINT fk_notification_preference_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE
);

ALTER TABLE public.notification_preferences ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.notification_preferences;
CREATE POLICY nizam_app_full_access ON public.notification_preferences
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
