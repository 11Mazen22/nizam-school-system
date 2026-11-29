-- Nizam School Management System
-- Migration 072: gate operations -- authorized pickup, confidential pickup
-- restrictions, and departure records.
--
-- What a school must be able to answer at 13:30 with a stranger at the gate:
--   * may this person collect this learner, today, under a recorded authority?
--   * is there a custody restriction on this learner that must be honoured?
--   * who released the learner, at what time, and on what basis?
--
-- Free-text notes cannot answer any of those. So:
--
--   pickup_authorizations     named persons, with relationship, identity
--                             document, effective dates and revocation
--   student_pickup_flags      one confidentiality flag per learner plus a note
--                             only senior staff may read
--   student_departures        one append-only row per release, naming the basis
--                             (a specific authorization, the primary guardian,
--                             or a documented exceptional approval)
--
-- confidentiality: the flag is visible to gate staff as "restricted, contact the
-- office" -- the note explaining a custody order is NOT shown at the gate. That
-- is why the note lives in its own table rather than on `students`.

CREATE TABLE IF NOT EXISTS pickup_authorizations (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id     INT UNSIGNED NOT NULL,
  guardian_id    INT UNSIGNED NULL,
  person_name    VARCHAR(150) NOT NULL,
  relationship   VARCHAR(60) NOT NULL,
  id_document    VARCHAR(60) NULL,
  phone          VARCHAR(40) NULL,
  effective_from DATE NOT NULL,
  effective_to   DATE NULL,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  revoked_at     DATETIME NULL,
  revoked_by     INT UNSIGNED NULL,
  revoke_reason  VARCHAR(500) NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pickup_auth_student (student_id, is_active),
  KEY idx_pickup_auth_document (student_id, id_document),
  CONSTRAINT fk_pickup_auth_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_pickup_auth_guardian
    FOREIGN KEY (guardian_id) REFERENCES guardians(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_pickup_auth_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_pickup_auth_revoker
    FOREIGN KEY (revoked_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_pickup_flags (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id       INT UNSIGNED NOT NULL,
  is_restricted    TINYINT(1) NOT NULL DEFAULT 0,
  confidential_note VARCHAR(1000) NULL COMMENT 'legal/custody detail -- never shown at the gate',
  effective_from   DATE NULL,
  effective_to     DATE NULL,
  updated_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pickup_flag_student (student_id),
  CONSTRAINT fk_pickup_flag_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_pickup_flag_updater
    FOREIGN KEY (updated_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_departures (
  id                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id             INT UNSIGNED NOT NULL,
  academic_year_id       INT UNSIGNED NULL,
  attendance_record_id   INT UNSIGNED NULL,
  departed_at            DATETIME NOT NULL,
  released_to_name       VARCHAR(150) NOT NULL,
  relationship           VARCHAR(60) NULL,
  id_document            VARCHAR(60) NULL,
  pickup_authorization_id INT UNSIGNED NULL,
  basis                  ENUM('authorization','guardian','exceptional') NOT NULL DEFAULT 'authorization',
  reason                 VARCHAR(500) NULL COMMENT 'required for an exceptional release',
  gate_staff_id          INT UNSIGNED NULL,
  notes                  VARCHAR(500) NULL,
  created_at             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_departure_student (student_id, departed_at),
  KEY idx_departure_day (departed_at),
  CONSTRAINT fk_departure_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_departure_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_departure_attendance
    FOREIGN KEY (attendance_record_id) REFERENCES attendance_records(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_departure_authorization
    FOREIGN KEY (pickup_authorization_id) REFERENCES pickup_authorizations(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_departure_staff
    FOREIGN KEY (gate_staff_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('gate.view', 'View the gate board and pickup authorizations', 'عرض لوحة البوابة وتفويضات الاستلام', 'operations'),
  ('gate.manage', 'Release learners and record departures', 'تسليم الطلاب وتسجيل المغادرة', 'operations'),
  ('pickup.manage', 'Manage pickup authorizations and restrictions', 'إدارة تفويضات الاستلام والقيود', 'operations');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner')
  AND p.code IN ('gate.view', 'gate.manage', 'pickup.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('principal', 'director', 'student_affairs', 'registrar')
  AND p.code IN ('gate.view', 'gate.manage', 'pickup.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'attendance_officer', 'teacher', 'class_teacher', 'health_officer', 'transport_manager', 'admissions')
  AND p.code IN ('gate.view', 'gate.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code = 'gate.view';
