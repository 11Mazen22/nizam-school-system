-- PostgreSQL twin of 114_staff_role_grants.sql.
--
-- Re-applies the grants the module migrations intended for the legacy `staff`
-- role when that row was created by the seed after those migrations ran.
-- Idempotent: existing grants are left untouched and nothing is removed.
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON TRUE
WHERE r.code = 'staff'
  AND p.code IN (
    'academic_years.view', 'activity_log.view', 'announcements.view',
    'assets.view', 'assignments.view', 'attendance.manage', 'attendance.view',
    'calendar.view', 'classes.view', 'collaboration.post', 'collaboration.view',
    'committees.view', 'emergency.view', 'exams.view',
    'executive.delegations.view', 'executive.view', 'facilities.view',
    'front_office.view', 'gate.manage', 'gate.view', 'grades.view',
    'homework.view', 'improvement.view', 'maintenance.view', 'projects.view',
    'reports.export', 'reports.view', 'rubrics.view', 'safety.view',
    'students.create', 'students.edit', 'students.view', 'subjects.view',
    'teachers.view', 'timetable.view', 'trips.view', 'welfare.view'
  )
ON CONFLICT DO NOTHING;
