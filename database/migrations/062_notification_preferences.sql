-- Nizam School Management System
-- Migration 062: per-user notification preferences.
--
-- The notification centre has categories but no way for a person to say "stop
-- sending me academic reminders". Without that, the only options are noise or
-- muting the whole channel -- and a muted channel hides safeguarding and
-- system notices too. This table records a person's own choice, per category.
--
-- `system` is deliberately not mutable: those rows carry account, security and
-- operational notices that must not be silenceable by the recipient. The
-- service enforces that rule as well; the table stores whatever was chosen so
-- the choice stays visible and auditable.
--
-- Additive only. No existing notification row is altered or deleted, and a
-- user with no rows is treated as "everything enabled".

CREATE TABLE notification_preferences (
  user_id    INT UNSIGNED NOT NULL,
  category   VARCHAR(50) NOT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, category),
  CONSTRAINT fk_notification_preference_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
