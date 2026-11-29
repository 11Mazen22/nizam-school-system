-- Nizam -- the physical school model (PostgreSQL twin of 087).
--
-- See database/migrations/087_facilities.sql for the full reasoning. Additive:
-- two new levels above a room, two nullable links on rooms, and no invented
-- data. Existing free-text building names become building rows unchanged.

CREATE TABLE buildings (
  id         SERIAL PRIMARY KEY,
  code       VARCHAR(30)  NOT NULL UNIQUE,
  name_en    VARCHAR(120) NOT NULL,
  name_ar    VARCHAR(120) NOT NULL,
  address    VARCHAR(255) NULL,
  is_active  SMALLINT     NOT NULL DEFAULT 1,
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_building_active CHECK (is_active IN (0, 1))
);

CREATE TABLE floors (
  id          SERIAL PRIMARY KEY,
  building_id INTEGER      NOT NULL REFERENCES buildings(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  code        VARCHAR(30)  NOT NULL,
  name_en     VARCHAR(120) NOT NULL,
  name_ar     VARCHAR(120) NOT NULL,
  floor_level SMALLINT     NOT NULL DEFAULT 0,
  is_active   SMALLINT     NOT NULL DEFAULT 1,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_floors_building_code UNIQUE (building_id, code),
  CONSTRAINT chk_floor_active CHECK (is_active IN (0, 1))
);

CREATE INDEX idx_floors_building ON floors (building_id, floor_level);

INSERT INTO buildings (code, name_en, name_ar)
SELECT DISTINCT CONCAT('legacy-', SUBSTRING(MD5(building), 1, 8)), building, building
FROM rooms
WHERE building IS NOT NULL AND building <> ''
ON CONFLICT (code) DO NOTHING;

ALTER TABLE rooms
  ADD COLUMN building_id INTEGER NULL REFERENCES buildings(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD COLUMN floor_id INTEGER NULL REFERENCES floors(id) ON DELETE SET NULL ON UPDATE CASCADE;

CREATE INDEX idx_rooms_building ON rooms (building_id);
CREATE INDEX idx_rooms_floor ON rooms (floor_id);

UPDATE rooms r
SET building_id = b.id
FROM buildings b
WHERE b.name_en = r.building
  AND r.building IS NOT NULL AND r.building <> ''
  AND r.building_id IS NULL;

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('facilities.view', 'View buildings, floors and room locations', 'عرض المباني والأدوار ومواقع القاعات', 'facilities'),
  ('facilities.manage', 'Manage buildings, floors and room locations', 'إدارة المباني والأدوار ومواقع القاعات', 'facilities')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('facilities.view', 'facilities.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'registrar', 'transport_manager', 'student_affairs', 'librarian')
  AND p.code = 'facilities.view'
ON CONFLICT DO NOTHING;

ALTER TABLE public.buildings ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.buildings;
CREATE POLICY nizam_app_full_access ON public.buildings
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.floors ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.floors;
CREATE POLICY nizam_app_full_access ON public.floors
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
