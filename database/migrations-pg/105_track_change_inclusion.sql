-- Nizam -- track changes and inclusion categories, PostgreSQL twin of 105.
ALTER TABLE students
  ADD COLUMN inclusion_category VARCHAR(10) NOT NULL DEFAULT 'none'
    CHECK (inclusion_category IN ('none', 'blind', 'other'));

CREATE INDEX idx_student_inclusion ON students (inclusion_category);

CREATE TABLE student_track_changes (
  id                    SERIAL PRIMARY KEY,
  student_id            INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
  academic_year_id      INTEGER NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE,
  from_class_id         INTEGER NOT NULL REFERENCES classes(id) ON DELETE RESTRICT,
  to_class_id           INTEGER NOT NULL REFERENCES classes(id) ON DELETE RESTRICT,
  from_pathway_code     VARCHAR(40) NOT NULL,
  to_pathway_code       VARCHAR(40) NOT NULL,
  prerequisite_subjects VARCHAR(255) NOT NULL,
  prerequisite_evidence VARCHAR(255) NOT NULL,
  reason                VARCHAR(255) NOT NULL,
  changed_on            DATE NOT NULL,
  changed_by            INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  created_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_track_change_student ON student_track_changes (student_id, changed_on);

ALTER TABLE public.student_track_changes ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.student_track_changes;
CREATE POLICY nizam_app_full_access ON public.student_track_changes
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
