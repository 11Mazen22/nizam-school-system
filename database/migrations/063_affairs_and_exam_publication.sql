-- Nizam School Management System
-- Migration 063: two permissions for two actions that are not the same as
-- "can view welfare" or "can edit an exam".
--
-- 1. affairs.view -- the Student Affairs workspace aggregates school-wide
--    conduct, attendance bands, support plans and homework completion. That is
--    an office view, not a classroom view: `welfare.view` is held by every
--    teacher so they can record an incident, and reusing it would have put the
--    whole school's welfare picture in front of every teacher. The office,
--    principal, director and owner get the workspace; teaching roles keep the
--    records they already had.
--
-- 2. exams.publish -- withdrawing or publishing an exam's results changes what
--    every learner and guardian sees. `exams.manage` is held by teachers in the
--    shipped role template, which is right for entering marks in their own
--    subjects and wrong for a school-wide publication switch. Publication is
--    granted to the administration only.
--
-- Additive only; no existing grant is removed.

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('affairs.view', 'View the Student Affairs workspace', 'عرض مساحة شؤون الطلاب', 'welfare'),
  ('exams.publish', 'Publish or withdraw exam results', 'نشر نتائج الامتحانات أو سحبها', 'exams');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner')
  AND p.code IN ('affairs.view', 'exams.publish');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('principal', 'director', 'student_affairs')
  AND p.code = 'affairs.view';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('principal', 'registrar')
  AND p.code = 'exams.publish';
