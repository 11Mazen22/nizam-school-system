-- Nizam -- the operating calendar (PostgreSQL twin of 102).
--
-- See database/migrations/102_operating_calendar.sql for the reasoning. No
-- operating pattern is seeded; a routine is deactivated, never deleted.

CREATE TABLE operating_weekdays (
  id               SERIAL PRIMARY KEY,
  academic_year_id INTEGER NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE CASCADE,
  weekday          SMALLINT NOT NULL,
  is_operating     BOOLEAN NOT NULL DEFAULT TRUE,
  updated_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  updated_at       TIMESTAMP NOT NULL,
  CONSTRAINT uq_operating_weekday UNIQUE (academic_year_id, weekday),
  CONSTRAINT chk_operating_weekday CHECK (weekday BETWEEN 1 AND 7)
);

CREATE TABLE calendar_routines (
  id               SERIAL PRIMARY KEY,
  academic_year_id INTEGER NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE CASCADE,
  title_en         VARCHAR(180) NOT NULL,
  title_ar         VARCHAR(180) NOT NULL,
  weekday          SMALLINT NOT NULL,
  event_type       VARCHAR(12) NOT NULL DEFAULT 'event',
  audience         VARCHAR(12) NOT NULL DEFAULT 'all',
  notes            TEXT NULL,
  is_active        BOOLEAN NOT NULL DEFAULT TRUE,
  created_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP NOT NULL,
  CONSTRAINT chk_routines_weekday CHECK (weekday BETWEEN 1 AND 7),
  CONSTRAINT chk_routines_event_type CHECK (event_type IN ('holiday', 'closure', 'event', 'meeting', 'deadline', 'note')),
  CONSTRAINT chk_routines_audience CHECK (audience IN ('all', 'staff', 'students', 'families'))
);

CREATE INDEX idx_routines_year ON calendar_routines (academic_year_id, weekday, is_active);

ALTER TABLE public.operating_weekdays ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.operating_weekdays;
CREATE POLICY nizam_app_full_access ON public.operating_weekdays
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.calendar_routines ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.calendar_routines;
CREATE POLICY nizam_app_full_access ON public.calendar_routines
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
