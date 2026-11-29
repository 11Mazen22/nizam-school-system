-- Nizam School Management System
-- Migration 084: retention policy, legal hold and disposal.
--
-- The school states its own retention periods and their authority. No period
-- is assumed, and nothing here can dispose of academic, financial, HR or audit
-- records: only the transient technical record classes listed in
-- RetentionService::DISPOSABLE are eligible, and only through a two-officer
-- decision.
--
--   retention_policies      one row per disposable record class, with the
--                           school's own retention value, unit and written
--                           basis (authority/policy reference).
--   legal_holds             a hold on one record class or on every class,
--                           placed and released by named officers with a
--                           written reason. While a hold covers a class,
--                           nothing in it may be disposed of.
--   retention_dispositions  a disposal run: the cutoff it computed from the
--                           policy, the number of eligible rows, and the
--                           second officer's decision. Execution deletes only
--                           rows older than the cutoff, inside one locked
--                           transaction, and records the number actually
--                           removed.
--
-- Permissions: records.manage (policies, holds, preparing a disposal) and
-- records.approve (deciding a disposal).

CREATE TABLE IF NOT EXISTS retention_policies (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  domain           VARCHAR(60) NOT NULL,
  label            VARCHAR(120) NOT NULL,
  retention_value  SMALLINT UNSIGNED NOT NULL,
  retention_unit   ENUM('days','months','years') NOT NULL,
  basis            VARCHAR(500) NOT NULL,
  status           ENUM('active','retired') NOT NULL DEFAULT 'active',
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  retired_by       INT UNSIGNED NULL,
  retired_at       DATETIME NULL,
  retire_reason    VARCHAR(500) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_retention_domain (domain),
  KEY idx_retention_status (status),
  CONSTRAINT fk_retention_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_retention_retirer FOREIGN KEY (retired_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS legal_holds (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  domain               VARCHAR(60) NULL,
  reason               VARCHAR(500) NOT NULL,
  authority_reference  VARCHAR(200) NULL,
  status               ENUM('active','released') NOT NULL DEFAULT 'active',
  placed_by            INT UNSIGNED NULL,
  placed_at            DATETIME NOT NULL,
  released_by          INT UNSIGNED NULL,
  released_at          DATETIME NULL,
  release_reason       VARCHAR(500) NULL,
  PRIMARY KEY (id),
  KEY idx_legal_holds_domain (domain, status),
  KEY idx_legal_holds_status (status, placed_at),
  CONSTRAINT fk_legal_hold_placer FOREIGN KEY (placed_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_legal_hold_releaser FOREIGN KEY (released_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS retention_dispositions (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  policy_id       INT UNSIGNED NOT NULL,
  domain          VARCHAR(60) NOT NULL,
  cutoff_date     DATE NOT NULL,
  eligible_count  INT UNSIGNED NOT NULL,
  status          ENUM('pending','completed','rejected') NOT NULL DEFAULT 'pending',
  requested_by    INT UNSIGNED NULL,
  requested_at    DATETIME NOT NULL,
  decided_by      INT UNSIGNED NULL,
  decided_at      DATETIME NULL,
  decision_note   VARCHAR(500) NULL,
  disposed_count  INT UNSIGNED NULL,
  executed_at     DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_dispositions_policy (policy_id, status),
  KEY idx_dispositions_status (status, requested_at),
  CONSTRAINT fk_disposition_policy FOREIGN KEY (policy_id) REFERENCES retention_policies(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_disposition_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_disposition_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('records.manage', 'Manage retention policies and legal holds', 'إدارة سياسات الاحتفاظ والحجز القانوني', 'records'),
  ('records.approve', 'Approve retention disposals', 'اعتماد إتلاف السجلات', 'records');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('records.manage', 'records.approve');
