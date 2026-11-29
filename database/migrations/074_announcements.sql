-- Nizam School Management System
-- Migration 074: announcements at school scale, and the bilingual template
-- library that keeps them consistent.
--
-- "Post it on the group" is not a school communication record. It cannot say
-- who was told, whether the message was approved before it went out, or which
-- families have confirmed they read it. This module makes publication a
-- controlled transition and acknowledgement a stored fact.
--
--   announcement_templates        reusable AR/EN pairs per audience
--   announcements                 draft -> scheduled/published -> withdrawn
--   announcement_acknowledgements one row per reader who confirmed
--
-- A draft may be edited freely. Publishing requires a complete bilingual title
-- and body (both languages, because the school is bilingual by policy), stamps
-- the publisher and time, and cannot be undone: withdrawal is a separate,
-- reasoned transition that keeps the record. The reference is stable and never
-- reused.

CREATE TABLE IF NOT EXISTS announcement_templates (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code        VARCHAR(30) NOT NULL,
  name_en     VARCHAR(150) NOT NULL,
  name_ar     VARCHAR(150) NOT NULL,
  audience    ENUM('all','staff','students','guardians','classes') NOT NULL DEFAULT 'all',
  title_en    VARCHAR(200) NOT NULL,
  title_ar    VARCHAR(200) NOT NULL,
  body_en     TEXT NOT NULL,
  body_ar     TEXT NOT NULL,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_announcement_template_code (code),
  KEY idx_announcement_template_active (is_active, audience),
  CONSTRAINT fk_announcement_template_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS announcements (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference         VARCHAR(30) NOT NULL,
  template_id       INT UNSIGNED NULL,
  title_en          VARCHAR(200) NOT NULL,
  title_ar          VARCHAR(200) NOT NULL,
  body_en           TEXT NOT NULL,
  body_ar           TEXT NOT NULL,
  audience          ENUM('all','staff','students','guardians','classes') NOT NULL DEFAULT 'all',
  audience_class_id INT UNSIGNED NULL,
  priority          ENUM('normal','important','urgent') NOT NULL DEFAULT 'normal',
  status            ENUM('draft','scheduled','published','withdrawn') NOT NULL DEFAULT 'draft',
  publish_at        DATETIME NULL,
  expires_at        DATETIME NULL,
  published_by      INT UNSIGNED NULL,
  published_at      DATETIME NULL,
  withdrawn_by      INT UNSIGNED NULL,
  withdrawn_at      DATETIME NULL,
  withdraw_reason   VARCHAR(500) NULL,
  created_by        INT UNSIGNED NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_announcements_reference (reference),
  KEY idx_announcements_status_publish (status, publish_at),
  KEY idx_announcements_audience (audience, audience_class_id),
  KEY idx_announcements_template (template_id),
  CONSTRAINT fk_announcements_template
    FOREIGN KEY (template_id) REFERENCES announcement_templates(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_announcements_class
    FOREIGN KEY (audience_class_id) REFERENCES classes(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_announcements_publisher
    FOREIGN KEY (published_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_announcements_withdrawer
    FOREIGN KEY (withdrawn_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_announcements_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS announcement_acknowledgements (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  announcement_id INT UNSIGNED NOT NULL,
  user_id         INT UNSIGNED NOT NULL,
  acknowledged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_announcement_ack (announcement_id, user_id),
  KEY idx_announcement_ack_user (user_id, acknowledged_at),
  CONSTRAINT fk_announcement_ack_announcement
    FOREIGN KEY (announcement_id) REFERENCES announcements(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_announcement_ack_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('announcements.view', 'Read school announcements', 'قراءة إعلانات المدرسة', 'communication'),
  ('announcements.manage', 'Draft, publish and withdraw announcements', 'إعداد الإعلانات ونشرها وسحبها', 'communication'),
  ('announcements.templates', 'Maintain bilingual announcement templates', 'إدارة قوالب الإعلانات ثنائية اللغة', 'communication');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE p.code = 'announcements.view';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director', 'registrar', 'hr_officer')
  AND p.code = 'announcements.manage';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code = 'announcements.templates';
