-- Nizam -- learner exit register (PostgreSQL twin of 101).
--
-- See database/migrations/101_student_exits.sql for the reasoning. An exit is a
-- record, never a deleted row; reversing it keeps the original.

CREATE TABLE student_exits (
  id               SERIAL PRIMARY KEY,
  student_id       INTEGER NOT NULL REFERENCES students(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  exit_type        VARCHAR(12) NOT NULL,
  exit_date        DATE NOT NULL,
  destination      VARCHAR(160) NULL,
  reason           TEXT NOT NULL,
  academic_year_id INTEGER NULL REFERENCES academic_years(id) ON DELETE SET NULL ON UPDATE CASCADE,
  recorded_by      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP NOT NULL,
  reversed_at      TIMESTAMP NULL,
  reversed_by      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  reverse_reason   VARCHAR(255) NULL,
  CONSTRAINT chk_exits_type CHECK (exit_type IN ('graduated', 'transferred', 'withdrawn', 'other'))
);

CREATE INDEX idx_exits_student ON student_exits (student_id, reversed_at);
CREATE INDEX idx_exits_type ON student_exits (exit_type, exit_date);

ALTER TABLE public.student_exits ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.student_exits;
CREATE POLICY nizam_app_full_access ON public.student_exits
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
