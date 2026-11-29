-- Nizam -- asset register and maintenance lifecycle (PostgreSQL twin of 073).

CREATE TABLE assets (
  id                SERIAL PRIMARY KEY,
  asset_code        VARCHAR(30) NOT NULL UNIQUE,
  name              VARCHAR(150) NOT NULL,
  category          VARCHAR(20) NOT NULL DEFAULT 'other'
                    CHECK (category IN ('it','furniture','laboratory','library','sports','transport','building','other')),
  serial_no         VARCHAR(80) NULL,
  room_id           INTEGER NULL REFERENCES rooms(id) ON DELETE SET NULL ON UPDATE CASCADE,
  custodian_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  purchase_date     DATE NULL,
  purchase_cost     NUMERIC(12,2) NULL,
  condition_state   VARCHAR(15) NOT NULL DEFAULT 'good'
                    CHECK (condition_state IN ('new','good','fair','poor','unserviceable')),
  status            VARCHAR(15) NOT NULL DEFAULT 'in_service'
                    CHECK (status IN ('in_service','in_repair','retired','disposed')),
  notes             VARCHAR(1000) NULL,
  retired_at        TIMESTAMP NULL,
  retired_by        INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  retire_reason     VARCHAR(500) NULL,
  created_by        INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_assets_category_status ON assets (category, status);
CREATE INDEX idx_assets_room ON assets (room_id);
CREATE INDEX idx_assets_custodian ON assets (custodian_user_id);

CREATE TABLE asset_maintenance_requests (
  id            SERIAL PRIMARY KEY,
  reference     VARCHAR(30) NOT NULL UNIQUE,
  asset_id      INTEGER NOT NULL REFERENCES assets(id) ON DELETE CASCADE ON UPDATE CASCADE,
  reported_by   INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  problem       VARCHAR(500) NOT NULL,
  priority      VARCHAR(10) NOT NULL DEFAULT 'normal'
                CHECK (priority IN ('low','normal','high','urgent')),
  status        VARCHAR(15) NOT NULL DEFAULT 'reported'
                CHECK (status IN ('reported','assigned','in_progress','resolved','verified','cancelled')),
  assigned_to   INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  due_at        TIMESTAMP NULL,
  started_at    TIMESTAMP NULL,
  resolved_at   TIMESTAMP NULL,
  verified_at   TIMESTAMP NULL,
  resolution    VARCHAR(1000) NULL,
  repair_cost   NUMERIC(12,2) NULL,
  cancelled_at  TIMESTAMP NULL,
  cancel_reason VARCHAR(500) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_asset_maintenance_status_due ON asset_maintenance_requests (status, due_at);
CREATE INDEX idx_asset_maintenance_asset ON asset_maintenance_requests (asset_id, status);
CREATE INDEX idx_asset_maintenance_assignee ON asset_maintenance_requests (assigned_to, status);

CREATE TABLE asset_maintenance_events (
  id          SERIAL PRIMARY KEY,
  request_id  INTEGER NOT NULL REFERENCES asset_maintenance_requests(id) ON DELETE CASCADE ON UPDATE CASCADE,
  event       VARCHAR(15) NOT NULL
              CHECK (event IN ('reported','assigned','reassigned','started','resolved','verified','cancelled')),
  from_status VARCHAR(20) NULL,
  to_status   VARCHAR(20) NOT NULL,
  note        VARCHAR(500) NULL,
  actor_id    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_asset_maintenance_event_request ON asset_maintenance_events (request_id, id);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('assets.view', 'View the asset register', 'عرض سجل الأصول', 'operations'),
  ('assets.manage', 'Register, edit and retire assets', 'تسجيل الأصول وتعديلها وإخراجها من الخدمة', 'operations'),
  ('maintenance.view', 'View maintenance requests', 'عرض طلبات الصيانة', 'operations'),
  ('maintenance.manage', 'Report, assign and complete maintenance', 'تسجيل طلبات الصيانة وإسنادها وإنجازها', 'operations')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('assets.view', 'assets.manage', 'maintenance.view', 'maintenance.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('registrar', 'accountant', 'transport_manager')
  AND p.code IN ('assets.view', 'maintenance.view', 'maintenance.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'student_affairs', 'hr_officer', 'attendance_officer', 'health_officer', 'librarian', 'admissions')
  AND p.code IN ('assets.view', 'maintenance.view')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('assets.view', 'maintenance.view')
ON CONFLICT DO NOTHING;

ALTER TABLE public.assets ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.assets;
CREATE POLICY nizam_app_full_access ON public.assets
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.asset_maintenance_requests ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.asset_maintenance_requests;
CREATE POLICY nizam_app_full_access ON public.asset_maintenance_requests
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.asset_maintenance_events ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.asset_maintenance_events;
CREATE POLICY nizam_app_full_access ON public.asset_maintenance_events
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
