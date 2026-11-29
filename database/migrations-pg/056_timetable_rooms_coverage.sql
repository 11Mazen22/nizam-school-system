-- Nizam -- rooms, room booking and timetable coverage
-- (PostgreSQL twin of migration 056).
--
-- See database/migrations/056_timetable_rooms_coverage.sql for the full
-- reasoning. The grid already guarantees that neither a class nor a teacher can
-- be in two places at once. It could not say WHERE a lesson happens, or whether
-- the room is big enough, because the school had no room list.
--
-- Additive only: a new table, one nullable column on timetables, one unique key
-- that only constrains rows that actually name a room (Postgres allows any
-- number of NULL keys in a unique index, so unassigned lessons are unaffected).

CREATE TABLE rooms (
  id         INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  code       VARCHAR(30)  NOT NULL,
  name_en    VARCHAR(120) NOT NULL,
  name_ar    VARCHAR(120) NOT NULL,
  capacity   SMALLINT     NULL,
  building   VARCHAR(80)  NULL,
  kind       VARCHAR(10)  NOT NULL DEFAULT 'classroom',
  is_active  SMALLINT     NOT NULL DEFAULT 1,
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_room_kind CHECK (kind IN (
    'classroom', 'lab', 'library', 'gym', 'hall', 'office', 'other'
  )),
  CONSTRAINT chk_room_active CHECK (is_active IN (0, 1)),
  CONSTRAINT chk_room_capacity CHECK (capacity IS NULL OR capacity > 0)
);

COMMENT ON COLUMN rooms.capacity IS 'NULL means no stated limit';

CREATE UNIQUE INDEX uq_rooms_code ON rooms (code);
CREATE INDEX idx_rooms_active ON rooms (is_active);

CREATE TRIGGER trg_rooms_updated_at
  BEFORE UPDATE ON rooms
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

ALTER TABLE timetables
  ADD COLUMN room_id INTEGER NULL REFERENCES rooms(id) ON DELETE SET NULL ON UPDATE CASCADE;

CREATE UNIQUE INDEX uq_timetable_room_slot
  ON timetables (academic_year_id, room_id, day_of_week, period_number);
CREATE INDEX idx_timetable_room ON timetables (room_id);

-- Rooms are part of the timetable module's day-to-day work, so they reuse its
-- permission family rather than introducing a new one the roles screen would
-- have to grant separately.
INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('timetable.rooms', 'Manage rooms', 'إدارة القاعات', 'timetable')
ON CONFLICT (code) DO UPDATE
  SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code = 'timetable.rooms'
ON CONFLICT DO NOTHING;

ALTER TABLE public.rooms ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.rooms;
CREATE POLICY nizam_app_full_access ON public.rooms FOR ALL TO nizam_app USING (true) WITH CHECK (true);
