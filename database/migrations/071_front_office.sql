-- Nizam School Management System
-- Migration 071: front office intake with an SLA, and the visitor log.
--
-- The Executive Office already owns *managerial* requests (047). What a school
-- actually runs at the reception desk is different and was missing:
--
--   front_office_requests        a complaint/request taken at the counter, by
--                                phone, by e-mail, from the portal or a letter
--   front_office_request_events  append-only trail of every state change
--   front_office_visitors        who entered the building, for whom, and when
--                                they left
--
-- Why a separate register instead of reusing executive_requests: the intake
-- record has no executive authority, no decision and no delegation. It has a
-- requester who is usually NOT a system user, an SLA clock derived from the
-- priority at the moment of assignment, and a resolution note that answers the
-- person who complained. Mixing that into the executive register would have
-- given every receptionist's note a decision trail it does not have.
--
-- Lifecycle, enforced in FrontOfficeService (not by free choice of status):
--   new -> assigned -> in_progress -> resolved -> closed
-- `due_at` is the SLA deadline; it is computed once from the priority and is
-- never silently moved by an edit. Overdue means "still open and past due",
-- so resolving an item stops the clock by changing the state, not by rewriting
-- the deadline.

CREATE TABLE IF NOT EXISTS front_office_requests (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference        VARCHAR(30) NOT NULL,
  channel          ENUM('counter','phone','email','portal','letter') NOT NULL DEFAULT 'counter',
  category         ENUM('general','complaint','academic','finance','transport','health','facilities','conduct','suggestion') NOT NULL DEFAULT 'general',
  subject          VARCHAR(200) NOT NULL,
  body             TEXT NULL,
  requester_name   VARCHAR(150) NOT NULL,
  requester_phone  VARCHAR(40) NULL,
  requester_email  VARCHAR(190) NULL,
  student_id       INT UNSIGNED NULL,
  priority         ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  status           ENUM('new','assigned','in_progress','resolved','closed') NOT NULL DEFAULT 'new',
  assigned_to      INT UNSIGNED NULL,
  due_at           DATETIME NULL,
  resolved_at      DATETIME NULL,
  resolved_by      INT UNSIGNED NULL,
  resolution_note  VARCHAR(1000) NULL,
  closed_at        DATETIME NULL,
  closed_by        INT UNSIGNED NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_front_office_reference (reference),
  KEY idx_front_office_status_due (status, due_at),
  KEY idx_front_office_assignee (assigned_to, status),
  KEY idx_front_office_student (student_id),
  CONSTRAINT fk_front_office_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_front_office_assignee
    FOREIGN KEY (assigned_to) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_front_office_resolver
    FOREIGN KEY (resolved_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_front_office_closer
    FOREIGN KEY (closed_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_front_office_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS front_office_request_events (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id  INT UNSIGNED NOT NULL,
  event       ENUM('submitted','assigned','reassigned','started','resolved','closed') NOT NULL,
  from_status VARCHAR(20) NULL,
  to_status   VARCHAR(20) NOT NULL,
  note        VARCHAR(500) NULL,
  actor_id    INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_front_office_event_request (request_id, id),
  CONSTRAINT fk_front_office_event_request
    FOREIGN KEY (request_id) REFERENCES front_office_requests(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_front_office_event_actor
    FOREIGN KEY (actor_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS front_office_visitors (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name       VARCHAR(150) NOT NULL,
  id_document     VARCHAR(60) NULL,
  phone           VARCHAR(40) NULL,
  organization    VARCHAR(150) NULL,
  host_user_id    INT UNSIGNED NULL,
  purpose         VARCHAR(200) NOT NULL,
  badge_no        VARCHAR(30) NULL,
  expected_out_at DATETIME NULL,
  checked_in_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  checked_out_at  DATETIME NULL,
  status          ENUM('expected','on_site','checked_out','cancelled') NOT NULL DEFAULT 'on_site',
  notes           VARCHAR(500) NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_front_office_visitor_status (status, checked_in_at),
  KEY idx_front_office_visitor_host (host_user_id),
  CONSTRAINT fk_front_office_visitor_host
    FOREIGN KEY (host_user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_front_office_visitor_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Legacy databases may already carry a front-office permission family from an
-- abandoned experiment; INSERT IGNORE keeps this migration idempotent.
INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('front_office.view', 'View front office requests and the visitor log', 'عرض طلبات مكتب الاستقبال وسجل الزوار', 'operations'),
  ('front_office.manage', 'Record, assign and resolve front office requests', 'تسجيل طلبات مكتب الاستقبال وإسنادها ومعالجتها', 'operations');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner')
  AND p.code IN ('front_office.view', 'front_office.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('principal', 'director', 'registrar', 'student_affairs', 'admissions')
  AND p.code IN ('front_office.view', 'front_office.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'accountant', 'hr_officer', 'attendance_officer', 'health_officer', 'transport_manager', 'librarian')
  AND p.code = 'front_office.view';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code = 'front_office.view';
