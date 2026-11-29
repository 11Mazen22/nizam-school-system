-- Nizam School Management System
-- Migration 067: link a recorded assessment to the curriculum lesson it assesses.
--
-- Until now the chain stopped at the unit of work: a plan said what would be
-- taught, records said what was taught, and assessments were recorded against
-- class + subject only. That left the school unable to answer the question the
-- curriculum exists for -- "was what we planned actually assessed?".
--
-- The link is nullable and SET NULL on delete: an assessment is a real record
-- of a real day and must survive a curriculum plan being reorganised or
-- archived. NULL means "not aligned to a lesson", which is an honest state and
-- the number the curriculum screen reports.
--
-- Additive only. No existing assessment is modified.

ALTER TABLE assessments
  ADD COLUMN curriculum_lesson_id INT UNSIGNED NULL AFTER subject_id,
  ADD KEY idx_assessment_curriculum_lesson (curriculum_lesson_id),
  ADD CONSTRAINT fk_assessment_curriculum_lesson
    FOREIGN KEY (curriculum_lesson_id) REFERENCES curriculum_lessons(id)
    ON DELETE SET NULL ON UPDATE CASCADE;
