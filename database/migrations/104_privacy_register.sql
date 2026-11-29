-- Nizam -- privacy register: consent, data-subject requests, breaches (REQ-18.6).
--
-- Egypt's Personal Data Protection Law 151/2020 and its Executive Regulations
-- (Minister of Communications and IT Decree 816/2025, Official Gazette 1 Nov
-- 2025, in force 2 Nov 2025) require a controller to keep:
--
--   * a secured register of consent: the subject, the purpose, the date, the
--     form it was given in, and the scope of use;
--   * a mechanism for access, correction, erasure, restriction, objection and
--     withdrawal of consent, with a record of what was asked and whether it
--     was done;
--   * a record of a personal-data breach, the aware-at time, the notification
--     to the regulator and the notification to the data subject;
--   * the guardian's explicit consent for a child's data.
--
-- The obligation-to-control mapping is docs/privacy-pdpl-mapping.md; it is
-- pending the school's legal review and makes no claim of compliance.
--
-- This migration stores those facts. It does not invent a retention period, a
-- licence number, or a legal opinion: those are institutional inputs recorded
-- elsewhere. No row is ever deleted -- withdrawal, refusal and closure are
-- dated facts on the row, because "we erased the request" is not a defence.
--
-- Permissions: privacy.view (read the register), privacy.manage (record).

CREATE TABLE IF NOT EXISTS privacy_consents (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  subject_type       ENUM('student','guardian','staff') NOT NULL,
  subject_id         INT UNSIGNED NOT NULL,
  purpose            VARCHAR(120) NOT NULL,
  lawful_basis       ENUM('consent','contract','legal_obligation','vital_interest','public_task','legitimate_interest') NOT NULL,
  scope              VARCHAR(500) NOT NULL,
  form               ENUM('paper','electronic') NOT NULL,
  reference          VARCHAR(120) NOT NULL COMMENT 'the signed form or electronic record this row evidences',
  guardian_reference VARCHAR(120) NULL COMMENT 'required when the subject is a child',
  granted_on         DATE NOT NULL,
  expires_on         DATE NULL,
  withdrawn_on       DATE NULL,
  withdrawn_reason   VARCHAR(500) NULL,
  recorded_by        INT UNSIGNED NULL,
  created_at         DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_privacy_consent_subject (subject_type, subject_id, purpose),
  KEY idx_privacy_consent_withdrawn (withdrawn_on),
  CONSTRAINT fk_privacy_consent_recorder FOREIGN KEY (recorded_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS privacy_requests (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference      VARCHAR(30) NOT NULL,
  subject_type   ENUM('student','guardian','staff') NOT NULL,
  subject_id     INT UNSIGNED NOT NULL,
  kind           ENUM('access','correction','erasure','restrict','object','withdraw_consent') NOT NULL,
  consent_id     INT UNSIGNED NULL COMMENT 'set when the request concerns one consent record',
  details        VARCHAR(1000) NOT NULL,
  status         ENUM('received','verified','fulfilled','refused') NOT NULL DEFAULT 'received',
  received_on    DATE NOT NULL,
  verified_on    DATE NULL,
  verification_note VARCHAR(500) NULL COMMENT 'how the requester identity was checked',
  decided_on     DATE NULL,
  decided_by     INT UNSIGNED NULL,
  decision_note  VARCHAR(1000) NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_privacy_request_reference (reference),
  KEY idx_privacy_request_subject (subject_type, subject_id),
  KEY idx_privacy_request_status (status, received_on),
  KEY idx_privacy_request_consent (consent_id),
  CONSTRAINT fk_privacy_request_consent FOREIGN KEY (consent_id) REFERENCES privacy_consents(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_privacy_request_decider FOREIGN KEY (decided_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_privacy_request_creator FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS privacy_incidents (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference             VARCHAR(30) NOT NULL,
  discovered_at         DATETIME NOT NULL,
  description           VARCHAR(1000) NOT NULL,
  categories_affected   VARCHAR(300) NOT NULL,
  estimated_records     INT UNSIGNED NULL,
  containment           VARCHAR(1000) NULL,
  contained_at          DATETIME NULL,
  status                ENUM('open','contained','closed') NOT NULL DEFAULT 'open',
  notified_center_at    DATETIME NULL,
  notified_subjects_at  DATETIME NULL,
  created_by            INT UNSIGNED NULL,
  created_at            DATETIME NOT NULL,
  closed_at             DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_privacy_incident_reference (reference),
  KEY idx_privacy_incident_status (status, discovered_at),
  CONSTRAINT fk_privacy_incident_creator FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('privacy.view', 'View the privacy register', 'عرض سجل الخصوصية', 'privacy'),
  ('privacy.manage', 'Record consents, requests and breaches', 'تسجيل الموافقات وطلبات أصحاب البيانات والحوادث', 'privacy');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director', 'auditor')
  AND p.code = 'privacy.view';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal')
  AND p.code = 'privacy.manage';
