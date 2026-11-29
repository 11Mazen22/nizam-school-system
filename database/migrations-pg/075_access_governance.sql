-- Nizam -- access reviews and offboarding (PostgreSQL twin of 075).

CREATE TABLE access_reviews (
  id           SERIAL PRIMARY KEY,
  reference    VARCHAR(30) NOT NULL UNIQUE,
  title        VARCHAR(190) NOT NULL,
  scope        VARCHAR(15) NOT NULL DEFAULT 'all'
               CHECK (scope IN ('all','privileged')),
  status       VARCHAR(15) NOT NULL DEFAULT 'draft'
               CHECK (status IN ('draft','completed')),
  started_by   INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  started_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  completed_at TIMESTAMP NULL,
  notes        VARCHAR(500) NULL
);

CREATE INDEX idx_access_reviews_status ON access_reviews (status, started_at);

CREATE TABLE access_review_decisions (
  id               SERIAL PRIMARY KEY,
  review_id        INTEGER NOT NULL REFERENCES access_reviews(id) ON DELETE CASCADE ON UPDATE CASCADE,
  user_id          INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  role_code        VARCHAR(50) NULL,
  permission_count SMALLINT NOT NULL DEFAULT 0,
  last_login_at    TIMESTAMP NULL,
  mfa_enabled      SMALLINT NOT NULL DEFAULT 0,
  never_signed_in  SMALLINT NOT NULL DEFAULT 0,
  decision         VARCHAR(15) NOT NULL DEFAULT 'pending'
                   CHECK (decision IN ('pending','keep','reduce','suspend','offboard')),
  reason           VARCHAR(500) NULL,
  decided_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  decided_at       TIMESTAMP NULL,
  UNIQUE (review_id, user_id)
);

CREATE INDEX idx_access_review_decision_state ON access_review_decisions (review_id, decision);

CREATE TABLE offboarding_cases (
  id               SERIAL PRIMARY KEY,
  reference        VARCHAR(30) NOT NULL UNIQUE,
  user_id          INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  status           VARCHAR(15) NOT NULL DEFAULT 'open'
                   CHECK (status IN ('open','completed','cancelled')),
  last_working_day DATE NULL,
  reason           VARCHAR(500) NOT NULL,
  review_id        INTEGER NULL REFERENCES access_reviews(id) ON DELETE SET NULL ON UPDATE CASCADE,
  opened_by        INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  opened_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  completed_at     TIMESTAMP NULL,
  cancelled_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  cancelled_at     TIMESTAMP NULL,
  cancel_reason    VARCHAR(500) NULL
);

CREATE INDEX idx_offboarding_status ON offboarding_cases (status, opened_at);
CREATE INDEX idx_offboarding_user ON offboarding_cases (user_id, status);

CREATE TABLE offboarding_tasks (
  id       SERIAL PRIMARY KEY,
  case_id  INTEGER NOT NULL REFERENCES offboarding_cases(id) ON DELETE CASCADE ON UPDATE CASCADE,
  task_key VARCHAR(40) NOT NULL,
  is_done  SMALLINT NOT NULL DEFAULT 0,
  done_by  INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  done_at  TIMESTAMP NULL,
  note     VARCHAR(500) NULL,
  UNIQUE (case_id, task_key)
);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('access.review', 'Run access reviews', 'مراجعة صلاحيات الوصول', 'security'),
  ('offboarding.manage', 'Offboard accounts and revoke access', 'إنهاء حسابات الموظفين وسحب الوصول', 'security')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('access.review', 'offboarding.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('hr_officer', 'auditor')
  AND p.code IN ('access.review', 'offboarding.manage')
ON CONFLICT DO NOTHING;

ALTER TABLE public.access_reviews ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.access_reviews;
CREATE POLICY nizam_app_full_access ON public.access_reviews
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.access_review_decisions ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.access_review_decisions;
CREATE POLICY nizam_app_full_access ON public.access_review_decisions
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.offboarding_cases ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.offboarding_cases;
CREATE POLICY nizam_app_full_access ON public.offboarding_cases
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.offboarding_tasks ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.offboarding_tasks;
CREATE POLICY nizam_app_full_access ON public.offboarding_tasks
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
