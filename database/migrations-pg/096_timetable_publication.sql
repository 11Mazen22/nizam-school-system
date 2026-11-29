-- Nizam (PostgreSQL) -- timetable publication, twin of 096.
-- See database/migrations/096_timetable_publication.sql.

CREATE TABLE timetable_publications (
  id               INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  academic_year_id INTEGER NOT NULL UNIQUE REFERENCES academic_years(id) ON DELETE CASCADE,
  version          INTEGER NOT NULL DEFAULT 0,
  slot_count       INTEGER NOT NULL DEFAULT 0,
  snapshot_hash    CHAR(64) NOT NULL,
  published_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  published_at     TIMESTAMP NULL,
  withdrawn_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  withdrawn_at     TIMESTAMP NULL,
  note             VARCHAR(255) NULL,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE timetable_publication_events (
  id               INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  academic_year_id INTEGER NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE,
  action           VARCHAR(20) NOT NULL CHECK (action IN ('published','withdrawn')),
  version          INTEGER NOT NULL,
  slot_count       INTEGER NOT NULL,
  snapshot_hash    CHAR(64) NOT NULL,
  actor_user_id    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  note             VARCHAR(255) NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_timetable_event_year ON timetable_publication_events (academic_year_id, id);

ALTER TABLE public.timetable_publications ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.timetable_publications;
CREATE POLICY nizam_app_full_access ON public.timetable_publications FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.timetable_publication_events ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.timetable_publication_events;
CREATE POLICY nizam_app_full_access ON public.timetable_publication_events FOR ALL TO nizam_app USING (true) WITH CHECK (true);

