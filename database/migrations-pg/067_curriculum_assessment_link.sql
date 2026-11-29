-- Nizam -- link a recorded assessment to the curriculum lesson it assesses
-- (PostgreSQL twin of migration 067; see the MySQL file for the reasoning).
--
-- Nullable and SET NULL on delete: the assessment is a historical fact and
-- survives a curriculum reorganisation. NULL means "not aligned".

ALTER TABLE assessments
  ADD COLUMN curriculum_lesson_id INTEGER NULL
    REFERENCES curriculum_lessons(id) ON DELETE SET NULL ON UPDATE CASCADE;

CREATE INDEX idx_assessment_curriculum_lesson ON assessments (curriculum_lesson_id);
