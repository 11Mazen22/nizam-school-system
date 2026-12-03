-- Nizam School Management System
-- Migration 116: multi-school platform foundation, per-school modules and
-- teacher educational intelligence.
--
-- This migration turns the single-school installation into a tenant-aware
-- platform WITHOUT moving or deleting any existing record. Every existing row
-- belongs to the installation's first school (id 1), so the backfill below is
-- a statement of fact, not a guess.
--
--   schools.slug/status/settings      registry fields the platform console uses
--   users.school_id                   which school an account belongs to
--   users.is_platform_admin           platform operator, not a school member
--   <root table>.school_id            tenant column on every root entity
--   school_modules                    per-school module activation
--   platform_audit_events             append-only platform operator history
--   teacher_observations              private teacher follow-up record
--
-- settings become per school: the old global unique key is replaced by
-- (school_id, setting_key). Existing rows stay readable as school 1's values.

-- ---------------------------------------------------------------- schools
ALTER TABLE schools
  ADD COLUMN slug VARCHAR(80) NULL AFTER id,
  ADD COLUMN status ENUM('provisioning','active','suspended') NOT NULL DEFAULT 'active' AFTER name_ar,
  ADD COLUMN settings LONGTEXT NULL AFTER affiliation_code,
  ADD COLUMN provisioned_at DATETIME NULL;

UPDATE schools SET slug = 'hadaba-al-ahram' WHERE id = 1 AND (slug IS NULL OR slug = '');
ALTER TABLE schools ADD UNIQUE KEY uq_schools_slug (slug);

-- ------------------------------------------------------------------ users
ALTER TABLE users
  ADD COLUMN school_id INT UNSIGNED NULL AFTER id,
  ADD COLUMN is_platform_admin TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active,
  ADD KEY idx_users_school (school_id),
  ADD CONSTRAINT fk_users_school FOREIGN KEY (school_id) REFERENCES schools(id)
    ON DELETE RESTRICT ON UPDATE CASCADE;
UPDATE users SET school_id = 1 WHERE school_id IS NULL;

