-- Nizam -- standalone Recovery Center schema (MySQL / MariaDB).
--
-- Use this file only when the school database was NOT updated by the main
-- application's migrations 065 and 066. The normal installation is:
--
--   1. update the school program (migrations 065 and 066 run automatically);
--   2. run setup/install.php to create the restricted database account.
--
-- Run this file as a database administrator:
--
--   mysql -h 127.0.0.1 -u root -p nizam < install-recovery-schema.sql
--
-- It never drops a table and never touches an account row. Re-running it is
-- safe.

-- 065: two account columns the recovery flow needs.
SET @db := DATABASE();

SET @sql := (
  SELECT IF(
    COUNT(*) = 0,
    'ALTER TABLE users ADD COLUMN session_epoch INT UNSIGNED NOT NULL DEFAULT 0 AFTER locked_until',
    'DO 0'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'users' AND COLUMN_NAME = 'session_epoch'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (
  SELECT IF(
    COUNT(*) = 0,
    'ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER session_epoch',
    'DO 0'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'users' AND COLUMN_NAME = 'must_change_password'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS user_recovery_keys (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  key_prefix    VARCHAR(16)  NOT NULL,
  key_digest    CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  key_hash      VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  active_slot   TINYINT UNSIGNED NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by    INT UNSIGNED NULL,
  expires_at    DATETIME NULL,
  revoked_at    DATETIME NULL,
  revoked_by    INT UNSIGNED NULL,
  last_used_at  DATETIME NULL,
  last_used_ip  VARCHAR(45) NULL,
  use_count     INT UNSIGNED NOT NULL DEFAULT 0,
  delivered_at  DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_recovery_keys_digest (key_digest),
  UNIQUE KEY uq_user_recovery_keys_active (user_id, active_slot),
  KEY idx_user_recovery_keys_user (user_id, revoked_at),
  CONSTRAINT chk_user_recovery_keys_slot CHECK (active_slot IS NULL OR active_slot = 1),
  CONSTRAINT fk_user_recovery_keys_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_user_recovery_keys_creator
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_user_recovery_keys_revoker
    FOREIGN KEY (revoked_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 066: delivery marker for keys minted by an update that has not run 066 yet.
SET @sql := (
  SELECT IF(
    COUNT(*) = 0,
    'ALTER TABLE user_recovery_keys ADD COLUMN delivered_at DATETIME NULL AFTER last_used_at',
    'DO 0'
  )
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'user_recovery_keys' AND COLUMN_NAME = 'delivered_at'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS recovery_events (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_type    VARCHAR(40)  NOT NULL,
  user_id       INT UNSIGNED NULL,
  key_prefix    VARCHAR(16)  NULL,
  success       TINYINT(1)   NOT NULL DEFAULT 1,
  ip_hash       CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  reference     CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  tool_version  VARCHAR(20)  NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_recovery_events_type_time (event_type, created_at),
  KEY idx_recovery_events_user_time (user_id, created_at),
  CONSTRAINT fk_recovery_events_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recovery_attempts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip_hash      CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  succeeded    TINYINT(1) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_recovery_attempts_window (ip_hash, attempted_at)
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
