-- Nizam (PostgreSQL) -- transactional e-mail delivery and e-mail password
-- reset, twin of migration 125. See database/migrations/125_email_delivery.sql
-- for the design notes.

CREATE TABLE password_reset_tokens (
  id            SERIAL PRIMARY KEY,
  user_id       INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  token_digest  CHAR(64) NOT NULL,
  requested_ip  VARCHAR(45) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at    TIMESTAMP NOT NULL,
  used_at       TIMESTAMP NULL,
  revoked_at    TIMESTAMP NULL
);

CREATE UNIQUE INDEX uq_password_reset_digest ON password_reset_tokens (token_digest);
CREATE INDEX idx_password_reset_user ON password_reset_tokens (user_id, used_at, revoked_at);
CREATE INDEX idx_password_reset_expiry ON password_reset_tokens (expires_at);

ALTER TABLE public.password_reset_tokens ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.password_reset_tokens;
CREATE POLICY nizam_app_full_access ON public.password_reset_tokens
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.password_reset_tokens TO nizam_app;
GRANT USAGE, SELECT ON SEQUENCE public.password_reset_tokens_id_seq TO nizam_app;

CREATE TABLE email_outbox (
  id                   BIGSERIAL PRIMARY KEY,
  school_id            INTEGER NULL REFERENCES schools(id) ON DELETE SET NULL ON UPDATE CASCADE,
  recipient            VARCHAR(255) NOT NULL,
  message_type         VARCHAR(60) NOT NULL,
  locale               VARCHAR(5) NOT NULL DEFAULT 'ar',
  subject              VARCHAR(255) NOT NULL,
  html_body            TEXT NOT NULL,
  text_body            TEXT NOT NULL,
  idempotency_key      VARCHAR(120) NULL,
  status               VARCHAR(10) NOT NULL DEFAULT 'queued'
                       CHECK (status IN ('queued','sent','failed')),
  attempts             SMALLINT NOT NULL DEFAULT 0,
  provider_message_id  VARCHAR(120) NULL,
  failure_category     VARCHAR(60) NULL,
  last_error           VARCHAR(255) NULL,
  created_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_attempt_at      TIMESTAMP NULL,
  sent_at              TIMESTAMP NULL,
  next_attempt_at      TIMESTAMP NULL
);

CREATE UNIQUE INDEX uq_email_outbox_idempotency ON email_outbox (idempotency_key);
CREATE INDEX idx_email_outbox_due ON email_outbox (status, next_attempt_at);
CREATE INDEX idx_email_outbox_recipient ON email_outbox (recipient);

ALTER TABLE public.email_outbox ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.email_outbox;
CREATE POLICY nizam_app_full_access ON public.email_outbox
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.email_outbox TO nizam_app;
GRANT USAGE, SELECT ON SEQUENCE public.email_outbox_id_seq TO nizam_app;

ALTER TABLE users ADD COLUMN IF NOT EXISTS email_verified_at TIMESTAMP NULL;

DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon') THEN
    REVOKE ALL ON TABLE public.password_reset_tokens FROM anon;
    REVOKE ALL ON TABLE public.email_outbox FROM anon;
  END IF;
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
    REVOKE ALL ON TABLE public.password_reset_tokens FROM authenticated;
    REVOKE ALL ON TABLE public.email_outbox FROM authenticated;
  END IF;
END $$;
