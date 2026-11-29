-- Nizam School Management System
-- Migration 073: the asset register and the maintenance lifecycle.
--
-- A school owns things that are not people and not rooms: laptops, lab
-- equipment, furniture, sports kit, buses. Until now there was nowhere to
-- record what the school owns, who is responsible for it, what condition it is
-- in, or what happened when it broke. Free-text notes on a room cannot answer
-- "which projector is in room 4?" or "what did we spend repairing it?".
--
--   assets                       one row per tracked item, with a stable code
--   asset_maintenance_requests   report -> assign -> repair -> resolve -> verify
--   asset_maintenance_events     append-only trail of every state change
--
-- The lifecycle is enforced in AssetService, not by free choice of status:
--   reported -> assigned -> in_progress -> resolved -> verified
--   reported|assigned|in_progress -> cancelled
--
-- `assets.status` moves to `in_repair` when repair starts and back to
-- `in_service` only when the repair is verified, so a resolved-but-unverified
-- job still blocks retirement. Retiring needs a written reason and is refused
-- while an open maintenance request exists.

CREATE TABLE IF NOT EXISTS assets (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  asset_code        VARCHAR(30) NOT NULL,
  name              VARCHAR(150) NOT NULL,
  category          ENUM('it','furniture','laboratory','library','sports','transport','building','other') NOT NULL DEFAULT 'other',
  serial_no         VARCHAR(80) NULL,
  room_id           INT UNSIGNED NULL,
  custodian_user_id INT UNSIGNED NULL,
  purchase_date     DATE NULL,
  purchase_cost     DECIMAL(12,2) NULL,
  condition_state   ENUM('new','good','fair','poor','unserviceable') NOT NULL DEFAULT 'good',
  status            ENUM('in_service','in_repair','retired','disposed') NOT NULL DEFAULT 'in_service',
  notes             VARCHAR(1000) NULL,
  retired_at        DATETIME NULL,
  retired_by        INT UNSIGNED NULL,
  retire_reason     VARCHAR(500) NULL,
  created_by        INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_assets_code (asset_code),
  KEY idx_assets_category_status (category, status),
  KEY idx_assets_room (room_id),
  KEY idx_assets_custodian (custodian_user_id),
  CONSTRAINT fk_assets_room
    FOREIGN KEY (room_id) REFERENCES rooms(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_assets_custodian
    FOREIGN KEY (custodian_user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_assets_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_assets_retirer
    FOREIGN KEY (retired_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asset_maintenance_requests (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference     VARCHAR(30) NOT NULL,
  asset_id      INT UNSIGNED NOT NULL,
  reported_by   INT UNSIGNED NULL,
  problem       VARCHAR(500) NOT NULL,
  priority      ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  status        ENUM('reported','assigned','in_progress','resolved','verified','cancelled') NOT NULL DEFAULT 'reported',
  assigned_to   INT UNSIGNED NULL,
  due_at        DATETIME NULL,
  started_at    DATETIME NULL,
  resolved_at   DATETIME NULL,
  verified_at   DATETIME NULL,
  resolution    VARCHAR(1000) NULL,
  repair_cost   DECIMAL(12,2) NULL,
  cancelled_at  DATETIME NULL,
  cancel_reason VARCHAR(500) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_asset_maintenance_reference (reference),
  KEY idx_asset_maintenance_status_due (status, due_at),
  KEY idx_asset_maintenance_asset (asset_id, status),
  KEY idx_asset_maintenance_assignee (assigned_to, status),
  CONSTRAINT fk_asset_maintenance_asset
    FOREIGN KEY (asset_id) REFERENCES assets(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_asset_maintenance_reporter
    FOREIGN KEY (reported_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_asset_maintenance_assignee
    FOREIGN KEY (assigned_to) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asset_maintenance_events (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id  INT UNSIGNED NOT NULL,
  event       ENUM('reported','assigned','reassigned','started','resolved','verified','cancelled') NOT NULL,
  from_status VARCHAR(20) NULL,
  to_status   VARCHAR(20) NOT NULL,
  note        VARCHAR(500) NULL,
  actor_id    INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_asset_maintenance_event_request (request_id, id),
  CONSTRAINT fk_asset_maintenance_event_request
    FOREIGN KEY (request_id) REFERENCES asset_maintenance_requests(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_asset_maintenance_event_actor
    FOREIGN KEY (actor_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A school that has never used the module starts with an empty register: no
-- invented laptops, no invented costs. Only the capability is created.
INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('assets.view', 'View the asset register', 'عرض سجل الأصول', 'operations'),
  ('assets.manage', 'Register, edit and retire assets', 'تسجيل الأصول وتعديلها وإخراجها من الخدمة', 'operations'),
  ('maintenance.view', 'View maintenance requests', 'عرض طلبات الصيانة', 'operations'),
  ('maintenance.manage', 'Report, assign and complete maintenance', 'تسجيل طلبات الصيانة وإسنادها وإنجازها', 'operations');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('assets.view', 'assets.manage', 'maintenance.view', 'maintenance.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('registrar', 'accountant', 'transport_manager')
  AND p.code IN ('assets.view', 'maintenance.view', 'maintenance.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'student_affairs', 'hr_officer', 'attendance_officer', 'health_officer', 'librarian', 'admissions')
  AND p.code IN ('assets.view', 'maintenance.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('assets.view', 'maintenance.view');
