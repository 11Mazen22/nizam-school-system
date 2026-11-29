-- Nizam School Management System
-- Migration 086: in-app help and feedback channel.
--
-- The school's documented help channel is this queue: any signed-in person can
-- submit a problem, suggestion, question or access request from the help page,
-- and an officer with help.manage reviews it and closes it with a written
-- response. Nothing is sent to an external service, and no response time or
-- external address is invented.
--
--   feedback_entries  one submitted item with its page context, submitter,
--                     category, state and the officer's written response.
--
-- Permissions: help.manage.

CREATE TABLE IF NOT EXISTS feedback_entries (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category      ENUM('bug','suggestion','question','access') NOT NULL,
  subject       VARCHAR(150) NOT NULL,
  message       VARCHAR(2000) NOT NULL,
  page_path     VARCHAR(255) NULL,
  status        ENUM('new','reviewed','closed') NOT NULL DEFAULT 'new',
  submitted_by  INT UNSIGNED NULL,
  submitted_at  DATETIME NOT NULL,
  handled_by    INT UNSIGNED NULL,
  handled_at    DATETIME NULL,
  response_note VARCHAR(1000) NULL,
  PRIMARY KEY (id),
  KEY idx_feedback_status (status, submitted_at),
  KEY idx_feedback_submitter (submitted_by, submitted_at),
  CONSTRAINT fk_feedback_submitter FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_feedback_handler FOREIGN KEY (handled_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('help.manage', 'Review and answer help feedback', 'مراجعة ملاحظات المساعدة والرد عليها', 'help');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code = 'help.manage';
