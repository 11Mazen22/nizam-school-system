-- Nizam School Management System
-- Migration 077: teacher collaboration spaces.
--
-- Shared planning had no home: schemes of work, lesson ideas, moderation
-- notes and department decisions lived in chat threads and personal folders.
-- A space belongs to a department or subject, holds notes, and lets colleagues
-- reply. Nothing is invented: a fresh install starts with no spaces, and the
-- school creates the ones it actually runs.
--
--   planning_spaces  one shared space (department or subject), activatable
--   planning_notes   a titled contribution with a body
--   planning_replies a threaded response to a note
--
-- Permissions are split so reading and writing can be granted separately:
-- collaboration.view, collaboration.post, collaboration.manage.

CREATE TABLE IF NOT EXISTS planning_spaces (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(40) NOT NULL,
  name_en     VARCHAR(150) NOT NULL,
  name_ar     VARCHAR(150) NOT NULL,
  subject_id  INT UNSIGNED NULL,
  description VARCHAR(500) NULL,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_planning_spaces_code (code),
  KEY idx_planning_spaces_active (is_active, name_en),
  CONSTRAINT fk_planning_spaces_subject
    FOREIGN KEY (subject_id) REFERENCES subjects(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_planning_spaces_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS planning_notes (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  space_id   INT UNSIGNED NOT NULL,
  author_id  INT UNSIGNED NULL,
  title      VARCHAR(190) NOT NULL,
  body       TEXT NOT NULL,
  is_pinned  TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_planning_notes_space (space_id, is_pinned, created_at),
  CONSTRAINT fk_planning_notes_space
    FOREIGN KEY (space_id) REFERENCES planning_spaces(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_planning_notes_author
    FOREIGN KEY (author_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS planning_replies (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  note_id    INT UNSIGNED NOT NULL,
  author_id  INT UNSIGNED NULL,
  body       VARCHAR(2000) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_planning_replies_note (note_id, created_at),
  CONSTRAINT fk_planning_replies_note
    FOREIGN KEY (note_id) REFERENCES planning_notes(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_planning_replies_author
    FOREIGN KEY (author_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('collaboration.view', 'Read shared planning spaces', 'قراءة مساحات التخطيط المشترك', 'academics'),
  ('collaboration.post', 'Post notes and replies in planning spaces', 'نشر الملاحظات والردود في مساحات التخطيط', 'academics'),
  ('collaboration.manage', 'Create and deactivate planning spaces', 'إنشاء مساحات التخطيط وتعطيلها', 'academics');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('collaboration.view', 'collaboration.post', 'collaboration.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('teacher', 'class_teacher', 'staff', 'student_affairs', 'registrar')
  AND p.code IN ('collaboration.view', 'collaboration.post');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('collaboration.view');
