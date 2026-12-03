-- Nizam (PostgreSQL) -- multi-school platform foundation, twin of 116.
-- See database/migrations/116_multi_school_platform.sql for the design notes.
-- Mechanical translation only: VARCHAR+CHECK instead of ENUM, IDENTITY ids,
-- TIMESTAMP instead of DATETIME.

-- ---------------------------------------------------------------- schools
ALTER TABLE schools
  ADD COLUMN slug VARCHAR(80) NULL,
  ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'active'
      CHECK (status IN ('provisioning','active','suspended')),
  ADD COLUMN settings TEXT NULL,
  ADD COLUMN provisioned_at TIMESTAMP NULL;

UPDATE schools SET slug = 'hadaba-al-ahram' WHERE id = 1 AND (slug IS NULL OR slug = '');
-- Repair installations created before the sequence fix: id=1 was inserted
-- explicitly by migration 001, so generated ids would collide.
SELECT setval(pg_get_serial_sequence('schools', 'id'), GREATEST((SELECT MAX(id) FROM schools), 1));
CREATE UNIQUE INDEX uq_schools_slug ON schools (slug);

-- ------------------------------------------------------------------ users
ALTER TABLE users
  ADD COLUMN school_id INTEGER NULL REFERENCES schools(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD COLUMN is_platform_admin SMALLINT NOT NULL DEFAULT 0;
CREATE INDEX idx_users_school ON users (school_id);
UPDATE users SET school_id = 1 WHERE school_id IS NULL;

-- --------------------------------------------------- tenant root entities
ALTER TABLE academic_years
  ADD COLUMN school_id INTEGER NOT NULL DEFAULT 1 REFERENCES schools(id) ON DELETE RESTRICT ON UPDATE CASCADE;
CREATE INDEX idx_academic_years_school ON academic_years (school_id);

ALTER TABLE grades
  ADD COLUMN school_id INTEGER NOT NULL DEFAULT 1 REFERENCES schools(id) ON DELETE RESTRICT ON UPDATE CASCADE;
CREATE INDEX idx_grades_school ON grades (school_id);

ALTER TABLE subjects
  ADD COLUMN school_id INTEGER NOT NULL DEFAULT 1 REFERENCES schools(id) ON DELETE RESTRICT ON UPDATE CASCADE;
CREATE INDEX idx_subjects_school ON subjects (school_id);
ALTER TABLE subjects DROP CONSTRAINT subjects_code_key;
ALTER TABLE subjects ADD CONSTRAINT uq_subjects_school_code UNIQUE (school_id, code);

ALTER TABLE classes
  ADD COLUMN school_id INTEGER NOT NULL DEFAULT 1 REFERENCES schools(id) ON DELETE RESTRICT ON UPDATE CASCADE;
CREATE INDEX idx_classes_school ON classes (school_id);

ALTER TABLE students
  ADD COLUMN school_id INTEGER NOT NULL DEFAULT 1 REFERENCES schools(id) ON DELETE RESTRICT ON UPDATE CASCADE;
CREATE INDEX idx_students_school ON students (school_id);
ALTER TABLE students DROP CONSTRAINT students_student_code_key;
ALTER TABLE students ADD CONSTRAINT uq_students_school_code UNIQUE (school_id, student_code);

ALTER TABLE teachers
  ADD COLUMN school_id INTEGER NOT NULL DEFAULT 1 REFERENCES schools(id) ON DELETE RESTRICT ON UPDATE CASCADE;
CREATE INDEX idx_teachers_school ON teachers (school_id);
ALTER TABLE teachers DROP CONSTRAINT teachers_teacher_code_key;
ALTER TABLE teachers ADD CONSTRAINT uq_teachers_school_code UNIQUE (school_id, teacher_code);

ALTER TABLE guardians
  ADD COLUMN school_id INTEGER NOT NULL DEFAULT 1 REFERENCES schools(id) ON DELETE RESTRICT ON UPDATE CASCADE;
CREATE INDEX idx_guardians_school ON guardians (school_id);

ALTER TABLE announcements
  ADD COLUMN school_id INTEGER NOT NULL DEFAULT 1 REFERENCES schools(id) ON DELETE RESTRICT ON UPDATE CASCADE;
CREATE INDEX idx_announcements_school ON announcements (school_id, status, publish_at);

-- --------------------------------------------------------- per-school settings
ALTER TABLE settings
  ADD COLUMN school_id INTEGER NOT NULL DEFAULT 1 REFERENCES schools(id) ON DELETE CASCADE ON UPDATE CASCADE;
ALTER TABLE settings DROP CONSTRAINT settings_setting_key_key;
ALTER TABLE settings ADD CONSTRAINT uq_settings_school_key UNIQUE (school_id, setting_key);

-- --------------------------------------------------------- module activation
CREATE TABLE IF NOT EXISTS school_modules (
  id          INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  school_id   INTEGER NOT NULL REFERENCES schools(id) ON DELETE CASCADE ON UPDATE CASCADE,
  module_key  VARCHAR(50) NOT NULL REFERENCES installed_modules(module_key) ON DELETE CASCADE ON UPDATE CASCADE,
  is_enabled  SMALLINT NOT NULL DEFAULT 1,
  updated_by  INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_school_module UNIQUE (school_id, module_key)
);
CREATE INDEX idx_school_modules_key ON school_modules (module_key, is_enabled);

-- A fresh installation has no school row yet (seed 001 creates it after all
-- migrations), so this copy is conditional. Existing installations have
-- school 1 and keep their current module state exactly.
INSERT INTO school_modules (school_id, module_key, is_enabled, updated_at)
SELECT 1, m.module_key,
       CASE WHEN m.is_enabled THEN 1 ELSE 0 END,
       CURRENT_TIMESTAMP
FROM installed_modules m
WHERE EXISTS (SELECT 1 FROM schools s WHERE s.id = 1)
ON CONFLICT (school_id, module_key) DO NOTHING;

-- ------------------------------------------------------- platform audit trail
CREATE TABLE IF NOT EXISTS platform_audit_events (
  id            INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  actor_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  action        VARCHAR(60) NOT NULL,
  school_id     INTEGER NULL REFERENCES schools(id) ON DELETE SET NULL ON UPDATE CASCADE,
  detail        TEXT NULL,
  happened_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_platform_audit_school ON platform_audit_events (school_id, happened_at);
CREATE INDEX idx_platform_audit_actor ON platform_audit_events (actor_user_id, happened_at);

-- ------------------------------------------------------ teacher observations
CREATE TABLE IF NOT EXISTS teacher_observations (
  id               INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  school_id        INTEGER NOT NULL DEFAULT 1 REFERENCES schools(id) ON DELETE CASCADE ON UPDATE CASCADE,
  academic_year_id INTEGER NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE CASCADE,
  teacher_id       INTEGER NOT NULL REFERENCES teachers(id) ON DELETE CASCADE ON UPDATE CASCADE,
  student_id       INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE ON UPDATE CASCADE,
  category         VARCHAR(20) NOT NULL DEFAULT 'academic'
      CHECK (category IN ('academic','attendance','engagement','wellbeing','positive')),
  observation      TEXT NOT NULL,
  action_taken     TEXT NULL,
  follow_up_on     DATE NULL,
  outcome          TEXT NULL,
  status           VARCHAR(20) NOT NULL DEFAULT 'open'
      CHECK (status IN ('open','monitoring','closed')),
  created_by       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_teacher_obs_student ON teacher_observations (school_id, student_id, created_at);
CREATE INDEX idx_teacher_obs_teacher ON teacher_observations (school_id, teacher_id, status, follow_up_on);

-- ------------------------------------------------------------- permissions
INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('platform.manage', 'Operate the multi-school platform', 'إدارة منصة المدارس', 'platform'),
  ('platform.schools.view', 'View the school registry', 'عرض سجل المدارس', 'platform'),
  ('teacher.insights.view', 'View educational attention insights', 'عرض مؤشرات اهتمام المعلم', 'academics'),
  ('teacher.observations.manage', 'Record private teacher observations', 'تسجيل ملاحظات المعلم الخاصة', 'academics')
ON CONFLICT (code) DO NOTHING;

INSERT INTO roles (code, name_en, name_ar)
SELECT 'platform_admin', 'Platform Administrator', 'مسؤول المنصة'
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code = 'platform_admin');

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'platform_admin' AND p.code IN ('platform.manage', 'platform.schools.view')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director', 'teacher', 'class_teacher')
  AND p.code IN ('teacher.insights.view', 'teacher.observations.manage')
ON CONFLICT DO NOTHING;

-- ------------------------------------------------------------ RLS policies
-- Matches every other module table: the runtime role keeps full access, and
-- the platform tables are not readable by any other role.
ALTER TABLE public.school_modules ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.school_modules;
CREATE POLICY nizam_app_full_access ON public.school_modules
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.platform_audit_events ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.platform_audit_events;
CREATE POLICY nizam_app_full_access ON public.platform_audit_events
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.teacher_observations ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.teacher_observations;
CREATE POLICY nizam_app_full_access ON public.teacher_observations
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
