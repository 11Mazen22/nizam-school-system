-- Nizam -- account recovery: printed recovery cards, forced password change,
-- session revocation, and the portable recovery console.
--
-- Why this exists: the previous recovery path required a server shell and a
-- PHP CLI, which the school manager does not have. A recovery card is a
-- physical credential the manager keeps; the database stores only a lookup
-- digest and a password_hash() of the card key, never the key itself.
--
-- session_epoch is bumped on every credential reset. A signed-in session
-- remembers the epoch it was created with; when the database epoch no longer
-- matches, that session is refused. This is what makes "all other sessions
-- were signed out" true even with file-backed sessions.
--
-- must_change_password marks an assisted (administrator-issued) temporary
-- password. The account cannot reach any other screen until it is replaced.

ALTER TABLE users
  ADD COLUMN session_epoch        INT UNSIGNED NOT NULL DEFAULT 0 AFTER locked_until,
  ADD COLUMN must_change_password TINYINT(1)   NOT NULL DEFAULT 0 AFTER session_epoch;

CREATE TABLE user_recovery_keys (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  key_prefix    VARCHAR(16)  NOT NULL,
  key_digest    CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  key_hash      VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  -- 1 while this is the account's single active card; NULL once revoked.
  -- The unique pair therefore permits any number of revoked rows but only
  -- one active card per account. MySQL treats NULLs as distinct in a unique
  -- index, which is exactly the behaviour this needs.
  active_slot   TINYINT UNSIGNED NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by    INT UNSIGNED NULL,
  expires_at    DATETIME NULL,
  revoked_at    DATETIME NULL,
  revoked_by    INT UNSIGNED NULL,
  last_used_at  DATETIME NULL,
  last_used_ip  VARCHAR(45) NULL,
  use_count     INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_recovery_keys_digest (key_digest),
  UNIQUE KEY uq_user_recovery_keys_active (user_id, active_slot),
  KEY idx_user_recovery_keys_user (user_id, revoked_at),
  CONSTRAINT chk_user_recovery_keys_slot CHECK (active_slot IS NULL OR active_slot = 1),
  CONSTRAINT fk_user_recovery_keys_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_user_recovery_keys_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_user_recovery_keys_revoker
    FOREIGN KEY (revoked_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- One-time bearer token for the portable recovery console's optional API
-- mode. Only a digest and a bcrypt hash are stored, exactly like the
-- administrator recovery code it replaces. A row is deliberately a single
-- slot: issuing a new console token revokes the previous one.
CREATE TABLE recovery_console_tokens (
  slot_id       TINYINT UNSIGNED NOT NULL DEFAULT 1,
  token_digest  CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  token_hash    VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  issued_at     DATETIME NOT NULL,
  expires_at    DATETIME NOT NULL,
  used_at       DATETIME NULL,
  PRIMARY KEY (slot_id),
  UNIQUE KEY uq_recovery_console_token_digest (token_digest),
  CONSTRAINT chk_recovery_console_single_slot CHECK (slot_id = 1)
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
