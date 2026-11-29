-- Nizam School Management System
-- Migration 080: student reflection records.
--
-- A reflection is the learner's own writing: what they found hard, what they
-- changed, what they will try next. The school does not write it for them and
-- the system does not seed examples. A reflection is immutable once saved so
-- the record shows what the learner actually thought at the time.
--
-- Sharing is the learner's choice: `share_with_tutor` exposes the text to
-- staff holding reflections.view. A private reflection is visible only to the
-- learner's own account.
--
-- Permissions: reflections.write (the learner's own page),
--              reflections.view  (read reflections shared with staff).

CREATE TABLE IF NOT EXISTS student_reflections (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id       INT UNSIGNED NOT NULL,
  academic_year_id INT UNSIGNED NULL,
  title            VARCHAR(190) NOT NULL,
  body             TEXT NOT NULL,
  share_with_tutor TINYINT(1) NOT NULL DEFAULT 0,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_student_reflections_student (student_id, created_at),
  KEY idx_student_reflections_shared (share_with_tutor, created_at),
  CONSTRAINT fk_student_reflections_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_student_reflections_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_student_reflections_author
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('reflections.write', 'Write the learner\'s own reflections', 'كتابة تأملات الطالب الخاصة', 'welfare'),
  ('reflections.view', 'Read reflections shared with staff', 'قراءة التأملات المشتركة مع الموظفين', 'welfare');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'student' AND p.code = 'reflections.write';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director', 'teacher', 'class_teacher', 'student_affairs')
  AND p.code = 'reflections.view';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code = 'reflections.view';
