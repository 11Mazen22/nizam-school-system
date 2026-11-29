-- Nizam -- trips and participant consent (PostgreSQL twin of 082).

CREATE TABLE trips (
  id               SERIAL PRIMARY KEY,
  reference        VARCHAR(20) NOT NULL UNIQUE,
  title            VARCHAR(190) NOT NULL,
  destination      VARCHAR(190) NOT NULL,
  purpose          TEXT NULL,
  starts_at        TIMESTAMP NOT NULL,
  ends_at          TIMESTAMP NOT NULL,
  lead_user_id     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  cost_per_student NUMERIC(10,2) NULL,
  status           VARCHAR(10) NOT NULL DEFAULT 'planned'
                     CHECK (status IN ('planned','approved','completed','cancelled')),
  approved_by      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  approved_at      TIMESTAMP NULL,
  completed_at     TIMESTAMP NULL,
  completed_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  cancellation_reason VARCHAR(500) NULL,
  cancelled_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  cancelled_at     TIMESTAMP NULL,
  created_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_trips_status ON trips (status, starts_at);
CREATE INDEX idx_trips_lead ON trips (lead_user_id);

CREATE TABLE trip_participants (
  id               SERIAL PRIMARY KEY,
  trip_id          INTEGER NOT NULL REFERENCES trips(id) ON DELETE CASCADE ON UPDATE CASCADE,
  student_id       INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE ON UPDATE CASCADE,
  status           VARCHAR(10) NOT NULL DEFAULT 'invited'
                     CHECK (status IN ('invited','consented','declined','withdrawn')),
  guardian_id      INTEGER NULL REFERENCES guardians(id) ON DELETE SET NULL ON UPDATE CASCADE,
  decided_at       TIMESTAMP NULL,
  decided_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  decision_note    VARCHAR(500) NULL,
  medical_note     VARCHAR(1000) NULL,
  withdrawal_reason VARCHAR(500) NULL,
  created_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (trip_id, student_id)
);

CREATE INDEX idx_trip_participants_status ON trip_participants (trip_id, status);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('trips.view', 'View trips, activities and participant consent', 'عرض الرحلات والأنشطة وموافقات المشاركين', 'trips'),
  ('trips.manage', 'Plan trips and record guardian decisions', 'تخطيط الرحلات وتسجيل قرارات أولياء الأمور', 'trips'),
  ('trips.approve', 'Approve, complete and cancel trips', 'اعتماد الرحلات وإتمامها وإلغاؤها', 'trips')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('trips.view', 'trips.manage', 'trips.approve')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'student_affairs', 'transport_manager', 'registrar', 'health_officer')
  AND p.code IN ('trips.view')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('student_affairs', 'transport_manager')
  AND p.code IN ('trips.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('trips.view')
ON CONFLICT DO NOTHING;

ALTER TABLE public.trips ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.trips;
CREATE POLICY nizam_app_full_access ON public.trips
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.trip_participants ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.trip_participants;
CREATE POLICY nizam_app_full_access ON public.trip_participants
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
