-- Nizam -- staff employment contracts (PostgreSQL twin of 100).
--
-- See database/migrations/100_employment_contracts.sql for the reasoning.
-- No salary figure is stored. A contract is never deleted; ending it stamps
-- the row and appends an event.

CREATE TABLE employment_contracts (
  id              SERIAL PRIMARY KEY,
  teacher_id      INTEGER NOT NULL REFERENCES teachers(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  contract_number VARCHAR(40) NOT NULL UNIQUE,
  job_title       VARCHAR(120) NULL,
  contract_type   VARCHAR(12) NOT NULL,
  start_date      DATE NOT NULL,
  end_date        DATE NULL,
  status          VARCHAR(12) NOT NULL DEFAULT 'draft',
  signed_on       DATE NULL,
  ended_on        DATE NULL,
  end_reason      VARCHAR(255) NULL,
  notes           TEXT NULL,
  created_by      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at      TIMESTAMP NOT NULL,
  updated_at      TIMESTAMP NOT NULL,
  CONSTRAINT chk_contracts_type CHECK (contract_type IN ('permanent', 'fixed_term', 'part_time')),
  CONSTRAINT chk_contracts_status CHECK (status IN ('draft', 'active', 'ended', 'terminated')),
  CONSTRAINT chk_contracts_dates CHECK (end_date IS NULL OR end_date >= start_date)
);

CREATE INDEX idx_contracts_teacher ON employment_contracts (teacher_id, status, start_date);

CREATE TABLE employment_contract_events (
  id            SERIAL PRIMARY KEY,
  contract_id   INTEGER NOT NULL REFERENCES employment_contracts(id) ON DELETE CASCADE ON UPDATE CASCADE,
  action        VARCHAR(12) NOT NULL,
  actor_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  note          VARCHAR(255) NULL,
  happened_at   TIMESTAMP NOT NULL,
  CONSTRAINT chk_contract_event_action CHECK (action IN ('created', 'activated', 'ended', 'terminated'))
);

CREATE INDEX idx_contract_events ON employment_contract_events (contract_id, happened_at);

ALTER TABLE public.employment_contracts ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.employment_contracts;
CREATE POLICY nizam_app_full_access ON public.employment_contracts
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.employment_contract_events ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.employment_contract_events;
CREATE POLICY nizam_app_full_access ON public.employment_contract_events
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
