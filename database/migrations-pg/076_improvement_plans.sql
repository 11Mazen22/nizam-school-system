-- Nizam -- school improvement plans (PostgreSQL twin of 076).

CREATE TABLE improvement_plans (
  id               SERIAL PRIMARY KEY,
  reference        VARCHAR(30) NOT NULL UNIQUE,
  title            VARCHAR(190) NOT NULL,
  summary          TEXT NULL,
  academic_year_id INTEGER NULL REFERENCES academic_years(id) ON DELETE SET NULL ON UPDATE CASCADE,
  owner_id         INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  status           VARCHAR(15) NOT NULL DEFAULT 'draft'
                   CHECK (status IN ('draft','active','completed','cancelled')),
  started_on       DATE NULL,
  completed_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  completed_at     TIMESTAMP NULL,
  cancelled_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  cancelled_at     TIMESTAMP NULL,
  cancel_reason    VARCHAR(500) NULL,
  created_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_improvement_plans_status ON improvement_plans (status, created_at);

CREATE TABLE improvement_goals (
  id           SERIAL PRIMARY KEY,
  plan_id      INTEGER NOT NULL REFERENCES improvement_plans(id) ON DELETE CASCADE ON UPDATE CASCADE,
  seq          SMALLINT NOT NULL DEFAULT 1,
  title        VARCHAR(190) NOT NULL,
  baseline     VARCHAR(500) NULL,
  target       VARCHAR(500) NOT NULL,
  measure      VARCHAR(500) NULL,
  due_on       DATE NULL,
  status       VARCHAR(15) NOT NULL DEFAULT 'open'
               CHECK (status IN ('open','achieved','not_achieved')),
  reviewed_by  INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  reviewed_at  TIMESTAMP NULL,
  verdict_note VARCHAR(1000) NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (plan_id, seq)
);

CREATE INDEX idx_improvement_goals_status ON improvement_goals (plan_id, status);

CREATE TABLE improvement_actions (
  id            SERIAL PRIMARY KEY,
  goal_id       INTEGER NOT NULL REFERENCES improvement_goals(id) ON DELETE CASCADE ON UPDATE CASCADE,
  description   VARCHAR(500) NOT NULL,
  owner_id      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  due_on        DATE NULL,
  status        VARCHAR(15) NOT NULL DEFAULT 'planned'
                CHECK (status IN ('planned','in_progress','done','cancelled')),
  started_at    TIMESTAMP NULL,
  completed_at  TIMESTAMP NULL,
  cancelled_at  TIMESTAMP NULL,
  cancel_reason VARCHAR(500) NULL,
  created_by    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_improvement_actions_goal ON improvement_actions (goal_id, status);

CREATE TABLE improvement_evidence (
  id        SERIAL PRIMARY KEY,
  action_id INTEGER NOT NULL REFERENCES improvement_actions(id) ON DELETE CASCADE ON UPDATE CASCADE,
  note      VARCHAR(1000) NOT NULL,
  added_by  INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  added_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_improvement_evidence_action ON improvement_evidence (action_id, added_at);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('improvement.view', 'View school improvement plans', 'عرض خطط تحسين المدرسة', 'operations'),
  ('improvement.manage', 'Create and run improvement plans', 'إنشاء خطط التحسين وتنفيذها', 'operations'),
  ('improvement.review', 'Review improvement goals', 'مراجعة أهداف التحسين', 'operations')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('improvement.view', 'improvement.manage', 'improvement.review')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'student_affairs', 'hr_officer', 'registrar')
  AND p.code IN ('improvement.view')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('improvement.view')
ON CONFLICT DO NOTHING;

ALTER TABLE public.improvement_plans ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.improvement_plans;
CREATE POLICY nizam_app_full_access ON public.improvement_plans
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.improvement_goals ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.improvement_goals;
CREATE POLICY nizam_app_full_access ON public.improvement_goals
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.improvement_actions ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.improvement_actions;
CREATE POLICY nizam_app_full_access ON public.improvement_actions
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.improvement_evidence ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.improvement_evidence;
CREATE POLICY nizam_app_full_access ON public.improvement_evidence
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
