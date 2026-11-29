-- Nizam (PostgreSQL) -- examination attempts, twin of 097.
-- See database/migrations/097_exam_attempts.sql.

ALTER TABLE exam_scores ADD COLUMN base_score NUMERIC(5,2) NULL;

UPDATE exam_scores SET base_score = score WHERE base_score IS NULL;

CREATE TABLE exam_attempts (
  id             INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  exam_id        INTEGER NOT NULL REFERENCES exams(id) ON DELETE CASCADE,
  student_id     INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
  subject_id     INTEGER NOT NULL REFERENCES subjects(id) ON DELETE CASCADE,
  attempt_number SMALLINT NOT NULL CHECK (attempt_number >= 2),
  score          NUMERIC(5,2) NOT NULL,
  notes          VARCHAR(255) NULL,
  recorded_by    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  recorded_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (exam_id, student_id, subject_id, attempt_number)
);

CREATE INDEX idx_exam_attempts_exam ON exam_attempts (exam_id, student_id, subject_id);

ALTER TABLE public.exam_attempts ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.exam_attempts;
CREATE POLICY nizam_app_full_access ON public.exam_attempts FOR ALL TO nizam_app USING (true) WITH CHECK (true);

