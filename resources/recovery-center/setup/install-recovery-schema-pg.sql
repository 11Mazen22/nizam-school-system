-- Nizam -- standalone Recovery Center schema (PostgreSQL).
--
-- Normal installation is to run the application's migrations 065 and 066.
-- Use this file only for a database that has neither. Re-running is safe.

ALTER TABLE users ADD COLUMN IF NOT EXISTS session_epoch INTEGER NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN IF NOT EXISTS must_change_password BOOLEAN NOT NULL DEFAULT FALSE;

CREATE TABLE IF NOT EXISTS user_recovery_keys (
  id            INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  user_id       INTEGER NOT NULL,
  key_prefix    VARCHAR(16) NOT NULL,
  key_digest    CHAR(64) NOT NULL UNIQUE,
  key_hash      VARCHAR(255) NOT NULL,
  active_slot   SMALLINT NULL DEFAULT 1,
  created_at    TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by    INTEGER NULL,
  expires_at    TIMESTAMPTZ NULL,
  revoked_at    TIMESTAMPTZ NULL,
  revoked_by    INTEGER NULL,
  last_used_at  TIMESTAMPTZ NULL,
  last_used_ip  VARCHAR(45) NULL,
  use_count     INTEGER NOT NULL DEFAULT 0,
  delivered_at  TIMESTAMPTZ NULL,
  CONSTRAINT uq_user_recovery_keys_active UNIQUE (user_id, active_slot),
  CONSTRAINT chk_user_recovery_keys_slot CHECK (active_slot IS NULL OR active_slot = 1),
  CONSTRAINT fk_user_recovery_keys_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_user_recovery_keys_creator
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_user_recovery_keys_revoker
    FOREIGN KEY (revoked_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
);

ALTER TABLE user_recovery_keys ADD COLUMN IF NOT EXISTS delivered_at TIMESTAMPTZ NULL;

CREATE INDEX IF NOT EXISTS idx_user_recovery_keys_user
  ON user_recovery_keys (user_id, revoked_at);

CREATE TABLE IF NOT EXISTS recovery_events (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  event_type    VARCHAR(40) NOT NULL,
  user_id       INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  key_prefix    VARCHAR(16) NULL,
  success       BOOLEAN NOT NULL DEFAULT TRUE,
  ip_hash       CHAR(64) NULL,
  reference     CHAR(32) NOT NULL,
  tool_version  VARCHAR(20) NOT NULL,
  created_at    TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_recovery_events_type_time
  ON recovery_events (event_type, created_at);
CREATE INDEX IF NOT EXISTS idx_recovery_events_user_time
  ON recovery_events (user_id, created_at);

CREATE TABLE IF NOT EXISTS recovery_attempts (
  id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  ip_hash      CHAR(64) NOT NULL,
  succeeded    BOOLEAN NOT NULL,
  attempted_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_recovery_attempts_window
  ON recovery_attempts (ip_hash, attempted_at);
