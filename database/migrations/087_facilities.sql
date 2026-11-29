-- Nizam School Management System
-- Migration 087: the physical school model (buildings, floors, rooms).
--
-- Rooms already existed with a free-text `building` string, which cannot answer
-- "which rooms are on the second floor of the main building", cannot prevent a
-- floor from being moved between buildings, and cannot tell a timetable report
-- which site a lesson is on. This migration adds the two missing levels above a
-- room and links the existing rooms to them.
--
--   1. `buildings` -- one row per physical building on the school site.
--   2. `floors`    -- one row per floor, owned by exactly one building.
--   3. `rooms`     -- gains nullable `building_id` / `floor_id`.
--
-- Existing free-text building names are NOT discarded and NOT invented into
-- anything else: every distinct name the school already typed becomes a
-- building row with that same name in both languages, and its rooms are linked
-- to it. A room with no typed building stays unassigned until the school says
-- where it is.
--
-- Nothing is pre-filled: the school enters its own buildings and floors.
--
-- Permissions: facilities.view, facilities.manage.

CREATE TABLE IF NOT EXISTS buildings (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code       VARCHAR(30)  NOT NULL,
  name_en    VARCHAR(120) NOT NULL,
  name_ar    VARCHAR(120) NOT NULL,
  address    VARCHAR(255) NULL,
  is_active  TINYINT(1)   NOT NULL DEFAULT 1,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_buildings_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS floors (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  building_id INT UNSIGNED NOT NULL,
  code        VARCHAR(30)  NOT NULL,
  name_en     VARCHAR(120) NOT NULL,
  name_ar     VARCHAR(120) NOT NULL,
  floor_level SMALLINT     NOT NULL DEFAULT 0,
  is_active   TINYINT(1)   NOT NULL DEFAULT 1,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_floors_building_code (building_id, code),
  KEY idx_floors_building (building_id, floor_level),
  CONSTRAINT fk_floors_building FOREIGN KEY (building_id) REFERENCES buildings(id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Preserve the names the school already typed. One row per distinct name.
INSERT IGNORE INTO buildings (code, name_en, name_ar)
SELECT CONCAT('legacy-', SUBSTRING(MD5(building), 1, 8)), building, building
FROM rooms
WHERE building IS NOT NULL AND building <> ''
GROUP BY building;

ALTER TABLE rooms
  ADD COLUMN building_id INT UNSIGNED NULL AFTER building,
  ADD COLUMN floor_id INT UNSIGNED NULL AFTER building_id,
  ADD KEY idx_rooms_building (building_id),
  ADD KEY idx_rooms_floor (floor_id),
  ADD CONSTRAINT fk_rooms_building FOREIGN KEY (building_id) REFERENCES buildings(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT fk_rooms_floor FOREIGN KEY (floor_id) REFERENCES floors(id)
    ON DELETE SET NULL ON UPDATE CASCADE;

UPDATE rooms r
JOIN buildings b ON b.name_en = r.building
SET r.building_id = b.id
WHERE r.building IS NOT NULL AND r.building <> '' AND r.building_id IS NULL;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('facilities.view', 'View buildings, floors and room locations', 'عرض المباني والأدوار ومواقع القاعات', 'facilities'),
  ('facilities.manage', 'Manage buildings, floors and room locations', 'إدارة المباني والأدوار ومواقع القاعات', 'facilities');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('facilities.view', 'facilities.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'registrar', 'transport_manager', 'student_affairs', 'librarian')
  AND p.code = 'facilities.view';
