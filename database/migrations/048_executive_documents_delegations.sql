-- Nizam School Management System
-- Migration 048: Executive Office document management and delegated authority.
--
-- Additive only. Files are stored outside the public document root and are
-- served through a permission-checked controller. Document links are
-- polymorphic by design because one document may support several matters;
-- the service validates every linked record before writing a link.

CREATE TABLE executive_documents (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference      VARCHAR(30) NOT NULL,
  title          VARCHAR(200) NOT NULL,
  description    MEDIUMTEXT NULL,
  category       VARCHAR(40) NOT NULL DEFAULT 'general',
  confidentiality ENUM('normal','restricted') NOT NULL DEFAULT 'normal',
  status         ENUM('active','archived') NOT NULL DEFAULT 'active',
  owner_membership_id INT UNSIGNED NULL,
  department_id  INT UNSIGNED NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_executive_document_reference (reference),
  KEY idx_executive_document_status (status, category),
  KEY idx_executive_document_department (department_id),
  CONSTRAINT fk_executive_document_owner
    FOREIGN KEY (owner_membership_id) REFERENCES executive_memberships(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_document_department
    FOREIGN KEY (department_id) REFERENCES executive_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_document_creator
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE executive_document_versions (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  document_id   INT UNSIGNED NOT NULL,
  version_no    SMALLINT UNSIGNED NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name   VARCHAR(255) NOT NULL,
  mime_type     VARCHAR(120) NOT NULL,
  size_bytes    INT UNSIGNED NOT NULL,
  checksum_sha256 CHAR(64) NOT NULL,
  uploaded_by   INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_executive_document_version (document_id, version_no),
  KEY idx_executive_document_version_file (stored_name),
  CONSTRAINT fk_executive_document_version_document
    FOREIGN KEY (document_id) REFERENCES executive_documents(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_executive_document_version_uploader
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE executive_document_links (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  document_id INT UNSIGNED NOT NULL,
  entity_type ENUM('task','decision','meeting','request','correspondence') NOT NULL,
  entity_id   INT UNSIGNED NOT NULL,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_executive_document_link (document_id, entity_type, entity_id),
  KEY idx_executive_document_link_entity (entity_type, entity_id),
  CONSTRAINT fk_executive_document_link_document
    FOREIGN KEY (document_id) REFERENCES executive_documents(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_executive_document_link_creator
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE executive_delegations (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  delegator_membership_id INT UNSIGNED NOT NULL,
  delegate_membership_id  INT UNSIGNED NOT NULL,
  scope                 ENUM('tasks','approvals','all') NOT NULL DEFAULT 'tasks',
  starts_on             DATE NOT NULL,
  ends_on               DATE NOT NULL,
  status                ENUM('pending','active','revoked','expired') NOT NULL DEFAULT 'pending',
  reason                TEXT NULL,
  created_by            INT UNSIGNED NULL,
  approved_by           INT UNSIGNED NULL,
  approved_at           DATETIME NULL,
  revoked_by            INT UNSIGNED NULL,
  revoked_at            DATETIME NULL,
  revocation_reason     TEXT NULL,
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_executive_delegation_delegate (delegate_membership_id, status, starts_on, ends_on),
  KEY idx_executive_delegation_delegator (delegator_membership_id, status),
  -- Plain foreign keys: the distinctness CHECK below names these two columns,
  -- and MySQL 8.0.16+ refuses a CHECK on a column carrying a referential
  -- action (error 3823). The default action is delete RESTRICT, which is what
  -- a delegation should do anyway: it is a record of who was allowed to act,
  -- and deleting a membership that has one is refused rather than silently
  -- erased.
  CONSTRAINT fk_executive_delegation_delegator
    FOREIGN KEY (delegator_membership_id) REFERENCES executive_memberships(id),
  CONSTRAINT fk_executive_delegation_delegate
    FOREIGN KEY (delegate_membership_id) REFERENCES executive_memberships(id),
  CONSTRAINT fk_executive_delegation_creator
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_delegation_approver
    FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_executive_delegation_revoker
    FOREIGN KEY (revoked_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_executive_delegation_distinct
    CHECK (delegator_membership_id <> delegate_membership_id),
  CONSTRAINT chk_executive_delegation_dates
    CHECK (ends_on >= starts_on)
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Attribution for actions taken under delegated authority. The acting user
-- remains the actor; the delegator and delegation are preserved alongside.
ALTER TABLE executive_tasks
  ADD COLUMN acting_delegation_id INT UNSIGNED NULL AFTER verified_at,
  ADD COLUMN verified_for_user_id INT UNSIGNED NULL AFTER acting_delegation_id,
  ADD CONSTRAINT fk_executive_task_delegation FOREIGN KEY (acting_delegation_id) REFERENCES executive_delegations(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT fk_executive_task_verified_for FOREIGN KEY (verified_for_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE executive_task_updates
  ADD COLUMN delegation_id INT UNSIGNED NULL AFTER user_id,
  ADD COLUMN acting_for_user_id INT UNSIGNED NULL AFTER delegation_id,
  ADD CONSTRAINT fk_executive_task_update_delegation FOREIGN KEY (delegation_id) REFERENCES executive_delegations(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT fk_executive_task_update_acting_for FOREIGN KEY (acting_for_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE executive_decisions
  ADD COLUMN acting_delegation_id INT UNSIGNED NULL AFTER approved_at,
  ADD COLUMN approved_for_user_id INT UNSIGNED NULL AFTER acting_delegation_id,
  ADD CONSTRAINT fk_executive_decision_delegation FOREIGN KEY (acting_delegation_id) REFERENCES executive_delegations(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT fk_executive_decision_approved_for FOREIGN KEY (approved_for_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE executive_decision_actions
  ADD COLUMN delegation_id INT UNSIGNED NULL AFTER user_id,
  ADD COLUMN acting_for_user_id INT UNSIGNED NULL AFTER delegation_id,
  ADD CONSTRAINT fk_executive_decision_action_delegation FOREIGN KEY (delegation_id) REFERENCES executive_delegations(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT fk_executive_decision_action_acting_for FOREIGN KEY (acting_for_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE executive_requests
  ADD COLUMN acting_delegation_id INT UNSIGNED NULL AFTER decided_at,
  ADD COLUMN decided_for_user_id INT UNSIGNED NULL AFTER acting_delegation_id,
  ADD CONSTRAINT fk_executive_request_delegation FOREIGN KEY (acting_delegation_id) REFERENCES executive_delegations(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT fk_executive_request_decided_for FOREIGN KEY (decided_for_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('executive.documents.view', 'View executive documents', 'عرض وثائق المكتب التنفيذي', 'executive'),
  ('executive.documents.manage', 'Manage executive documents', 'إدارة وثائق المكتب التنفيذي', 'executive'),
  ('executive.documents.confidential', 'Access confidential executive documents', 'الوصول إلى الوثائق التنفيذية المقيدة', 'executive'),
  ('executive.delegations.view', 'View delegated authority', 'عرض التفويضات', 'executive'),
  ('executive.delegations.manage', 'Manage delegated authority', 'إدارة التفويضات', 'executive')
ON DUPLICATE KEY UPDATE name_en = VALUES(name_en), name_ar = VALUES(name_ar), module = VALUES(module);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner') AND p.code IN (
  'executive.documents.view', 'executive.documents.manage', 'executive.documents.confidential',
  'executive.delegations.view', 'executive.delegations.manage'
);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code IN ('principal', 'director') AND p.code IN (
  'executive.documents.view', 'executive.documents.manage', 'executive.documents.confidential',
  'executive.delegations.view', 'executive.delegations.manage'
);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('executive.documents.view', 'executive.delegations.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'student_affairs', 'attendance_officer', 'hr_officer', 'accountant', 'registrar', 'librarian', 'transport_manager', 'health_officer')
  AND p.code = 'executive.delegations.view';
