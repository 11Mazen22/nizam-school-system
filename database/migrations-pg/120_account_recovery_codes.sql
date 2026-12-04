-- Nizam (PostgreSQL) -- member-held recovery codes, twin of migration 120.
-- See database/migrations/120_account_recovery_codes.sql for the design notes.

CREATE TABLE account_recovery_codes (
  id           SERIAL PRIMARY KEY,
  user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  batch        CHAR(32) NOT NULL,
  position     SMALLINT NOT NULL,
  code_digest  CHAR(64) NOT NULL,
  created_by   INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at   TIMESTAMP NOT NULL,
  used_at      TIMESTAMP NULL,
  used_ip      VARCHAR(45) NULL,
  revoked_at   TIMESTAMP NULL
);

CREATE UNIQUE INDEX uq_recovery_code_digest ON account_recovery_codes (code_digest);
CREATE INDEX idx_recovery_code_user ON account_recovery_codes (user_id, used_at, revoked_at);
CREATE INDEX idx_recovery_code_expiry ON account_recovery_codes (expires_at);

ALTER TABLE public.account_recovery_codes ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.account_recovery_codes;
CREATE POLICY nizam_app_full_access ON public.account_recovery_codes
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.account_recovery_codes TO nizam_app;
GRANT USAGE, SELECT ON SEQUENCE public.account_recovery_codes_id_seq TO nizam_app;

DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon') THEN
    REVOKE ALL ON TABLE public.account_recovery_codes FROM anon;
  END IF;
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
    REVOKE ALL ON TABLE public.account_recovery_codes FROM authenticated;
  END IF;
END $$;
