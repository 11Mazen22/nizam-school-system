-- Staff role: bring an installation whose `staff` row was created by the seed
-- up to the grants the module migrations intended.
--
-- Migrations 047-089 granted `*.view` (and a few manage) rights to the legacy
-- `staff` role with INSERT ... SELECT ... WHERE r.code = 'staff'. On an
-- installation where the seed created that row *after* those migrations had
-- already run, the SELECT matched no row and the grants were skipped silently,
-- so the same school saw fewer screens than the documented role. This
-- migration re-applies that documented set idempotently; it never rewrites a
-- role's other grants and never removes anything.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p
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
  );