-- --------------------------------------------------- tenant root entities
-- Only the roots carry the tenant column. Every record beneath them
-- (enrollments, scores, attendance, invoices, timetable slots) is reached
-- through one of these rows, which is what makes the boundary meaningful
-- without duplicating school_id onto 180 child tables.
ALTER TABLE academic_years
  ADD COLUMN school_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_academic_years_school (school_id),
  ADD CONSTRAINT fk_academic_years_school FOREIGN KEY (school_id) REFERENCES schools(id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE grades
  ADD COLUMN school_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_grades_school (school_id),
  ADD CONSTRAINT fk_grades_school FOREIGN KEY (school_id) REFERENCES schools(id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE subjects
  ADD COLUMN school_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_subjects_school (school_id),
  ADD CONSTRAINT fk_subjects_school FOREIGN KEY (school_id) REFERENCES schools(id)
    ON DELETE RESTRICT ON UPDATE CASCADE;
-- A subject code is unique inside a school, not across the platform: two
-- schools both teach "MATH".
ALTER TABLE subjects
  DROP INDEX uq_subjects_code,
  ADD UNIQUE KEY uq_subjects_school_code (school_id, code);

ALTER TABLE classes
  ADD COLUMN school_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_classes_school (school_id),
  ADD CONSTRAINT fk_classes_school FOREIGN KEY (school_id) REFERENCES schools(id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE students
  ADD COLUMN school_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_students_school (school_id),
  ADD CONSTRAINT fk_students_school FOREIGN KEY (school_id) REFERENCES schools(id)
    ON DELETE RESTRICT ON UPDATE CASCADE;
-- Student codes are generated per school, so uniqueness is per school too.
ALTER TABLE students
  DROP INDEX uq_students_student_code,
  ADD UNIQUE KEY uq_students_school_code (school_id, student_code);

ALTER TABLE teachers
  ADD COLUMN school_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_teachers_school (school_id),
  ADD CONSTRAINT fk_teachers_school FOREIGN KEY (school_id) REFERENCES schools(id)
    ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE teachers
  DROP INDEX uq_teachers_teacher_code,
  ADD UNIQUE KEY uq_teachers_school_code (school_id, teacher_code);

ALTER TABLE guardians
  ADD COLUMN school_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_guardians_school (school_id),
  ADD CONSTRAINT fk_guardians_school FOREIGN KEY (school_id) REFERENCES schools(id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE announcements
  ADD COLUMN school_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  ADD KEY idx_announcements_school (school_id, status, publish_at),
  ADD CONSTRAINT fk_announcements_school FOREIGN KEY (school_id) REFERENCES schools(id)
    ON DELETE RESTRICT ON UPDATE CASCADE;

-- --------------------------------------------------------- per-school settings
ALTER TABLE settings
  ADD COLUMN school_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id,
  DROP INDEX uq_settings_setting_key,
  ADD UNIQUE KEY uq_settings_school_key (school_id, setting_key),
  ADD CONSTRAINT fk_settings_school FOREIGN KEY (school_id) REFERENCES schools(id)
    ON DELETE CASCADE ON UPDATE CASCADE;

-- --------------------------------------------------------- module activation
CREATE TABLE IF NOT EXISTS school_modules (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  school_id   INT UNSIGNED NOT NULL,
  module_key  VARCHAR(50) NOT NULL,
  is_enabled  TINYINT(1) NOT NULL DEFAULT 1,
  updated_by  INT UNSIGNED NULL,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_school_module (school_id, module_key),
  KEY idx_school_modules_key (module_key, is_enabled),
  CONSTRAINT fk_school_modules_school FOREIGN KEY (school_id) REFERENCES schools(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_school_modules_key FOREIGN KEY (module_key) REFERENCES installed_modules(module_key)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_school_modules_actor FOREIGN KEY (updated_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every existing installation keeps exactly the module state it had: the
-- school-specific rows start as a copy of the global catalog.
-- A fresh installation has no school row yet (seed 001 creates it after all
-- migrations), so this copy is conditional. Existing installations have
-- school 1 and keep their current module state exactly.
INSERT IGNORE INTO school_modules (school_id, module_key, is_enabled, updated_at)
SELECT 1, m.module_key, m.is_enabled, NOW()
FROM installed_modules m
WHERE EXISTS (SELECT 1 FROM schools s WHERE s.id = 1);

-- ------------------------------------------------------- platform audit trail
CREATE TABLE IF NOT EXISTS platform_audit_events (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_user_id INT UNSIGNED NULL,
  action        VARCHAR(60) NOT NULL,
  school_id     INT UNSIGNED NULL,
  detail        TEXT NULL,
  happened_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_platform_audit_school (school_id, happened_at),
  KEY idx_platform_audit_actor (actor_user_id, happened_at),
  CONSTRAINT fk_platform_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_platform_audit_school FOREIGN KEY (school_id) REFERENCES schools(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------ teacher observations
-- A teacher's private educational follow-up. This is deliberately NOT a
-- diagnosis and NOT parent-visible: the school owns the policy that decides
-- whether a support note ever becomes a family conversation, and the portal
-- projection never reads this table.
CREATE TABLE IF NOT EXISTS teacher_observations (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  school_id        INT UNSIGNED NOT NULL DEFAULT 1,
  academic_year_id INT UNSIGNED NOT NULL,
  teacher_id       INT UNSIGNED NOT NULL,
  student_id       INT UNSIGNED NOT NULL,
  category         ENUM('academic','attendance','engagement','wellbeing','positive') NOT NULL DEFAULT 'academic',
  observation      TEXT NOT NULL,
  action_taken     TEXT NULL,
  follow_up_on     DATE NULL,
  outcome          TEXT NULL,
  status           ENUM('open','monitoring','closed') NOT NULL DEFAULT 'open',
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_teacher_obs_student (school_id, student_id, created_at),
  KEY idx_teacher_obs_teacher (school_id, teacher_id, status, follow_up_on),
  CONSTRAINT fk_teacher_obs_school FOREIGN KEY (school_id) REFERENCES schools(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_teacher_obs_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_teacher_obs_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_teacher_obs_student FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_teacher_obs_creator FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------- permissions
INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('platform.manage', 'Operate the multi-school platform', 'إدارة منصة المدارس', 'platform'),
  ('platform.schools.view', 'View the school registry', 'عرض سجل المدارس', 'platform'),
  ('teacher.insights.view', 'View educational attention insights', 'عرض مؤشرات اهتمام المعلم', 'academics'),
  ('teacher.observations.manage', 'Record private teacher observations', 'تسجيل ملاحظات المعلم الخاصة', 'academics');

-- A platform operator is a separate role: it holds platform permissions and
-- NO student, guardian, finance or examination permission. Cross-school data
-- access is therefore not a side effect of operating the platform.
INSERT INTO roles (code, name_en, name_ar)
SELECT 'platform_admin', 'Platform Administrator', 'مسؤول المنصة'
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code = 'platform_admin');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'platform_admin' AND p.code IN ('platform.manage', 'platform.schools.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director', 'teacher', 'class_teacher')
  AND p.code IN ('teacher.insights.view', 'teacher.observations.manage');
