-- Nizam -- front office intake with an SLA, and the visitor log
-- (PostgreSQL twin of migration 071; see the MySQL file for the reasoning).

CREATE TABLE front_office_requests (
  id               SERIAL PRIMARY KEY,
  reference        VARCHAR(30) NOT NULL UNIQUE,
  channel          VARCHAR(10) NOT NULL DEFAULT 'counter' CHECK (channel IN ('counter','phone','email','portal','letter')),
  category         VARCHAR(15) NOT NULL DEFAULT 'general' CHECK (category IN ('general','complaint','academic','finance','transport','health','facilities','conduct','suggestion')),
  subject          VARCHAR(200) NOT NULL,
  body             TEXT NULL,
  requester_name   VARCHAR(150) NOT NULL,
  requester_phone  VARCHAR(40) NULL,
  requester_email  VARCHAR(190) NULL,
  student_id       INTEGER NULL REFERENCES students(id) ON DELETE SET NULL ON UPDATE CASCADE,
  priority         VARCHAR(10) NOT NULL DEFAULT 'normal' CHECK (priority IN ('low','normal','high','urgent')),
  status           VARCHAR(15) NOT NULL DEFAULT 'new' CHECK (status IN ('new','assigned','in_progress','resolved','closed')),
  assigned_to      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  due_at           TIMESTAMP NULL,
  resolved_at      TIMESTAMP NULL,
  resolved_by      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  resolution_note  VARCHAR(1000) NULL,
  closed_at        TIMESTAMP NULL,
  closed_by        INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_front_office_status_due ON front_office_requests (status, due_at);
CREATE INDEX idx_front_office_assignee ON front_office_requests (assigned_to, status);
CREATE INDEX idx_front_office_student ON front_office_requests (student_id);

CREATE TABLE front_office_request_events (
  id          SERIAL PRIMARY KEY,
  request_id  INTEGER NOT NULL REFERENCES front_office_requests(id) ON DELETE CASCADE ON UPDATE CASCADE,
  event       VARCHAR(15) NOT NULL CHECK (event IN ('submitted','assigned','reassigned','started','resolved','closed')),
  from_status VARCHAR(20) NULL,
  to_status   VARCHAR(20) NOT NULL,
  note        VARCHAR(500) NULL,
  actor_id    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_front_office_event_request ON front_office_request_events (request_id, id);

CREATE TABLE front_office_visitors (
  id              SERIAL PRIMARY KEY,
  full_name       VARCHAR(150) NOT NULL,
  id_document     VARCHAR(60) NULL,
  phone           VARCHAR(40) NULL,
  organization    VARCHAR(150) NULL,
  host_user_id    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  purpose         VARCHAR(200) NOT NULL,
  badge_no        VARCHAR(30) NULL,
  expected_out_at TIMESTAMP NULL,
  checked_in_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  checked_out_at  TIMESTAMP NULL,
  status          VARCHAR(15) NOT NULL DEFAULT 'on_site' CHECK (status IN ('expected','on_site','checked_out','cancelled')),
  notes           VARCHAR(500) NULL,
  created_by      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_front_office_visitor_status ON front_office_visitors (status, checked_in_at);
CREATE INDEX idx_front_office_visitor_host ON front_office_visitors (host_user_id);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('front_office.view', 'View front office requests and the visitor log', 'عرض طلبات مكتب الاستقبال وسجل الزوار', 'operations'),
  ('front_office.manage', 'Record, assign and resolve front office requests', 'تسجيل طلبات مكتب الاستقبال وإسنادها ومعالجتها', 'operations')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner')
  AND p.code IN ('front_office.view', 'front_office.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('principal', 'director', 'registrar', 'student_affairs', 'admissions')
  AND p.code IN ('front_office.view', 'front_office.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'accountant', 'hr_officer', 'attendance_officer', 'health_officer', 'transport_manager', 'librarian')
  AND p.code = 'front_office.view'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code = 'front_office.view'
ON CONFLICT DO NOTHING;

-- Every public table needs both the RLS flag and the runtime policy in the
-- same migration (see 028_complete_app_role_rls.sql for why).
ALTER TABLE public.front_office_requests ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.front_office_requests;
CREATE POLICY nizam_app_full_access ON public.front_office_requests
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.front_office_request_events ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.front_office_request_events;
CREATE POLICY nizam_app_full_access ON public.front_office_request_events
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.front_office_visitors ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.front_office_visitors;
CREATE POLICY nizam_app_full_access ON public.front_office_visitors
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
