-- Nizam -- curriculum reviews (PostgreSQL twin of migration 069).

CREATE TABLE curriculum_reviews (
  id                SERIAL PRIMARY KEY,
  plan_id           INTEGER NOT NULL REFERENCES curriculum_plans(id) ON DELETE CASCADE ON UPDATE CASCADE,
  academic_year_id  INTEGER NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE CASCADE,
  review_date       DATE NOT NULL,
  coverage_snapshot SMALLINT NULL,
  findings_en       TEXT NULL,
  findings_ar       TEXT NULL,
  actions_en        TEXT NULL,
  actions_ar        TEXT NULL,
  status            VARCHAR(10) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'completed')),
  created_by        INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  completed_at      TIMESTAMP NULL,
  completed_by      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_curriculum_review_plan ON curriculum_reviews (plan_id, review_date);

-- Every public table needs both the RLS flag and the runtime policy in the
-- same migration (see 028_complete_app_role_rls.sql for why).
ALTER TABLE public.curriculum_reviews ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.curriculum_reviews;
CREATE POLICY nizam_app_full_access ON public.curriculum_reviews
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
