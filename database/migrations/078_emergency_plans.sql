-- Nizam School Management System
-- Migration 078: emergency plans and drills.
--
-- The requirement is to record the school's approved emergency plans and the
-- drills that exercised them. Nothing is invented: there is no seeded plan,
-- procedure or schedule. A plan is a controlled document with a named
-- approver, a version, an optional review date, and a reasoned retirement.
-- A drill is evidence: it can only be recorded against an approved plan, it
-- cannot be dated in the future, and a partial or aborted drill must say what
-- went wrong.
--
--   emergency_plans   controlled plan, draft -> approved -> retired
--   emergency_drills  one exercise of an approved plan
--
-- Permissions: emergency.view, emergency.manage, emergency.approve.

CREATE TABLE IF NOT EXISTS emergency_plans (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference      VARCHAR(20) NOT NULL,
  plan_type      ENUM('fire','earthquake','evacuation','lockdown','medical','flood','other') NOT NULL,
  title          VARCHAR(190) NOT NULL,
  scope          VARCHAR(500) NULL,
  version        INT UNSIGNED NOT NULL DEFAULT 1,
  summary        TEXT NULL,
  status         ENUM('draft','approved','retired') NOT NULL DEFAULT 'draft',
  next_review_on DATE NULL,
  approved_by    INT UNSIGNED NULL,
  approved_at    DATETIME NULL,
  retired_by     INT UNSIGNED NULL,
  retired_at     DATETIME NULL,
  retire_reason  VARCHAR(500) NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_emergency_plans_reference (reference),
  KEY idx_emergency_plans_status (status, next_review_on),
  KEY idx_emergency_plans_type (plan_type, status),
  CONSTRAINT fk_emergency_plans_approver
    FOREIGN KEY (approved_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_emergency_plans_retirer
    FOREIGN KEY (retired_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_emergency_plans_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS emergency_drills (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_id          INT UNSIGNED NOT NULL,
  drilled_on       DATE NOT NULL,
  outcome          ENUM('completed','partial','aborted') NOT NULL,
  duration_minutes INT UNSIGNED NULL,
  participants     INT UNSIGNED NULL,
  zones            VARCHAR(500) NULL,
  findings         TEXT NULL,
  follow_up        VARCHAR(2000) NULL,
  conducted_by     INT UNSIGNED NULL,
  recorded_by      INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_emergency_drills_plan (plan_id, drilled_on),
  CONSTRAINT fk_emergency_drills_plan
    FOREIGN KEY (plan_id) REFERENCES emergency_plans(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_emergency_drills_conductor
    FOREIGN KEY (conducted_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_emergency_drills_recorder
    FOREIGN KEY (recorded_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('emergency.view', 'View emergency plans and drill records', 'عرض خطط الطوارئ وسجلات التدريبات', 'safety'),
  ('emergency.manage', 'Draft emergency plans and record drills', 'إعداد خطط الطوارئ وتسجيل التدريبات', 'safety'),
  ('emergency.approve', 'Approve and retire emergency plans', 'اعتماد خطط الطوارئ وإنهاء العمل بها', 'safety');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('emergency.view', 'emergency.manage', 'emergency.approve');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'health_officer', 'student_affairs', 'transport_manager', 'registrar')
  AND p.code IN ('emergency.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('health_officer', 'student_affairs', 'transport_manager')
  AND p.code IN ('emergency.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('emergency.view');
