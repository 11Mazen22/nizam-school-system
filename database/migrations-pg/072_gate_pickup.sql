-- Nizam -- gate operations: authorized pickup, confidential restrictions and
-- departure records (PostgreSQL twin of migration 072).

CREATE TABLE pickup_authorizations (
  id             SERIAL PRIMARY KEY,
  student_id     INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE ON UPDATE CASCADE,
  guardian_id    INTEGER NULL REFERENCES guardians(id) ON DELETE SET NULL ON UPDATE CASCADE,
  person_name    VARCHAR(150) NOT NULL,
  relationship   VARCHAR(60) NOT NULL,
  id_document    VARCHAR(60) NULL,
  phone          VARCHAR(40) NULL,
  effective_from DATE NOT NULL,
  effective_to   DATE NULL,
  is_active      SMALLINT NOT NULL DEFAULT 1,
  revoked_at     TIMESTAMP NULL,
  revoked_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  revoke_reason  VARCHAR(500) NULL,
  created_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_pickup_auth_student ON pickup_authorizations (student_id, is_active);
CREATE INDEX idx_pickup_auth_document ON pickup_authorizations (student_id, id_document);

CREATE TABLE student_pickup_flags (
  id               SERIAL PRIMARY KEY,
  student_id       INTEGER NOT NULL UNIQUE REFERENCES students(id) ON DELETE CASCADE ON UPDATE CASCADE,
  is_restricted    SMALLINT NOT NULL DEFAULT 0,
  confidential_note VARCHAR(1000) NULL,
  effective_from   DATE NULL,
  effective_to     DATE NULL,
  updated_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE student_departures (
  id                     SERIAL PRIMARY KEY,
  student_id             INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE ON UPDATE CASCADE,
  academic_year_id       INTEGER NULL REFERENCES academic_years(id) ON DELETE SET NULL ON UPDATE CASCADE,
  attendance_record_id   INTEGER NULL REFERENCES attendance_records(id) ON DELETE SET NULL ON UPDATE CASCADE,
  departed_at            TIMESTAMP NOT NULL,
  released_to_name       VARCHAR(150) NOT NULL,
  relationship           VARCHAR(60) NULL,
  id_document            VARCHAR(60) NULL,
  pickup_authorization_id INTEGER NULL REFERENCES pickup_authorizations(id) ON DELETE SET NULL ON UPDATE CASCADE,
  basis                  VARCHAR(15) NOT NULL DEFAULT 'authorization' CHECK (basis IN ('authorization','guardian','exceptional')),
  reason                 VARCHAR(500) NULL,
  gate_staff_id          INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  notes                  VARCHAR(500) NULL,
  created_at             TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_departure_student ON student_departures (student_id, departed_at);
CREATE INDEX idx_departure_day ON student_departures (departed_at);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('gate.view', 'View the gate board and pickup authorizations', 'عرض لوحة البوابة وتفويضات الاستلام', 'operations'),
  ('gate.manage', 'Release learners and record departures', 'تسليم الطلاب وتسجيل المغادرة', 'operations'),
  ('pickup.manage', 'Manage pickup authorizations and restrictions', 'إدارة تفويضات الاستلام والقيود', 'operations')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner')
  AND p.code IN ('gate.view', 'gate.manage', 'pickup.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('principal', 'director', 'student_affairs', 'registrar')
  AND p.code IN ('gate.view', 'gate.manage', 'pickup.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'attendance_officer', 'teacher', 'class_teacher', 'health_officer', 'transport_manager', 'admissions')
  AND p.code IN ('gate.view', 'gate.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code = 'gate.view'
ON CONFLICT DO NOTHING;

ALTER TABLE public.pickup_authorizations ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.pickup_authorizations;
CREATE POLICY nizam_app_full_access ON public.pickup_authorizations
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.student_pickup_flags ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.student_pickup_flags;
CREATE POLICY nizam_app_full_access ON public.student_pickup_flags
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.student_departures ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.student_departures;
CREATE POLICY nizam_app_full_access ON public.student_departures
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
