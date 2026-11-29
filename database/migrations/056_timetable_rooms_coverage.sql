-- Nizam School Management System
-- Migration 056: rooms, room booking and timetable coverage.
--
-- The grid already guarantees that neither a class nor a teacher can be in two
-- places at once. It could not say WHERE a lesson happens, or whether the room
-- is big enough, because the school had no room list. This adds one.
--
-- Additive only: a new table, one nullable column on timetables, one unique key
-- that only constrains rows that actually name a room (MySQL allows any number
-- of NULLs in a UNIQUE key, so unassigned lessons are unaffected).
--
-- Coverage (declared weekly periods vs cells actually on the grid) needs no new
-- table: teacher_assignments.weekly_periods is already the school's declared
-- load, and TimetableCoverageService compares it with the grid.

CREATE TABLE rooms (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code       VARCHAR(30)  NOT NULL,
  name_en    VARCHAR(120) NOT NULL,
  name_ar    VARCHAR(120) NOT NULL,
  capacity   SMALLINT UNSIGNED NULL COMMENT 'NULL means no stated limit',
  building   VARCHAR(80)  NULL,
  kind       ENUM('classroom','lab','library','gym','hall','office','other') NOT NULL DEFAULT 'classroom',
  is_active  TINYINT(1)   NOT NULL DEFAULT 1,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rooms_code (code),
  KEY idx_rooms_active (is_active)
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE timetables
  ADD COLUMN room_id INT UNSIGNED NULL AFTER teacher_id,
  ADD UNIQUE KEY uq_timetable_room_slot (academic_year_id, room_id, day_of_week, period_number),
  ADD KEY idx_timetable_room (room_id),
  ADD CONSTRAINT fk_timetable_room
    FOREIGN KEY (room_id) REFERENCES rooms(id)
    ON DELETE SET NULL ON UPDATE CASCADE;

-- Rooms are part of the timetable module's day-to-day work, so they reuse its
-- permission pair rather than introducing a new family the roles screen would
-- have to grant separately.
INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('timetable.rooms', 'Manage rooms', 'إدارة القاعات', 'timetable');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code = 'timetable.rooms';
