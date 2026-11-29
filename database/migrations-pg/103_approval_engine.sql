-- Nizam -- one approval/task engine (PostgreSQL twin of 103).
--
-- See database/migrations/103_approval_engine.sql for the reasoning. The
-- decision log is append-only: no update and no delete path.

CREATE TABLE approval_decisions (
  id            BIGSERIAL PRIMARY KEY,
  source        VARCHAR(40) NOT NULL,
  subject_id    BIGINT NOT NULL,
  subject_label VARCHAR(200) NOT NULL,
  action        VARCHAR(24) NOT NULL,
  note          TEXT NULL,
  actor_id      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  decided_at    TIMESTAMP NOT NULL,
  CONSTRAINT chk_approval_action CHECK (action IN ('approve', 'reject', 'achieved', 'not_achieved'))
);

CREATE INDEX idx_approval_decisions_subject ON approval_decisions (source, subject_id, decided_at);
CREATE INDEX idx_approval_decisions_actor ON approval_decisions (actor_id, decided_at);

ALTER TABLE public.approval_decisions ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.approval_decisions;
CREATE POLICY nizam_app_full_access ON public.approval_decisions
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
