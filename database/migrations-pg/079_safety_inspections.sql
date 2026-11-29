-- Nizam -- safety inspections (PostgreSQL twin of 079).

CREATE TABLE safety_inspections (
  id           SERIAL PRIMARY KEY,
  reference    VARCHAR(20) NOT NULL UNIQUE,
  area         VARCHAR(20) NOT NULL
                 CHECK (area IN ('buildings','classrooms','laboratories','playground','transport','kitchen','electrical','fire_safety','water','other')),
  inspected_on DATE NOT NULL,
  inspector_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  summary      TEXT NULL,
  status       VARCHAR(10) NOT NULL DEFAULT 'open'
                 CHECK (status IN ('open','closed')),
  closed_by    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  closed_at    TIMESTAMP NULL,
  created_by   INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_safety_inspections_area ON safety_inspections (area, inspected_on);
CREATE INDEX idx_safety_inspections_status ON safety_inspections (status, inspected_on);

CREATE TABLE safety_check_items (
  id            SERIAL PRIMARY KEY,
  inspection_id INTEGER NOT NULL REFERENCES safety_inspections(id) ON DELETE CASCADE ON UPDATE CASCADE,
  label         VARCHAR(190) NOT NULL,
  result        VARCHAR(6) NOT NULL
                  CHECK (result IN ('pass','fail','na')),
  note          VARCHAR(500) NULL,
  sort_order    INTEGER NOT NULL DEFAULT 0,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_safety_check_items_inspection ON safety_check_items (inspection_id, sort_order, id);

CREATE TABLE safety_findings (
  id                SERIAL PRIMARY KEY,
  inspection_id     INTEGER NOT NULL REFERENCES safety_inspections(id) ON DELETE CASCADE ON UPDATE CASCADE,
  check_item_id     INTEGER NULL REFERENCES safety_check_items(id) ON DELETE SET NULL ON UPDATE CASCADE,
  severity          VARCHAR(10) NOT NULL
                      CHECK (severity IN ('low','medium','high','critical')),
  description       TEXT NOT NULL,
  corrective_action TEXT NULL,
  due_on            DATE NULL,
  status            VARCHAR(10) NOT NULL DEFAULT 'open'
                      CHECK (status IN ('open','corrected','verified')),
  corrected_by      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  corrected_at      TIMESTAMP NULL,
  correction_note   TEXT NULL,
  verified_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  verified_at       TIMESTAMP NULL,
  verification_note TEXT NULL,
  created_by        INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_safety_findings_inspection ON safety_findings (inspection_id, status);
CREATE INDEX idx_safety_findings_severity ON safety_findings (severity, status);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('safety.view', 'View safety inspections and findings', 'عرض عمليات تفتيش السلامة والملاحظات', 'safety'),
  ('safety.manage', 'Record inspections, checklist items and findings', 'تسجيل عمليات التفتيش وقوائم الفحص والملاحظات', 'safety'),
  ('safety.verify', 'Verify corrections and close inspections', 'التحقق من التصحيحات وإتمام التفتيش', 'safety')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('safety.view', 'safety.manage', 'safety.verify')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'health_officer', 'student_affairs', 'transport_manager', 'registrar')
  AND p.code IN ('safety.view')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('health_officer', 'student_affairs', 'transport_manager')
  AND p.code IN ('safety.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('safety.view')
ON CONFLICT DO NOTHING;

ALTER TABLE public.safety_inspections ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.safety_inspections;
CREATE POLICY nizam_app_full_access ON public.safety_inspections
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.safety_check_items ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.safety_check_items;
CREATE POLICY nizam_app_full_access ON public.safety_check_items
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.safety_findings ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.safety_findings;
CREATE POLICY nizam_app_full_access ON public.safety_findings
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
