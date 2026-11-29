-- Nizam School Management System
-- Migration 082: visits, trips and activities with guardian consent.
--
-- A trip is a planned outing with a named lead, a real start and end, and a
-- participant list. Each participant is invited, then a linked guardian either
-- consents or declines; a withdrawal is reasoned. The school does not seed a
-- trip, a destination or a consent.
--
--   trips                 planned -> approved -> completed
--                         planned | approved -> cancelled (reason required)
--   trip_participants     invited -> consented | declined -> withdrawn
--
-- A trip cannot complete while any participant is still merely invited, and
-- must have at least one consented participant.
--
-- Permissions: trips.view, trips.manage, trips.approve.

CREATE TABLE IF NOT EXISTS trips (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference      VARCHAR(20) NOT NULL,
  title          VARCHAR(190) NOT NULL,
  destination    VARCHAR(190) NOT NULL,
  purpose        TEXT NULL,
  starts_at      DATETIME NOT NULL,
  ends_at        DATETIME NOT NULL,
  lead_user_id   INT UNSIGNED NULL,
  cost_per_student DECIMAL(10,2) NULL,
  status         ENUM('planned','approved','completed','cancelled') NOT NULL DEFAULT 'planned',
  approved_by    INT UNSIGNED NULL,
  approved_at    DATETIME NULL,
  completed_at   DATETIME NULL,
  completed_by   INT UNSIGNED NULL,
  cancellation_reason VARCHAR(500) NULL,
  cancelled_by   INT UNSIGNED NULL,
  cancelled_at   DATETIME NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_trips_reference (reference),
  KEY idx_trips_status (status, starts_at),
  KEY idx_trips_lead (lead_user_id),
  CONSTRAINT fk_trips_lead
    FOREIGN KEY (lead_user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_trips_approver
    FOREIGN KEY (approved_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_trips_completer
    FOREIGN KEY (completed_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_trips_canceller
    FOREIGN KEY (cancelled_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_trips_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS trip_participants (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  trip_id       INT UNSIGNED NOT NULL,
  student_id    INT UNSIGNED NOT NULL,
  status        ENUM('invited','consented','declined','withdrawn') NOT NULL DEFAULT 'invited',
  guardian_id   INT UNSIGNED NULL,
  decided_at    DATETIME NULL,
  decided_by    INT UNSIGNED NULL,
  decision_note VARCHAR(500) NULL,
  medical_note  VARCHAR(1000) NULL,
  withdrawal_reason VARCHAR(500) NULL,
  created_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_trip_participant (trip_id, student_id),
  KEY idx_trip_participants_status (trip_id, status),
  CONSTRAINT fk_trip_participants_trip
    FOREIGN KEY (trip_id) REFERENCES trips(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_trip_participants_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_trip_participants_guardian
    FOREIGN KEY (guardian_id) REFERENCES guardians(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_trip_participants_actor
    FOREIGN KEY (decided_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_trip_participants_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('trips.view', 'View trips, activities and participant consent', 'عرض الرحلات والأنشطة وموافقات المشاركين', 'trips'),
  ('trips.manage', 'Plan trips and record guardian decisions', 'تخطيط الرحلات وتسجيل قرارات أولياء الأمور', 'trips'),
  ('trips.approve', 'Approve, complete and cancel trips', 'اعتماد الرحلات وإتمامها وإلغاؤها', 'trips');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('trips.view', 'trips.manage', 'trips.approve');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'student_affairs', 'transport_manager', 'registrar', 'health_officer')
  AND p.code IN ('trips.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('student_affairs', 'transport_manager')
  AND p.code IN ('trips.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('trips.view');
