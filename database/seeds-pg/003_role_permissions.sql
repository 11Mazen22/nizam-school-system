-- Nizam School Management System -- Seed: role_permissions
-- Grants exactly as tabulated in §J (Permission catalog) and clarified by §S-12
-- (Undo Promotion rides on students.promote; Reassign Class rides on students.edit --
-- no new permission codes needed for either). Looked up by CODE, never by assumed
-- auto-increment id. ON CONFLICT DO NOTHING: the composite PK has nothing
-- else to update on a re-run, so "ignore the duplicate" is the correct
-- idempotency mechanism here.

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM (
  -- Administrator: every permission in the catalog.
  SELECT 'admin' AS role_code, 'students.view' AS perm_code UNION ALL
  SELECT 'admin', 'students.create' UNION ALL
  SELECT 'admin', 'students.edit' UNION ALL
  SELECT 'admin', 'students.archive' UNION ALL
  SELECT 'admin', 'students.restore' UNION ALL
  SELECT 'admin', 'students.promote' UNION ALL
  SELECT 'admin', 'teachers.view' UNION ALL
  SELECT 'admin', 'teachers.create' UNION ALL
  SELECT 'admin', 'teachers.edit' UNION ALL
  SELECT 'admin', 'teachers.archive' UNION ALL
  SELECT 'admin', 'subjects.view' UNION ALL
  SELECT 'admin', 'subjects.manage' UNION ALL
  SELECT 'admin', 'classes.view' UNION ALL
  SELECT 'admin', 'classes.manage' UNION ALL
  SELECT 'admin', 'grades.view' UNION ALL
  SELECT 'admin', 'grades.manage' UNION ALL
  SELECT 'admin', 'assignments.view' UNION ALL
  SELECT 'admin', 'assignments.manage' UNION ALL
  SELECT 'admin', 'academic_years.view' UNION ALL
  SELECT 'admin', 'academic_years.manage' UNION ALL
  SELECT 'admin', 'academic_years.close' UNION ALL
  SELECT 'admin', 'reports.view' UNION ALL
  SELECT 'admin', 'reports.export' UNION ALL
  SELECT 'admin', 'backups.run' UNION ALL
  SELECT 'admin', 'backups.restore' UNION ALL
  SELECT 'admin', 'settings.manage' UNION ALL
  SELECT 'admin', 'users.manage' UNION ALL
  SELECT 'admin', 'activity_log.view' UNION ALL
  -- New modules
  SELECT 'admin', 'attendance.view' UNION ALL
  SELECT 'admin', 'attendance.manage' UNION ALL
  SELECT 'admin', 'exams.view' UNION ALL
  SELECT 'admin', 'exams.manage' UNION ALL
  SELECT 'admin', 'welfare.view' UNION ALL
  SELECT 'admin', 'welfare.manage' UNION ALL
  SELECT 'admin', 'timetable.view' UNION ALL
  SELECT 'admin', 'timetable.manage' UNION ALL
  -- Staff: the twelve view/create/edit-level permissions §J grants them.
  SELECT 'staff', 'students.view' UNION ALL
  SELECT 'staff', 'students.create' UNION ALL
  SELECT 'staff', 'students.edit' UNION ALL
  SELECT 'staff', 'teachers.view' UNION ALL
  SELECT 'staff', 'subjects.view' UNION ALL
  SELECT 'staff', 'classes.view' UNION ALL
  SELECT 'staff', 'grades.view' UNION ALL
  SELECT 'staff', 'assignments.view' UNION ALL
  SELECT 'staff', 'academic_years.view' UNION ALL
  SELECT 'staff', 'reports.view' UNION ALL
  SELECT 'staff', 'reports.export' UNION ALL
  SELECT 'staff', 'activity_log.view' UNION ALL
  -- Staff can view and manage attendance and welfare, view exams and timetable
  SELECT 'staff', 'attendance.view' UNION ALL
  SELECT 'staff', 'attendance.manage' UNION ALL
  SELECT 'staff', 'exams.view' UNION ALL
  SELECT 'staff', 'welfare.view' UNION ALL
  SELECT 'staff', 'timetable.view'
) AS mapping
JOIN roles r ON r.code = mapping.role_code
JOIN permissions p ON p.code = mapping.perm_code
ON CONFLICT (role_id, permission_id) DO NOTHING;

-- Administrator: every permission in the live catalogue, including modules
-- added after the hand-written base list above. On a fresh install the admin
-- role is created by seed 001, after all migrations, so migration 025 cannot
-- grant it anything; this post-permission seed is the load-bearing half of
-- the fix (same contract as the MySQL twin).
--
-- reflections.write is excluded for the same reason as the MySQL twin: it is
-- the learner's own voice and no adult role may author a learner reflection.
-- Migration 113 removes a grant that an earlier install already holds.
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
CROSS JOIN permissions p
WHERE r.code = 'admin'
  AND p.code <> 'reflections.write'
  AND p.code NOT LIKE 'platform.%'
ON CONFLICT (role_id, permission_id) DO NOTHING;
