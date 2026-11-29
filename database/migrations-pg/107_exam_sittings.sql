-- Nizam -- examination sittings, PostgreSQL twin of 107 (REQ-5.11).
CREATE TABLE exam_sittings (
  id               SERIAL PRIMARY KEY,
  exam_id          INTEGER NOT NULL REFERENCES exams(id) ON DELETE CASCADE,
  academic_year_id INTEGER NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE,
  subject_id       INTEGER NULL REFERENCES subjects(id) ON DELETE SET NULL,
  class_id         INTEGER NULL REFERENCES classes(id) ON DELETE SET NULL,
  sitting_type     VARCHAR(20) NOT NULL DEFAULT 'regular'
    CHECK (sitting_type IN ('regular', 'replacement', 'exceptional')),
  scheduled_date   DATE NOT NULL,
  start_time       TIME NOT NULL,
  end_time         TIME NOT NULL,
  room_id          INTEGER NULL REFERENCES rooms(id) ON DELETE SET NULL,
  capacity         SMALLINT NULL,
  status           VARCHAR(20) NOT NULL DEFAULT 'planned'
    CHECK (status IN ('planned', 'open', 'completed', 'cancelled')),
  notes            VARCHAR(500) NULL,
  notified_at      TIMESTAMP NULL,
  created_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_exam_sittings_slot ON exam_sittings (academic_year_id, scheduled_date, start_time, end_time);
CREATE INDEX idx_exam_sittings_exam ON exam_sittings (exam_id, status);
CREATE INDEX idx_exam_sittings_room ON exam_sittings (room_id, scheduled_date);

CREATE TABLE exam_sitting_candidates (
  id                      SERIAL PRIMARY KEY,
  sitting_id              INTEGER NOT NULL REFERENCES exam_sittings(id) ON DELETE CASCADE,
  student_id              INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
  attempt_number          SMALLINT NULL,
  status                  VARCHAR(20) NOT NULL DEFAULT 'invited'
    CHECK (status IN ('invited', 'confirmed', 'attended', 'absent', 'cancelled')),
  authorization_reference VARCHAR(160) NULL,
  notes                   VARCHAR(500) NULL,
  created_by              INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  created_at              TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at              TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (sitting_id, student_id)
);

CREATE INDEX idx_exam_sitting_candidates_student ON exam_sitting_candidates (student_id);

CREATE TABLE exam_sitting_invigilators (
  id          SERIAL PRIMARY KEY,
  sitting_id  INTEGER NOT NULL REFERENCES exam_sittings(id) ON DELETE CASCADE,
  user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  role        VARCHAR(20) NOT NULL DEFAULT 'assistant'
    CHECK (role IN ('lead', 'assistant')),
  assigned_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  removed_at  TIMESTAMP NULL,
  removed_by  INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  UNIQUE (sitting_id, user_id)
);

CREATE INDEX idx_exam_sitting_invigilators_user ON exam_sitting_invigilators (user_id, removed_at);

ALTER TABLE public.exam_sittings ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.exam_sittings;
CREATE POLICY nizam_app_full_access ON public.exam_sittings
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.exam_sitting_candidates ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.exam_sitting_candidates;
CREATE POLICY nizam_app_full_access ON public.exam_sitting_candidates
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.exam_sitting_invigilators ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.exam_sitting_invigilators;
CREATE POLICY nizam_app_full_access ON public.exam_sitting_invigilators
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
