-- Nizam School Management System
-- Migration 079: safety inspections, checklists and findings.
--
-- The school records the checklist it actually uses; the system does not seed
-- a checklist or invent an inspection schedule. An inspection has a dated
-- checklist, findings raised from failed checks, a correction, and an
-- independent verification. Closure is refused while any finding is open or
-- merely corrected.
--
--   safety_inspections  one dated inspection of one area, open -> closed
--   safety_check_items  the checklist line and its result
--   safety_findings     open -> corrected -> verified
--
-- Permissions: safety.view, safety.manage, safety.verify.

CREATE TABLE IF NOT EXISTS safety_inspections (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference     VARCHAR(20) NOT NULL,
  area          ENUM('buildings','classrooms','laboratories','playground','transport','kitchen','electrical','fire_safety','water','other') NOT NULL,
  inspected_on  DATE NOT NULL,
  inspector_id  INT UNSIGNED NULL,
  summary       TEXT NULL,
  status        ENUM('open','closed') NOT NULL DEFAULT 'open',
  closed_by     INT UNSIGNED NULL,
  closed_at     DATETIME NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_safety_inspections_reference (reference),
  KEY idx_safety_inspections_area (area, inspected_on),
  KEY idx_safety_inspections_status (status, inspected_on),
  CONSTRAINT fk_safety_inspections_inspector
    FOREIGN KEY (inspector_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_safety_inspections_closer
    FOREIGN KEY (closed_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_safety_inspections_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS safety_check_items (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  inspection_id INT UNSIGNED NOT NULL,
  label         VARCHAR(190) NOT NULL,
  result        ENUM('pass','fail','na') NOT NULL,
  note          VARCHAR(500) NULL,
  sort_order    INT NOT NULL DEFAULT 0,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_safety_check_items_inspection (inspection_id, sort_order, id),
  CONSTRAINT fk_safety_check_items_inspection
    FOREIGN KEY (inspection_id) REFERENCES safety_inspections(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS safety_findings (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  inspection_id    INT UNSIGNED NOT NULL,
  check_item_id    INT UNSIGNED NULL,
  severity         ENUM('low','medium','high','critical') NOT NULL,
  description      TEXT NOT NULL,
  corrective_action TEXT NULL,
  due_on           DATE NULL,
  status           ENUM('open','corrected','verified') NOT NULL DEFAULT 'open',
  corrected_by     INT UNSIGNED NULL,
  corrected_at     DATETIME NULL,
  correction_note  TEXT NULL,
  verified_by      INT UNSIGNED NULL,
  verified_at      DATETIME NULL,
  verification_note TEXT NULL,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_safety_findings_inspection (inspection_id, status),
  KEY idx_safety_findings_severity (severity, status),
  CONSTRAINT fk_safety_findings_inspection
    FOREIGN KEY (inspection_id) REFERENCES safety_inspections(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_safety_findings_check
    FOREIGN KEY (check_item_id) REFERENCES safety_check_items(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_safety_findings_corrector
    FOREIGN KEY (corrected_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_safety_findings_verifier
    FOREIGN KEY (verified_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_safety_findings_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('safety.view', 'View safety inspections and findings', 'عرض عمليات تفتيش السلامة والملاحظات', 'safety'),
  ('safety.manage', 'Record inspections, checklist items and findings', 'تسجيل عمليات التفتيش وقوائم الفحص والملاحظات', 'safety'),
  ('safety.verify', 'Verify corrections and close inspections', 'التحقق من التصحيحات وإتمام التفتيش', 'safety');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('safety.view', 'safety.manage', 'safety.verify');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'health_officer', 'student_affairs', 'transport_manager', 'registrar')
  AND p.code IN ('safety.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('health_officer', 'student_affairs', 'transport_manager')
  AND p.code IN ('safety.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('safety.view');
