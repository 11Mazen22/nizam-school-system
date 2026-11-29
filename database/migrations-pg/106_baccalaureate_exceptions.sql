-- Nizam -- Decision 150/2026 Article 10 exception cases, PostgreSQL twin of 106.
CREATE TABLE baccalaureate_exception_cases (
  id                         SERIAL PRIMARY KEY,
  student_id                 INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
  academic_year_id           INTEGER NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE,
  case_type                  VARCHAR(30) NOT NULL
    CHECK (case_type IN ('exceptional_absence', 'exam_illness', 'year_illness', 'sudden_illness_exam')),
  from_date                  DATE NOT NULL,
  to_date                    DATE NULL,
  report_reference           VARCHAR(120) NOT NULL,
  report_issuer              VARCHAR(160) NULL,
  approval_status            VARCHAR(10) NOT NULL DEFAULT 'pending'
    CHECK (approval_status IN ('pending', 'approved', 'rejected')),
  approved_by                INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  approved_at                TIMESTAMP NULL,
  rejection_reason           VARCHAR(255) NULL,
  second_opportunity_granted BOOLEAN NOT NULL DEFAULT FALSE,
  second_opportunity_used_on DATE NULL,
  notes                      VARCHAR(500) NULL,
  created_by                 INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  created_at                 TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at                 TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_bac_exception_student ON baccalaureate_exception_cases (student_id, academic_year_id, from_date);
CREATE INDEX idx_bac_exception_status ON baccalaureate_exception_cases (approval_status);

ALTER TABLE public.baccalaureate_exception_cases ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.baccalaureate_exception_cases;
CREATE POLICY nizam_app_full_access ON public.baccalaureate_exception_cases
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
