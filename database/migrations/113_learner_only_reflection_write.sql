-- Nizam School Management System
-- Migration 113: learner-only reflection write
--
-- `reflections.write` is the learner's own page: the learner writes a
-- reflection, staff read the ones they share. The administrator's self-
-- maintaining grant (seed 003, and migration 021 on an upgraded install)
-- handed it to the administrator as well, so an adult account could author a
-- learner's private reflection.
--
-- Revoking it keeps the design the access matrix states: exactly one role,
-- `student`, writes reflections. Reading is unaffected -- reflections.view
-- stays with the staff roles that review them.
--
-- Idempotent: a database that never held the grant is left unchanged.

DELETE rp
FROM role_permissions rp
JOIN permissions p ON p.id = rp.permission_id
JOIN roles r ON r.id = rp.role_id
WHERE p.code = 'reflections.write' AND r.code <> 'student';
