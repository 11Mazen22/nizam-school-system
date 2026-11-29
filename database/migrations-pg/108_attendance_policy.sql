-- Nizam -- attendance policy engine, PostgreSQL twin of 108 (REQ-5.4 / 28.C).
CREATE TABLE attendance_policy_rules (
  id                SERIAL PRIMARY KEY,
  code              VARCHAR(40) NOT NULL UNIQUE,
  name_en           VARCHAR(150) NOT NULL,
  name_ar           VARCHAR(150) NOT NULL,
  academic_year_id  INTEGER NULL REFERENCES academic_years(id) ON DELETE CASCADE,
  grade_id          INTEGER NULL REFERENCES grades(id) ON DELETE CASCADE,
  track             VARCHAR(40) NULL,
  threshold_percent DECIMAL(5,2) NOT NULL,
  excused_treatment VARCHAR(20) NOT NULL DEFAULT 'counts_attended'
    CHECK (excused_treatment IN ('counts_attended', 'excluded', 'counts_absent')),
  late_treatment    VARCHAR(20) NOT NULL DEFAULT 'counts_attended'
    CHECK (late_treatment IN ('counts_attended', 'counts_absent', 'excluded')),
  enforcement       VARCHAR(20) NOT NULL DEFAULT 'advisory'
    CHECK (enforcement IN ('advisory', 'enforced')),
  effective_from    DATE NOT NULL,
  effective_to      DATE NULL,
  is_active         BOOLEAN NOT NULL DEFAULT TRUE,
  approved_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  approved_at       TIMESTAMP NULL,
  notes             VARCHAR(500) NULL,
  created_by        INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_attendance_policy_scope ON attendance_policy_rules (academic_year_id, grade_id, track, effective_from);

CREATE TABLE attendance_policy_overrides (
  id                SERIAL PRIMARY KEY,
  student_id        INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
  academic_year_id  INTEGER NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE,
  threshold_percent DECIMAL(5,2) NOT NULL,
  reason            VARCHAR(500) NOT NULL,
  effective_from    DATE NOT NULL,
  effective_to      DATE NULL,
  approved_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  approved_at       TIMESTAMP NULL,
  revoked_at        TIMESTAMP NULL,
  revoked_by        INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  revocation_reason VARCHAR(255) NULL,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_attendance_override_student ON attendance_policy_overrides (student_id, academic_year_id, effective_from);

ALTER TABLE public.attendance_policy_rules ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.attendance_policy_rules;
CREATE POLICY nizam_app_full_access ON public.attendance_policy_rules
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.attendance_policy_overrides ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.attendance_policy_overrides;
CREATE POLICY nizam_app_full_access ON public.attendance_policy_overrides
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
