-- Nizam School Management System
-- Migration 047: Executive Office foundations.
--
-- Additive only: no existing table, row or school record is altered. The new
-- tables reference users, teachers and the academic structure instead of
-- copying their data, so there is still exactly one source of truth for staff
-- identity. Position templates are suggestions an administrator may rename,
-- reorder, deactivate or replace; no membership is created here.

CREATE TABLE executive_positions (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code         VARCHAR(40)  NOT NULL,
  name_en      VARCHAR(80)  NOT NULL,
  name_ar      VARCHAR(80)  NOT NULL,
  `rank`       SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  is_executive TINYINT(1)   NOT NULL DEFAULT 1,
  is_active    TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_executive_position_code (code),
  KEY idx_executive_position_order (is_active, `rank`)
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE executive_departments (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code       VARCHAR(40)  NOT NULL,
  name_en    VARCHAR(100) NOT NULL,
  name_ar    VARCHAR(100) NOT NULL,
  parent_id  INT UNSIGNED NULL,
  is_active  TINYINT(1)   NOT NULL DEFAULT 1,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_executive_department_code (code),
  KEY idx_executive_department_parent (parent_id),
  CONSTRAINT fk_executive_department_parent
    FOREIGN KEY (parent_id) REFERENCES executive_departments(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE executive_memberships (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NULL,
  teacher_id    INT UNSIGNED NULL,
  position_id   INT UNSIGNED NOT NULL,
  department_id INT UNSIGNED NULL,
  starts_on     DATE NOT NULL,
  ends_on       DATE NULL,
  status        ENUM('active','suspended','ended') NOT NULL DEFAULT 'active',
  notes         TEXT NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_executive_membership_user (user_id, status),
  KEY idx_executive_membership_teacher (teacher_id),
  KEY idx_executive_membership_department (department_id, status),
  KEY idx_executive_membership_position (position_id),
  -- No ON DELETE / ON UPDATE clause on the two identity keys on purpose:
  -- MySQL 8.0.16+ refuses a CHECK constraint on a column that carries a
  -- foreign-key referential action (error 3823), and the identity CHECK below
  -- is the guarantee that a membership names a login or a staff record.
  -- Leaving the clauses off keeps both engines' default (delete RESTRICT,
  -- update NO ACTION), which is the same rejection the explicit RESTRICT
  -- gave, without tripping the MySQL restriction.
  CONSTRAINT fk_executive_membership_user
    FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_executive_membership_teacher
    FOREIGN KEY (teacher_id) REFERENCES teachers(id),
  CONSTRAINT fk_executive_membership_position
    FOREIGN KEY (position_id) REFERENCES executive_positions(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_executive_membership_department
    FOREIGN KEY (department_id) REFERENCES executive_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_membership_creator
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_executive_membership_identity
    CHECK (user_id IS NOT NULL OR teacher_id IS NOT NULL)
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE executive_tasks (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference            VARCHAR(30) NOT NULL,
  title                VARCHAR(200) NOT NULL,
  description          MEDIUMTEXT NULL,
  source               VARCHAR(40) NOT NULL DEFAULT 'manual',
  source_id            INT UNSIGNED NULL,
  priority             ENUM('low','normal','high','urgent','critical') NOT NULL DEFAULT 'normal',
  status               ENUM('new','assigned','acknowledged','in_progress','awaiting_review','returned','completed','cancelled','on_hold') NOT NULL DEFAULT 'new',
  department_id        INT UNSIGNED NULL,
  assignee_membership_id INT UNSIGNED NULL,
  created_by           INT UNSIGNED NULL,
  start_on             DATE NULL,
  due_on               DATE NULL,
  progress             TINYINT UNSIGNED NOT NULL DEFAULT 0,
  submitted_at         DATETIME NULL,
  completed_at         DATETIME NULL,
  verified_by          INT UNSIGNED NULL,
  verified_at          DATETIME NULL,
  completion_note      TEXT NULL,
  cancel_reason        TEXT NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_executive_task_reference (reference),
  KEY idx_executive_task_status_due (status, due_on),
  KEY idx_executive_task_assignee (assignee_membership_id, status),
  KEY idx_executive_task_department (department_id, status),
  KEY idx_executive_task_source (source, source_id),
  CONSTRAINT fk_executive_task_department
    FOREIGN KEY (department_id) REFERENCES executive_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_task_assignee
    FOREIGN KEY (assignee_membership_id) REFERENCES executive_memberships(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_task_creator
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_task_verifier
    FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE executive_task_updates (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_id     INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NULL,
  kind        ENUM('created','status','progress','comment','assignment','review') NOT NULL,
  status_from VARCHAR(20) NULL,
  status_to   VARCHAR(20) NULL,
  progress    TINYINT UNSIGNED NULL,
  body        TEXT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_executive_task_update_task (task_id, created_at),
  CONSTRAINT fk_executive_task_update_task
    FOREIGN KEY (task_id) REFERENCES executive_tasks(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_executive_task_update_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE executive_meetings (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title          VARCHAR(200) NOT NULL,
  purpose        TEXT NULL,
  scheduled_at   DATETIME NOT NULL,
  location       VARCHAR(150) NULL,
  type           ENUM('executive','departmental','emergency','review','other') NOT NULL DEFAULT 'executive',
  status         ENUM('scheduled','held','cancelled') NOT NULL DEFAULT 'scheduled',
  organizer_id   INT UNSIGNED NULL,
  minutes        MEDIUMTEXT NULL,
  minutes_status ENUM('none','draft','approved') NOT NULL DEFAULT 'none',
  approved_by    INT UNSIGNED NULL,
  approved_at    DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_executive_meeting_time (scheduled_at, status),
  CONSTRAINT fk_executive_meeting_organizer
    FOREIGN KEY (organizer_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_meeting_approver
    FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE executive_meeting_attendees (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  meeting_id    INT UNSIGNED NOT NULL,
  membership_id INT UNSIGNED NOT NULL,
  status        ENUM('invited','attended','absent','excused') NOT NULL DEFAULT 'invited',
  PRIMARY KEY (id),
  UNIQUE KEY uq_executive_attendee (meeting_id, membership_id),
  KEY idx_executive_attendee_membership (membership_id),
  CONSTRAINT fk_executive_attendee_meeting
    FOREIGN KEY (meeting_id) REFERENCES executive_meetings(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_executive_attendee_membership
    FOREIGN KEY (membership_id) REFERENCES executive_memberships(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE executive_decisions (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference             VARCHAR(30) NOT NULL,
  subject               VARCHAR(200) NOT NULL,
  body                  MEDIUMTEXT NOT NULL,
  status                ENUM('draft','review','approved','issued','in_progress','implemented','verified','closed','rejected','cancelled') NOT NULL DEFAULT 'draft',
  department_id         INT UNSIGNED NULL,
  owner_membership_id   INT UNSIGNED NULL,
  created_by            INT UNSIGNED NULL,
  approved_by           INT UNSIGNED NULL,
  approved_at           DATETIME NULL,
  issued_on             DATE NULL,
  effective_on          DATE NULL,
  due_on                DATE NULL,
  source_meeting_id     INT UNSIGNED NULL,
  rejection_reason      TEXT NULL,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_executive_decision_reference (reference),
  KEY idx_executive_decision_status (status, due_on),
  KEY idx_executive_decision_department (department_id, status),
  CONSTRAINT fk_executive_decision_department
    FOREIGN KEY (department_id) REFERENCES executive_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_decision_owner
    FOREIGN KEY (owner_membership_id) REFERENCES executive_memberships(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_decision_creator
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_decision_approver
    FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_decision_meeting
    FOREIGN KEY (source_meeting_id) REFERENCES executive_meetings(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE executive_decision_actions (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  decision_id INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NULL,
  action      VARCHAR(30) NOT NULL,
  comment     TEXT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_executive_decision_action (decision_id, created_at),
  CONSTRAINT fk_executive_decision_action_decision
    FOREIGN KEY (decision_id) REFERENCES executive_decisions(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_executive_decision_action_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE executive_requests (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference      VARCHAR(30) NOT NULL,
  subject        VARCHAR(200) NOT NULL,
  description    MEDIUMTEXT NULL,
  category       VARCHAR(40) NOT NULL DEFAULT 'administrative',
  status         ENUM('submitted','review','approved','rejected','in_progress','completed','closed','cancelled') NOT NULL DEFAULT 'submitted',
  requester_id   INT UNSIGNED NULL,
  department_id  INT UNSIGNED NULL,
  assignee_id    INT UNSIGNED NULL,
  decided_by     INT UNSIGNED NULL,
  decided_at     DATETIME NULL,
  decision_note  TEXT NULL,
  priority       ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  due_on         DATE NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_executive_request_reference (reference),
  KEY idx_executive_request_status (status, due_on),
  KEY idx_executive_request_requester (requester_id, status),
  KEY idx_executive_request_assignee (assignee_id, status),
  CONSTRAINT fk_executive_request_requester
    FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_request_department
    FOREIGN KEY (department_id) REFERENCES executive_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_request_assignee
    FOREIGN KEY (assignee_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_request_decider
    FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE executive_correspondence (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference       VARCHAR(30) NOT NULL,
  direction       ENUM('incoming','outgoing','internal') NOT NULL DEFAULT 'incoming',
  subject         VARCHAR(200) NOT NULL,
  sender          VARCHAR(150) NULL,
  recipient       VARCHAR(150) NULL,
  doc_date        DATE NOT NULL,
  department_id   INT UNSIGNED NULL,
  confidentiality ENUM('normal','restricted') NOT NULL DEFAULT 'normal',
  status          ENUM('registered','in_progress','answered','archived') NOT NULL DEFAULT 'registered',
  body            MEDIUMTEXT NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_executive_correspondence_reference (reference),
  KEY idx_executive_correspondence_direction (direction, doc_date),
  KEY idx_executive_correspondence_status (status),
  CONSTRAINT fk_executive_correspondence_department
    FOREIGN KEY (department_id) REFERENCES executive_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_correspondence_creator
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- One row per reminder already delivered, so the scheduled run is idempotent
-- even if it is executed twice in the same day or after a crash.
CREATE TABLE executive_reminders (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  entity_type    VARCHAR(20) NOT NULL,
  entity_id      INT UNSIGNED NOT NULL,
  threshold_days SMALLINT NOT NULL,
  sent_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_executive_reminder (entity_type, entity_id, threshold_days)
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

INSERT INTO installed_modules
  (module_key, name_en, name_ar, description_en, description_ar, category, is_enabled, is_core, installed_at, updated_at)
SELECT 'executive_office', 'Executive Office', 'المكتب التنفيذي',
       'Executive coordination: organization, assignments, decisions, meetings, requests, correspondence and follow-up.',
       'تنسيق العمل التنفيذي: الهيكل التنظيمي، التكليفات، القرارات، الاجتماعات، الطلبات، المراسلات والمتابعة.',
       'governance', 1, 0, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM installed_modules WHERE module_key = 'executive_office');

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('executive.view', 'View Executive Office', 'عرض المكتب التنفيذي', 'executive'),
  ('executive.manage', 'Manage Executive Office', 'إدارة المكتب التنفيذي', 'executive'),
  ('executive.configure', 'Configure Executive Office', 'تهيئة المكتب التنفيذي', 'executive'),
  ('executive.tasks.manage', 'Create and assign executive tasks', 'إنشاء وإسناد المهام التنفيذية', 'executive'),
  ('executive.tasks.review', 'Review and verify executive tasks', 'مراجعة واعتماد المهام التنفيذية', 'executive'),
  ('executive.decisions.view', 'View executive decisions', 'عرض القرارات التنفيذية', 'executive'),
  ('executive.decisions.approve', 'Approve and issue executive decisions', 'اعتماد وإصدار القرارات التنفيذية', 'executive'),
  ('executive.meetings.view', 'View executive meetings', 'عرض الاجتماعات التنفيذية', 'executive'),
  ('executive.meetings.manage', 'Manage executive meetings', 'إدارة الاجتماعات التنفيذية', 'executive'),
  ('executive.requests.process', 'Process administrative requests', 'معالجة الطلبات الإدارية', 'executive'),
  ('executive.correspondence.view', 'View official correspondence', 'عرض المراسلات الرسمية', 'executive'),
  ('executive.correspondence.manage', 'Manage official correspondence', 'إدارة المراسلات الرسمية', 'executive'),
  ('executive.reports.view', 'View executive reports', 'عرض تقارير المكتب التنفيذي', 'executive')
ON DUPLICATE KEY UPDATE name_en = VALUES(name_en), name_ar = VALUES(name_ar), module = VALUES(module);

-- Every permission, including future ones, is granted to the system
-- administrator exactly as migration 021 established for the rest of Nizam.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner');

-- Leadership templates receive the operational grants their role implies;
-- the generic staff template can open its own assignments and requests but
-- never the register of decisions, meetings or configuration.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code IN ('principal', 'director') AND p.code IN (
  'executive.view', 'executive.manage', 'executive.tasks.manage', 'executive.tasks.review',
  'executive.decisions.view', 'executive.decisions.approve', 'executive.meetings.view',
  'executive.meetings.manage', 'executive.requests.process', 'executive.correspondence.view',
  'executive.correspondence.manage', 'executive.reports.view'
);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'student_affairs', 'attendance_officer', 'hr_officer', 'accountant', 'registrar', 'librarian', 'transport_manager', 'health_officer')
  AND p.code = 'executive.view';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('executive.view', 'executive.decisions.view', 'executive.meetings.view', 'executive.correspondence.view', 'executive.reports.view');

-- Suggested, fully editable position templates. No membership is created.
INSERT INTO executive_positions (code, name_en, name_ar, `rank`, is_executive, is_active)
SELECT * FROM (
  SELECT 'principal' AS code, 'Principal' AS name_en, 'مدير المدرسة' AS name_ar, 10 AS `rank`, 1 AS is_executive, 1 AS is_active
  UNION ALL SELECT 'deputy', 'Deputy Principal', 'وكيل المدرسة', 20, 1, 1
  UNION ALL SELECT 'executive_coordinator', 'Executive Office Coordinator', 'منسق المكتب التنفيذي', 30, 1, 1
  UNION ALL SELECT 'executive_secretary', 'Executive Secretary', 'أمين سر المكتب التنفيذي', 40, 1, 1
  UNION ALL SELECT 'admin_affairs', 'Administrative Affairs Coordinator', 'مسؤول الشؤون الإدارية', 50, 1, 1
  UNION ALL SELECT 'academic_affairs', 'Academic Affairs Coordinator', 'مسؤول الشؤون التعليمية', 60, 1, 1
  UNION ALL SELECT 'student_affairs', 'Student Affairs Coordinator', 'مسؤول شؤون الطلاب', 70, 1, 1
  UNION ALL SELECT 'quality', 'Quality and Follow-up Officer', 'مسؤول الجودة والمتابعة', 80, 1, 1
  UNION ALL SELECT 'documentation', 'Documentation and Correspondence Officer', 'مسؤول الوثائق والمراسلات', 90, 1, 1
) AS templates
WHERE NOT EXISTS (SELECT 1 FROM executive_positions WHERE code = templates.code);
