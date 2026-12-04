-- Nizam (PostgreSQL) -- school-assisted recovery requests, twin of
-- migration 119. See database/migrations/119_account_recovery_requests.sql
-- for the design notes. Mechanical translation: SERIAL, VARCHAR + CHECK
-- instead of ENUM, and a partial unique index instead of the NULL-slot trick.

CREATE TABLE account_recovery_requests (
  id                  SERIAL PRIMARY KEY,
  reference           VARCHAR(24) NOT NULL,
  user_id             INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  claimed_identifier  VARCHAR(190) NOT NULL,
  requester_name      VARCHAR(190) NULL,
  contact_note        VARCHAR(255) NULL,
  reason              VARCHAR(500) NULL,
  status              VARCHAR(12) NOT NULL DEFAULT 'pending'
                        CHECK (status IN ('pending','verified','approved','rejected','cancelled')),
  open_slot           SMALLINT NULL DEFAULT 1 CHECK (open_slot IS NULL OR open_slot = 1),
  requested_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  requested_ip        VARCHAR(45) NULL,
  verified_at         TIMESTAMP NULL,
  verified_by         INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  verification_note   VARCHAR(500) NULL,
  approved_at         TIMESTAMP NULL,
  approved_by         INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  rejected_at         TIMESTAMP NULL,
  rejected_by         INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  rejection_reason    VARCHAR(500) NULL,
  activation_token_id INTEGER NULL REFERENCES account_activation_tokens(id)
                        ON DELETE SET NULL ON UPDATE CASCADE,
  issued_at           TIMESTAMP NULL,
  expires_at          TIMESTAMP NULL
);

CREATE UNIQUE INDEX uq_recovery_request_reference
  ON account_recovery_requests (reference);
CREATE UNIQUE INDEX uq_recovery_request_open
  ON account_recovery_requests (user_id) WHERE open_slot = 1;
CREATE INDEX idx_recovery_request_queue
  ON account_recovery_requests (status, requested_at);
CREATE INDEX idx_recovery_request_ip
  ON account_recovery_requests (requested_ip, requested_at);

ALTER TABLE public.account_recovery_requests ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.account_recovery_requests;
CREATE POLICY nizam_app_full_access ON public.account_recovery_requests
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.account_recovery_requests TO nizam_app;
GRANT USAGE, SELECT ON SEQUENCE public.account_recovery_requests_id_seq TO nizam_app;

DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon') THEN
    REVOKE ALL ON TABLE public.account_recovery_requests FROM anon;
  END IF;
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
    REVOKE ALL ON TABLE public.account_recovery_requests FROM authenticated;
  END IF;
END $$;
