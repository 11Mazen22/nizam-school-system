-- Nizam -- academic calculation snapshots (PostgreSQL twin of 092).
-- See database/migrations/092_academic_calculation_snapshots.sql for the reasoning.

CREATE TABLE academic_calculation_snapshots (
  id                 SERIAL PRIMARY KEY,
  student_id         INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE ON UPDATE CASCADE,
  academic_year_id   INTEGER NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE CASCADE,
  document_key       VARCHAR(40) NOT NULL DEFAULT 'report-card',
  policy_version     CHAR(64) NOT NULL,
  rules_version      INTEGER NOT NULL,
  scale_id           INTEGER NULL REFERENCES grading_scales(id) ON DELETE SET NULL ON UPDATE CASCADE,
  policy_json        TEXT NOT NULL,
  inputs_json        TEXT NOT NULL,
  subjects_json      TEXT NOT NULL,
  overall_percentage NUMERIC(6,2) NULL,
  overall_band       VARCHAR(20) NULL,
  overall_gpa        NUMERIC(3,2) NULL,
  overall_passing    BOOLEAN NULL,
  created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_calc_snapshot_policy UNIQUE (student_id, academic_year_id, document_key, policy_version)
);

CREATE INDEX idx_calc_snapshot_student ON academic_calculation_snapshots (student_id, created_at);
CREATE INDEX idx_calc_snapshot_year ON academic_calculation_snapshots (academic_year_id, created_at);

ALTER TABLE public.academic_calculation_snapshots ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.academic_calculation_snapshots;
CREATE POLICY nizam_app_full_access ON public.academic_calculation_snapshots
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
