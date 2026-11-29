-- Nizam -- dedicated health-record permissions (REQ-8.4 / REQ-F.1).
--
-- Health is not discipline. Reading a child's medical record must not ride on
-- `welfare.view`, which every teacher holds for behaviour and support plans.
-- These two codes separate the medical record from the welfare area so the
-- read gate can be narrow and the write gate narrower still.
--
-- Grants (least privilege):
--   admin, owner            : view + manage
--   health_officer          : view + manage
--   student_affairs         : view + manage
--   principal, director     : view
--   auditor                 : view (read-only compliance)
--   teacher, class_teacher,
--   attendance_officer,
--   everyone else           : none

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('health.view',   'View Student Health Records',   'عرض السجلات الصحية للطلاب',   'welfare'),
  ('health.manage', 'Manage Student Health Records', 'إدارة السجلات الصحية للطلاب', 'welfare');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code IN ('health.view', 'health.manage')
WHERE r.code IN ('admin', 'owner', 'health_officer', 'student_affairs');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code = 'health.view'
WHERE r.code IN ('principal', 'director', 'auditor');
