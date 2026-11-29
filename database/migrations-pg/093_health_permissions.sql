-- Nizam -- health-record permissions (PostgreSQL twin of 093).
-- See database/migrations/093_health_permissions.sql for the reasoning.

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('health.view',   'View Student Health Records',   'عرض السجلات الصحية للطلاب',   'welfare'),
  ('health.manage', 'Manage Student Health Records', 'إدارة السجلات الصحية للطلاب', 'welfare')
ON CONFLICT (code) DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code IN ('health.view', 'health.manage')
WHERE r.code IN ('admin', 'owner', 'health_officer', 'student_affairs')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code = 'health.view'
WHERE r.code IN ('principal', 'director', 'auditor')
ON CONFLICT DO NOTHING;
