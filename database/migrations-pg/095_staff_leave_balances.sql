-- Nizam (PostgreSQL) -- staff leave balances, twin of 095.
-- See database/migrations/095_staff_leave_balances.sql.

ALTER TABLE staff_leaves
  ADD COLUMN academic_year_id INTEGER NULL REFERENCES academic_years(id) ON DELETE RESTRICT,
  ADD COLUMN days_count NUMERIC(6,2) NULL,
  ADD COLUMN decided_at TIMESTAMP NULL;

CREATE INDEX idx_leaves_year_type ON staff_leaves (academic_year_id, teacher_id, leave_type, status);

UPDATE staff_leaves l
   SET academic_year_id = COALESCE(
         (SELECT y.id FROM academic_years y WHERE l.start_date BETWEEN y.start_date AND y.end_date LIMIT 1),
         (SELECT y.id FROM academic_years y WHERE y.is_active = 1 LIMIT 1)
       ),
       days_count = (l.end_date - l.start_date) + 1
 WHERE l.academic_year_id IS NULL;

CREATE TABLE staff_leave_entitlements (
  id               INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  teacher_id       INTEGER NOT NULL REFERENCES teachers(id) ON DELETE CASCADE,
  academic_year_id INTEGER NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE,
  leave_type       VARCHAR(20) NOT NULL CHECK (leave_type IN ('annual','sick','emergency','unpaid')),
  entitled_days    NUMERIC(6,2) NOT NULL DEFAULT 0,
  set_by           INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (teacher_id, academic_year_id, leave_type)
);

ALTER TABLE public.staff_leave_entitlements ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.staff_leave_entitlements;
CREATE POLICY nizam_app_full_access ON public.staff_leave_entitlements FOR ALL TO nizam_app USING (true) WITH CHECK (true);

