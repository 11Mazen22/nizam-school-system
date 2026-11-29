-- Nizam -- link a classroom rubric observation to the curriculum lesson
-- (PostgreSQL twin of migration 068; see the MySQL file for the reasoning).

ALTER TABLE rubric_observations
  ADD COLUMN curriculum_lesson_id INTEGER NULL
    REFERENCES curriculum_lessons(id) ON DELETE SET NULL ON UPDATE CASCADE;

CREATE INDEX idx_rubric_obs_curriculum_lesson ON rubric_observations (curriculum_lesson_id);
