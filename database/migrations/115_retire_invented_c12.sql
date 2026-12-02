-- Retire the invented third-secondary section C12.
--
-- The school's reviewed 2026/2027 structure has eleven third-secondary
-- sections (C01..C11). An earlier official-data package invented a twelfth
-- section and placed sixteen learners in it. The reviewed audit marks those
-- learners as awaiting a school-confirmed section, so the invented class is
-- retired and they stay enrolled in the grade with no class.
--
-- Idempotent: an installation without a C12 row is untouched.

UPDATE student_enrollments
   SET class_id = NULL
 WHERE status = 'active'
   AND class_id IN (SELECT id FROM classes WHERE name = 'C12');

DELETE FROM classes WHERE name = 'C12';
