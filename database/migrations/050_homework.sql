-- Nizam School Management System
-- Migration 050: homework assignments and per-student completion.
--
-- Additive only. No existing table, row or school record is altered, and no
-- homework is seeded: an empty table is the honest state of a fresh install.
--
-- The weekly assessment tables record marked work. Homework is a different
-- lifecycle with different states, so it gets its own tables rather than
-- being forced into `assessments` with a second meaning for `status`.

CREATE TABLE homework_assignments (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  academic_year_id  INT UNSIGNED NOT NULL,
  term_id           INT UNSIGNED NULL,
  class_id          INT UNSIGNED NOT NULL,
  subject_id        INT UNSIGNED NOT NULL,
  teacher_id        INT UNSIGNED NULL,
  title             VARCHAR(160) NOT NULL,
  instructions      TEXT NULL,
  learning_outcomes TEXT NULL,
  homework_type     ENUM('written','worksheet','reading','research','practice','practical','project')
                    NOT NULL DEFAULT 'written',
  assigned_on       DATE NOT NULL,
  due_on            DATE NOT NULL,
  status            ENUM('draft','published','closed') NOT NULL DEFAULT 'draft',
  max_score         DECIMAL(6,2) NULL COMMENT 'NULL = completion-only homework, no mark',
  created_by        INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  -- One homework with the same title for the same class, subject and due date
  -- is almost always a double submission. Corrections edit the existing row.
  UNIQUE KEY uq_homework_slot (class_id, subject_id, due_on, title),
  KEY idx_homework_year_status (academic_year_id, status, due_on),
  KEY idx_homework_class (class_id, due_on),
  KEY idx_homework_subject (subject_id, due_on),
  CONSTRAINT fk_homework_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_homework_term
    FOREIGN KEY (term_id) REFERENCES academic_terms(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_homework_class
    FOREIGN KEY (class_id) REFERENCES classes(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_homework_subject
    FOREIGN KEY (subject_id) REFERENCES subjects(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_homework_teacher
    FOREIGN KEY (teacher_id) REFERENCES teachers(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_homework_created_by
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- One row per student per assignment. No row = not reviewed yet; 'pending' is
-- an explicit "still owed", which is why it is stored rather than assumed.
CREATE TABLE homework_submissions (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  assignment_id INT UNSIGNED NOT NULL,
  student_id    INT UNSIGNED NOT NULL,
  status        ENUM('pending','submitted','late','missing','excused') NOT NULL DEFAULT 'pending',
  score         DECIMAL(6,2) NULL COMMENT 'NULL unless the assignment has a maximum score',
  feedback      VARCHAR(255) NULL,
  submitted_on  DATE NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_homework_submission (assignment_id, student_id),
  KEY idx_homework_submission_student (student_id, status),
  CONSTRAINT fk_homework_submission_assignment
    FOREIGN KEY (assignment_id) REFERENCES homework_assignments(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_homework_submission_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('homework.view', 'View homework', 'عرض الواجبات', 'homework'),
  ('homework.manage', 'Create and review homework', 'إنشاء ومراجعة الواجبات', 'homework');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner') AND p.code IN ('homework.view', 'homework.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code IN ('principal', 'director', 'teacher', 'class_teacher')
  AND p.code IN ('homework.view', 'homework.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code IN ('staff', 'student_affairs', 'auditor') AND p.code = 'homework.view';
