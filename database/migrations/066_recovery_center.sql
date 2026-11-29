-- Nizam -- standalone Admin Recovery Center audit and throttling records.
--
-- Migration 065 built the credential itself (user_recovery_keys) and the
-- application-side card flow. This migration adds what the standalone center
-- needs to be safe on its own:
--
--   * delivered_at lets the owner distinguish "the manager was shown this
--     replacement code" from "the rotation committed but the window closed
--     before the code was displayed". A reset never stores plaintext, so an
--     undelivered key is reissued by the owner instead of being recovered.
--   * recovery_events is an append-only security trail written by the
--     standalone tool. It records no code, no password and no raw address.
--   * recovery_attempts is the database-backed throttle, so closing and
--     reopening the browser does not reset a guessing budget.
--
-- The tool connects as a dedicated least-privilege account; see
-- resources/recovery-center/setup/grants-mysql.sql.

ALTER TABLE user_recovery_keys
  ADD COLUMN delivered_at DATETIME NULL AFTER last_used_at;

CREATE TABLE recovery_events (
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
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE recovery_attempts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip_hash      CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  succeeded    TINYINT(1) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_recovery_attempts_window (ip_hash, attempted_at)
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- The shared application account reads the trail; only the recovery tool
-- and owners write it. RLS is PostgreSQL-only; see the pg twin.
