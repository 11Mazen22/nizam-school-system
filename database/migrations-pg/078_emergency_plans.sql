-- Nizam -- emergency plans and drills (PostgreSQL twin of 078).

CREATE TABLE emergency_plans (
  id             SERIAL PRIMARY KEY,
  reference      VARCHAR(20) NOT NULL UNIQUE,
  plan_type      VARCHAR(20) NOT NULL
                   CHECK (plan_type IN ('fire','earthquake','evacuation','lockdown','medical','flood','other')),
  title          VARCHAR(190) NOT NULL,
  scope          VARCHAR(500) NULL,
  version        SMALLINT NOT NULL DEFAULT 1,
  summary        TEXT NULL,
  status         VARCHAR(10) NOT NULL DEFAULT 'draft'
                   CHECK (status IN ('draft','approved','retired')),
  next_review_on DATE NULL,
  approved_by    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  approved_at    TIMESTAMP NULL,
  retired_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  retired_at     TIMESTAMP NULL,
  retire_reason  VARCHAR(500) NULL,
  created_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_emergency_plans_status ON emergency_plans (status, next_review_on);
CREATE INDEX idx_emergency_plans_type ON emergency_plans (plan_type, status);

CREATE TABLE emergency_drills (
  id               SERIAL PRIMARY KEY,
  plan_id          INTEGER NOT NULL REFERENCES emergency_plans(id) ON DELETE CASCADE ON UPDATE CASCADE,
  drilled_on       DATE NOT NULL,
  outcome          VARCHAR(12) NOT NULL
                     CHECK (outcome IN ('completed','partial','aborted')),
  duration_minutes SMALLINT NULL,
  participants     INTEGER NULL,
  zones            VARCHAR(500) NULL,
  findings         TEXT NULL,
  follow_up        VARCHAR(2000) NULL,
  conducted_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  recorded_by      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_emergency_drills_plan ON emergency_drills (plan_id, drilled_on);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('emergency.view', 'View emergency plans and drill records', 'عرض خطط الطوارئ وسجلات التدريبات', 'safety'),
  ('emergency.manage', 'Draft emergency plans and record drills', 'إعداد خطط الطوارئ وتسجيل التدريبات', 'safety'),
  ('emergency.approve', 'Approve and retire emergency plans', 'اعتماد خطط الطوارئ وإنهاء العمل بها', 'safety')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('emergency.view', 'emergency.manage', 'emergency.approve')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'health_officer', 'student_affairs', 'transport_manager', 'registrar')
  AND p.code IN ('emergency.view')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('health_officer', 'student_affairs', 'transport_manager')
  AND p.code IN ('emergency.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('emergency.view')
ON CONFLICT DO NOTHING;

ALTER TABLE public.emergency_plans ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.emergency_plans;
CREATE POLICY nizam_app_full_access ON public.emergency_plans
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.emergency_drills ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.emergency_drills;
CREATE POLICY nizam_app_full_access ON public.emergency_drills
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
