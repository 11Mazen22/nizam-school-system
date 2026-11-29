-- Nizam -- account recovery: printed recovery cards, forced password change,
-- session revocation, and the portable recovery console.
-- PostgreSQL twin of database/migrations/065_recovery_system.sql.

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS session_epoch        INTEGER NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS must_change_password BOOLEAN NOT NULL DEFAULT FALSE;

CREATE TABLE IF NOT EXISTS user_recovery_keys (
  id            INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  user_id       INTEGER NOT NULL,
  key_prefix    VARCHAR(16) NOT NULL,
  key_digest    CHAR(64) NOT NULL UNIQUE,
  key_hash      VARCHAR(255) NOT NULL,
  -- 1 while active; NULL once revoked. PostgreSQL also treats NULLs as
  -- distinct in a unique index, so one active card per account is enforced.
  active_slot   SMALLINT NULL DEFAULT 1,
  created_at    TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by    INTEGER NULL,
  expires_at    TIMESTAMPTZ NULL,
  revoked_at    TIMESTAMPTZ NULL,
  revoked_by    INTEGER NULL,
  last_used_at  TIMESTAMPTZ NULL,
  last_used_ip  VARCHAR(45) NULL,
  use_count     INTEGER NOT NULL DEFAULT 0,
  CONSTRAINT uq_user_recovery_keys_active UNIQUE (user_id, active_slot),
  CONSTRAINT chk_user_recovery_keys_slot CHECK (active_slot IS NULL OR active_slot = 1),
  CONSTRAINT fk_user_recovery_keys_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_user_recovery_keys_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_user_recovery_keys_revoker
    FOREIGN KEY (revoked_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_user_recovery_keys_user
  ON user_recovery_keys (user_id, revoked_at);

CREATE TABLE IF NOT EXISTS recovery_console_tokens (
  slot_id       SMALLINT PRIMARY KEY DEFAULT 1 CHECK (slot_id = 1),
  token_digest  CHAR(64) NOT NULL UNIQUE,
  token_hash    VARCHAR(255) NOT NULL,
  issued_at     TIMESTAMPTZ NOT NULL,
  expires_at    TIMESTAMPTZ NOT NULL,
  used_at       TIMESTAMPTZ NULL
);

GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.user_recovery_keys TO nizam_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.recovery_console_tokens TO nizam_app;

DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon') THEN
    REVOKE ALL ON TABLE public.user_recovery_keys FROM anon;
    REVOKE ALL ON TABLE public.recovery_console_tokens FROM anon;
  END IF;
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
    REVOKE ALL ON TABLE public.user_recovery_keys FROM authenticated;
    REVOKE ALL ON TABLE public.recovery_console_tokens FROM authenticated;
  END IF;
END
$$;

ALTER TABLE public.user_recovery_keys ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.user_recovery_keys;
CREATE POLICY nizam_app_full_access ON public.user_recovery_keys
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.recovery_console_tokens ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.recovery_console_tokens;
CREATE POLICY nizam_app_full_access ON public.recovery_console_tokens
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
