-- Nizam -- standalone Admin Recovery Center audit and throttling records.
-- PostgreSQL twin of database/migrations/066_recovery_center.sql.
--
-- 065 built the credential (user_recovery_keys) and the in-app card flow.
-- This migration adds what the standalone center needs to be safe alone:
--
--   * delivered_at separates "the manager was shown this replacement code"
--     from "the rotation committed but the window closed first". A reset never
--     stores plaintext, so an undelivered key is reissued, not recovered.
--   * recovery_events is an append-only security trail. It records no code,
--     no password and no raw address.
--   * recovery_attempts is the database-backed throttle, so closing and
--     reopening the browser does not reset a guessing budget.

ALTER TABLE user_recovery_keys
  ADD COLUMN IF NOT EXISTS delivered_at TIMESTAMPTZ NULL;

CREATE TABLE IF NOT EXISTS recovery_events (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  event_type    VARCHAR(40) NOT NULL,
  user_id       INTEGER NULL,
  key_prefix    VARCHAR(16) NULL,
  success       BOOLEAN NOT NULL DEFAULT TRUE,
  ip_hash       CHAR(64) NULL,
  reference     CHAR(32) NOT NULL,
  tool_version  VARCHAR(20) NOT NULL,
  created_at    TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_recovery_events_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_recovery_events_type_time
  ON recovery_events (event_type, created_at);
CREATE INDEX IF NOT EXISTS idx_recovery_events_user_time
  ON recovery_events (user_id, created_at);

CREATE TABLE IF NOT EXISTS recovery_attempts (
  id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  ip_hash      CHAR(64) NOT NULL,
  succeeded    BOOLEAN NOT NULL,
  attempted_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_recovery_attempts_window
  ON recovery_attempts (ip_hash, attempted_at);

GRANT SELECT, INSERT ON TABLE public.recovery_events TO nizam_app;
GRANT SELECT, INSERT, DELETE ON TABLE public.recovery_attempts TO nizam_app;

DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon') THEN
    REVOKE ALL ON TABLE public.recovery_events FROM anon;
    REVOKE ALL ON TABLE public.recovery_attempts FROM anon;
  END IF;
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
    REVOKE ALL ON TABLE public.recovery_events FROM authenticated;
    REVOKE ALL ON TABLE public.recovery_attempts FROM authenticated;
  END IF;
END
$$;

ALTER TABLE public.recovery_events ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.recovery_events;
CREATE POLICY nizam_app_full_access ON public.recovery_events
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.recovery_attempts ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.recovery_attempts;
CREATE POLICY nizam_app_full_access ON public.recovery_attempts
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
