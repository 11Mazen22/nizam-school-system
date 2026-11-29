-- Nizam School Management System
-- Migration 085: data ownership and the field-level data dictionary.
--
-- Every domain of school data must name a living owner, and every documented
-- field states its meaning, its sensitivity and its owner. No owner, meaning,
-- table or column is seeded here: the school names its own accountable people
-- and documents its own fields.
--
--   data_domains             a purposeful grouping of school data with a named
--                            owner (required), an optional custodian, a
--                            sensitivity class and review dates.
--   data_dictionary_fields   one row per physical table.column: bilingual
--                            meaning, sensitivity and optional field owner.
--                            The effective owner is the field owner when set,
--                            otherwise the domain owner. A table/column must
--                            really exist, and can be documented only once.
--
-- Permissions: data.manage.

CREATE TABLE IF NOT EXISTS data_domains (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code              VARCHAR(60) NOT NULL,
  name_en           VARCHAR(120) NOT NULL,
  name_ar           VARCHAR(120) NOT NULL,
  purpose           VARCHAR(500) NOT NULL,
  owner_user_id     INT UNSIGNED NOT NULL,
  custodian_user_id INT UNSIGNED NULL,
  sensitivity       ENUM('public','internal','confidential','restricted') NOT NULL,
  status            ENUM('active','retired') NOT NULL DEFAULT 'active',
  last_reviewed_on  DATE NULL,
  next_review_on    DATE NULL,
  created_by        INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  retired_by        INT UNSIGNED NULL,
  retired_at        DATETIME NULL,
  retire_reason     VARCHAR(500) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_data_domain_code (code),
  KEY idx_data_domain_status (status),
  CONSTRAINT fk_data_domain_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_data_domain_custodian FOREIGN KEY (custodian_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_data_domain_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_data_domain_retirer FOREIGN KEY (retired_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS data_dictionary_fields (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  domain_id     INT UNSIGNED NOT NULL,
  table_name    VARCHAR(64) NOT NULL,
  column_name   VARCHAR(64) NOT NULL,
  meaning_en    VARCHAR(500) NOT NULL,
  meaning_ar    VARCHAR(500) NOT NULL,
  sensitivity   ENUM('public','internal','confidential','restricted') NOT NULL,
  owner_user_id INT UNSIGNED NULL,
  notes         VARCHAR(500) NULL,
  created_by    INT UNSIGNED NULL,
  updated_by    INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_data_field_column (table_name, column_name),
  KEY idx_data_field_domain (domain_id),
  CONSTRAINT fk_data_field_domain FOREIGN KEY (domain_id) REFERENCES data_domains(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_data_field_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_data_field_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_data_field_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('data.manage', 'Manage data ownership and the data dictionary', 'إدارة ملكية البيانات وقاموس البيانات', 'data');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code = 'data.manage';
