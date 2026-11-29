-- Nizam School Management System
-- Migration 055: unified school calendar.
--
-- The calendar is an AGGREGATE VIEW, not a second copy of anything. Term
-- boundaries come from academic_terms, assessment dates from assessments,
-- deadlines from homework, milestones from projects, tasks and meetings from
-- the Executive Office, and review dates from support plans. None of that is
-- duplicated here.
--
-- This table exists only for the dates that have no home in another module:
-- a declared holiday, a school closure, a parents' evening, an exam-week note.
-- Storing those here means the calendar can show them without inventing a fake
-- module to own them.
--
-- Additive only. No existing table or row is touched.

CREATE TABLE calendar_events (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  academic_year_id INT UNSIGNED NOT NULL,
  title_en         VARCHAR(180) NOT NULL,
  title_ar         VARCHAR(180) NOT NULL,
  description_en   TEXT NULL,
  description_ar   TEXT NULL,
  event_type       ENUM('holiday','closure','event','meeting','deadline','note') NOT NULL DEFAULT 'event',
  starts_on        DATE NOT NULL,
  ends_on          DATE NULL COMMENT 'NULL means a single-day entry',
  all_day          TINYINT(1) NOT NULL DEFAULT 1,
  audience         ENUM('all','staff','students','families') NOT NULL DEFAULT 'all',
  class_id         INT UNSIGNED NULL COMMENT 'optional: a class-specific event',
  grade_id         INT UNSIGNED NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_calendar_year_range (academic_year_id, starts_on, ends_on),
  KEY idx_calendar_type (event_type),
  CONSTRAINT fk_calendar_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_calendar_class
    FOREIGN KEY (class_id) REFERENCES classes(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_calendar_grade
    FOREIGN KEY (grade_id) REFERENCES grades(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_calendar_created_by
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- One calendar, one switch: the dates themselves live in the modules that own
-- them, so this is an academic permission rather than a new family.
INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('calendar.view', 'View the school calendar', 'عرض تقويم المدرسة', 'calendar'),
  ('calendar.manage', 'Add calendar events', 'إضافة فعاليات التقويم', 'calendar');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('calendar.view', 'calendar.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code IN ('teacher', 'class_teacher', 'supervisor', 'staff', 'student_affairs', 'auditor')
  AND p.code = 'calendar.view';
