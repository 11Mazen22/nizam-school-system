-- Nizam -- reasoned exam score corrections (PostgreSQL twin of migration 070).

CREATE TABLE exam_score_corrections (
  id           SERIAL PRIMARY KEY,
  exam_id      INTEGER NOT NULL REFERENCES exams(id) ON DELETE CASCADE ON UPDATE CASCADE,
  student_id   INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE ON UPDATE CASCADE,
  subject_id   INTEGER NOT NULL REFERENCES subjects(id) ON DELETE CASCADE ON UPDATE CASCADE,
  old_score    NUMERIC(5,2) NULL,
  new_score    NUMERIC(5,2) NULL,
  reason       VARCHAR(500) NOT NULL,
  corrected_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_score_correction_exam ON exam_score_corrections (exam_id, created_at);
CREATE INDEX idx_score_correction_student ON exam_score_corrections (student_id);

-- Every public table needs both the RLS flag and the runtime policy in the
-- same migration (see 028_complete_app_role_rls.sql for why).
ALTER TABLE public.exam_score_corrections ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.exam_score_corrections;
CREATE POLICY nizam_app_full_access ON public.exam_score_corrections
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
