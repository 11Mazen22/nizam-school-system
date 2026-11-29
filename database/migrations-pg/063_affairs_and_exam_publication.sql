-- Nizam School Management System (PostgreSQL)
-- Migration 063: least-privilege permissions for the Student Affairs workspace
-- and for publishing exam results. Same intent and same grantees as the MySQL
-- migration; see that file for why the two actions are separate permissions.

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('affairs.view', 'View the Student Affairs workspace', 'عرض مساحة شؤون الطلاب', 'welfare'),
  ('exams.publish', 'Publish or withdraw exam results', 'نشر نتائج الامتحانات أو سحبها', 'exams')
ON CONFLICT (code) DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner')
  AND p.code IN ('affairs.view', 'exams.publish')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('principal', 'director', 'student_affairs')
  AND p.code = 'affairs.view'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('principal', 'registrar')
  AND p.code = 'exams.publish'
ON CONFLICT DO NOTHING;
