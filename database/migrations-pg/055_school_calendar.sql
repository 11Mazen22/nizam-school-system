-- Nizam -- unified school calendar (PostgreSQL twin of migration 055).
--
-- See database/migrations/055_school_calendar.sql for the full reasoning. The
-- calendar is an AGGREGATE VIEW, not a second copy: term boundaries come from
-- academic_terms, assessment dates from assessments, deadlines from homework,
-- milestones from projects, tasks and meetings from the Executive Office, and
-- review dates from support plans. None of that is duplicated here.
--
-- This table exists only for the dates that have no home in another module: a
-- declared holiday, a school closure, a parents' evening, an exam-week note.

CREATE TABLE calendar_events (
  id               INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  academic_year_id INTEGER      NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE CASCADE,
  title_en         VARCHAR(180) NOT NULL,
  title_ar         VARCHAR(180) NOT NULL,
  description_en   TEXT         NULL,
  description_ar   TEXT         NULL,
  event_type       VARCHAR(10)  NOT NULL DEFAULT 'event',
  starts_on        DATE         NOT NULL,
  ends_on          DATE         NULL,
  all_day          SMALLINT     NOT NULL DEFAULT 1,
  audience         VARCHAR(10)  NOT NULL DEFAULT 'all',
  class_id         INTEGER      NULL REFERENCES classes(id) ON DELETE SET NULL ON UPDATE CASCADE,
  grade_id         INTEGER      NULL REFERENCES grades(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_by       INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_calendar_event_type
    CHECK (event_type IN ('holiday', 'closure', 'event', 'meeting', 'deadline', 'note')),
  CONSTRAINT chk_calendar_audience CHECK (audience IN ('all', 'staff', 'students', 'families')),
  CONSTRAINT chk_calendar_all_day CHECK (all_day IN (0, 1)),
  CONSTRAINT chk_calendar_dates CHECK (ends_on IS NULL OR ends_on >= starts_on)
);

COMMENT ON COLUMN calendar_events.ends_on IS 'NULL means a single-day entry';
COMMENT ON COLUMN calendar_events.class_id IS 'optional: a class-specific event';

CREATE INDEX idx_calendar_year_range ON calendar_events (academic_year_id, starts_on, ends_on);
CREATE INDEX idx_calendar_type ON calendar_events (event_type);

CREATE TRIGGER trg_calendar_events_updated_at
  BEFORE UPDATE ON calendar_events
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

-- One calendar, one switch: the dates themselves live in the modules that own
-- them, so this is an academic permission rather than a new family.
INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('calendar.view', 'View the school calendar', 'عرض تقويم المدرسة', 'calendar'),
  ('calendar.manage', 'Add calendar events', 'إضافة فعاليات التقويم', 'calendar')
ON CONFLICT (code) DO UPDATE
  SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('calendar.view', 'calendar.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('teacher', 'class_teacher', 'supervisor', 'staff', 'student_affairs', 'auditor')
  AND p.code = 'calendar.view'
ON CONFLICT DO NOTHING;

ALTER TABLE public.calendar_events ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.calendar_events;
CREATE POLICY nizam_app_full_access ON public.calendar_events FOR ALL TO nizam_app USING (true) WITH CHECK (true);
