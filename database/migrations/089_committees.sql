-- Nizam School Management System
-- Migration 089: the committee layer.
--
-- Departments and delegation already existed, but the school's committees (the
-- standing bodies that actually meet and follow up decisions) had no model at
-- all. This adds the smallest complete one:
--
--   committees        a named body with a purpose and a standing/ad-hoc kind
--   committee_members who sits on it, in which role, from when to when
--   committee_meetings when it meets, what was discussed, what was minuted
--   committee_actions  what the committee decided to do, by whom, by when
--
-- Nothing is seeded. Nothing is hard-deleted: a committee is deactivated and a
-- membership or action is closed, so past minutes stay readable. Exactly one
-- active chair is required before a meeting can be held; a chair is replaced
-- explicitly, never left vacant by accident.
--
-- Permissions: committees.view, committees.manage.

CREATE TABLE IF NOT EXISTS committees (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code       VARCHAR(30)  NOT NULL,
  name_en    VARCHAR(150) NOT NULL,
  name_ar    VARCHAR(150) NOT NULL,
  purpose    VARCHAR(1000) NULL,
  kind       ENUM('standing','ad_hoc') NOT NULL DEFAULT 'standing',
  is_active  TINYINT(1)   NOT NULL DEFAULT 1,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_committees_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS committee_members (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  committee_id INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NOT NULL,
  seat         ENUM('chair','secretary','member') NOT NULL DEFAULT 'member',
  appointed_at DATE NOT NULL,
  ended_at     DATE NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_committee_members_active (committee_id, ended_at, seat),
  KEY idx_committee_members_user (user_id, ended_at),
  CONSTRAINT fk_committee_members_committee FOREIGN KEY (committee_id) REFERENCES committees(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_committee_members_user FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS committee_meetings (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  committee_id INT UNSIGNED NOT NULL,
  scheduled_at DATETIME NOT NULL,
  location     VARCHAR(150) NULL,
  agenda       VARCHAR(2000) NULL,
  minutes      TEXT NULL,
  status       ENUM('planned','held','cancelled') NOT NULL DEFAULT 'planned',
  held_at      DATETIME NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_committee_meetings (committee_id, scheduled_at),
  CONSTRAINT fk_committee_meetings_committee FOREIGN KEY (committee_id) REFERENCES committees(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS committee_actions (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  committee_id INT UNSIGNED NOT NULL,
  meeting_id   INT UNSIGNED NULL,
  title        VARCHAR(200) NOT NULL,
  owner_user_id INT UNSIGNED NOT NULL,
  due_date     DATE NOT NULL,
  status       ENUM('open','done','cancelled') NOT NULL DEFAULT 'open',
  completed_at DATETIME NULL,
  outcome      VARCHAR(1000) NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_committee_actions_open (committee_id, status, due_date),
  KEY idx_committee_actions_owner (owner_user_id, status),
  CONSTRAINT fk_committee_actions_committee FOREIGN KEY (committee_id) REFERENCES committees(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_committee_actions_meeting FOREIGN KEY (meeting_id) REFERENCES committee_meetings(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_committee_actions_owner FOREIGN KEY (owner_user_id) REFERENCES users(id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('committees.view', 'View committees, meetings and actions', 'عرض اللجان والاجتماعات والقرارات', 'committees'),
  ('committees.manage', 'Manage committees, meetings and actions', 'إدارة اللجان والاجتماعات والقرارات', 'committees');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('committees.view', 'committees.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'student_affairs', 'registrar', 'hr_officer')
  AND p.code = 'committees.view';
