-- Nizam -- student reflection records (PostgreSQL twin of 080).

CREATE TABLE student_reflections (
  id               SERIAL PRIMARY KEY,
  student_id       INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE ON UPDATE CASCADE,
  academic_year_id INTEGER NULL REFERENCES academic_years(id) ON DELETE SET NULL ON UPDATE CASCADE,
  title            VARCHAR(190) NOT NULL,
  body             TEXT NOT NULL,
  share_with_tutor SMALLINT NOT NULL DEFAULT 0,
  created_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_student_reflections_student ON student_reflections (student_id, created_at);
CREATE INDEX idx_student_reflections_shared ON student_reflections (share_with_tutor, created_at);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('reflections.write', 'Write the learner''s own reflections', 'كتابة تأملات الطالب الخاصة', 'welfare'),
  ('reflections.view', 'Read reflections shared with staff', 'قراءة التأملات المشتركة مع الموظفين', 'welfare')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'student' AND p.code = 'reflections.write'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director', 'teacher', 'class_teacher', 'student_affairs')
  AND p.code = 'reflections.view'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code = 'reflections.view'
ON CONFLICT DO NOTHING;

ALTER TABLE public.student_reflections ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.student_reflections;
CREATE POLICY nizam_app_full_access ON public.student_reflections
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
