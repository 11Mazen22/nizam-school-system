-- Nizam School Management System
-- Migration 068: link a classroom rubric observation to the curriculum lesson.
--
-- Migration 067 made an assessment say which planned lesson it measures. An
-- observation is the other half of the same question: "was this lesson seen,
-- and against what criteria?". Without the link, curriculum coverage counted
-- only written assessments and a lesson taught and observed looked unassessed.
--
-- Nullable and SET NULL on delete, for the same reason as 067: an observation
-- is a dated record of what a teacher saw and must outlive plan edits.
--
-- Additive only.

ALTER TABLE rubric_observations
  ADD COLUMN curriculum_lesson_id INT UNSIGNED NULL AFTER subject_id,
  ADD KEY idx_rubric_obs_curriculum_lesson (curriculum_lesson_id),
  ADD CONSTRAINT fk_rubric_obs_curriculum_lesson
    FOREIGN KEY (curriculum_lesson_id) REFERENCES curriculum_lessons(id)
    ON DELETE SET NULL ON UPDATE CASCADE;
