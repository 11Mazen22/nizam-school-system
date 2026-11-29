-- Nizam -- institutional source registry (REQ-26.1).
--
-- "Inventory every accessible source" is a question the school must answer,
-- not one the code can guess. This table is the place the answer is written
-- down: one row per place records live (the SIS export, a paper register, a
-- shared drive, an admissions spreadsheet), its owner, where it is, whether it
-- holds personal data, and the date it was last reviewed.
--
-- Deliberate limits:
--   * no source is seeded -- an empty register is honest, an invented one is
--     not;
--   * a source is retired, never deleted, so "we used to hold that" stays
--     answerable;
--   * a review is a dated fact; the register does not invent a review cycle.
--     The next review date is what the school wrote down, and may be empty.
--
-- Permissions: sources.view (read), sources.manage (record/review/retire).

CREATE TABLE IF NOT EXISTS institutional_sources (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name                VARCHAR(150) NOT NULL,
  kind                ENUM('sis','spreadsheet','paper_register','external_system','email_archive','shared_drive','other') NOT NULL,
  owner_name          VARCHAR(150) NOT NULL,
  location            VARCHAR(255) NOT NULL,
  contains_personal_data TINYINT(1) NOT NULL DEFAULT 0,
  data_categories     VARCHAR(300) NULL,
  access_method       VARCHAR(200) NULL,
  last_reviewed_on    DATE NOT NULL,
  next_review_on      DATE NULL,
  status              ENUM('active','retired') NOT NULL DEFAULT 'active',
  retired_on          DATE NULL,
  retired_reason      VARCHAR(500) NULL,
  notes               VARCHAR(1000) NULL,
  created_by          INT UNSIGNED NULL,
  created_at          DATETIME NOT NULL,
  updated_at          DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_institutional_source_name (name),
  KEY idx_institutional_source_status (status, last_reviewed_on),
  CONSTRAINT fk_institutional_source_creator FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('sources.view', 'View the institutional source registry', 'عرض سجل مصادر البيانات المؤسسية', 'data'),
  ('sources.manage', 'Record, review and retire institutional sources', 'تسجيل مصادر البيانات ومراجعتها وسحبها', 'data');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director', 'auditor')
  AND p.code = 'sources.view';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal')
  AND p.code = 'sources.manage';
