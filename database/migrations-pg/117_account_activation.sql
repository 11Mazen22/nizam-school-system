-- Nizam (PostgreSQL) -- school-only account lifecycle, twin of migration 117.
-- See database/migrations/117_account_activation.sql for the design notes.
-- Mechanical translation: TIMESTAMP instead of DATETIME, VARCHAR + CHECK
-- instead of ENUM, and a partial unique index instead of a generated column.

ALTER TABLE users
  ADD COLUMN activated_at TIMESTAMP NULL;

-- Backfill the fact before applying the default, so an upgraded account keeps
-- its real creation time instead of the migration's clock.
UPDATE users SET activated_at = COALESCE(created_at, NOW()) WHERE activated_at IS NULL;

ALTER TABLE users
  ALTER COLUMN activated_at SET DEFAULT CURRENT_TIMESTAMP;

CREATE TABLE account_activation_tokens (
  id            SERIAL PRIMARY KEY,
  user_id       INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  purpose       VARCHAR(12) NOT NULL CHECK (purpose IN ('activation', 'recovery')),
  code_prefix   VARCHAR(16) NOT NULL,
  code_digest   CHAR(64) NOT NULL,
  code_hash     VARCHAR(255) NOT NULL,
  active_slot   SMALLINT NULL DEFAULT 1 CHECK (active_slot IS NULL OR active_slot = 1),
  attempts      INTEGER NOT NULL DEFAULT 0,
  issued_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at    TIMESTAMP NOT NULL,
  used_at       TIMESTAMP NULL,
  used_ip       VARCHAR(45) NULL,
  created_by    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  revoked_at    TIMESTAMP NULL,
  revoked_by    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE UNIQUE INDEX uq_activation_code_digest ON account_activation_tokens (code_digest);
CREATE UNIQUE INDEX uq_activation_active
  ON account_activation_tokens (user_id, purpose) WHERE active_slot = 1;
CREATE INDEX idx_activation_user ON account_activation_tokens (user_id, purpose, used_at);
CREATE INDEX idx_activation_expiry ON account_activation_tokens (expires_at, used_at);

ALTER TABLE public.account_activation_tokens ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.account_activation_tokens;
CREATE POLICY nizam_app_full_access ON public.account_activation_tokens
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.account_activation_tokens TO nizam_app;
GRANT USAGE, SELECT ON SEQUENCE public.account_activation_tokens_id_seq TO nizam_app;
-- anon/authenticated are Supabase-created PostgREST roles. A self-hosted
-- PostgreSQL has neither, so the REVOKE is role-existence guarded exactly like
-- migrations 026/027/029/033/034/065/066.
DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon') THEN
    REVOKE ALL ON TABLE public.account_activation_tokens FROM anon;
  END IF;
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
    REVOKE ALL ON TABLE public.account_activation_tokens FROM authenticated;
  END IF;
END $$;
