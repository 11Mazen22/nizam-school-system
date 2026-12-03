-- Nizam -- school-only account lifecycle: first-time activation and
-- administrator-issued recovery codes that never carry a password.
--
-- A school account is not a public registration. It is created from an
-- authoritative person record (teacher, student or guardian) by an authorised
-- administrator, and the account holder chooses their own password. This
-- migration adds the two pieces that make that possible without e-mail:
--
--   users.activated_at
--       NULL means "provisioned but not activated". The account exists (the
--       person and the explicit link do), but it cannot sign in until the
--       holder redeems a single-use activation code and picks a password.
--       Every pre-existing account is backfilled to its creation time, so an
--       upgrade never locks a working user out.
--
--   account_activation_tokens
--       One active code per (account, purpose). Only a SHA-256 lookup digest
--       and a password_hash() of the code are stored -- never the code.
--       A code is single-use, expires, carries a small attempt counter, and
--       is revoked when a newer one is issued. The plaintext code is shown
--       exactly once, to the administrator who issues it, for offline
--       hand-over; it is not a password and cannot be used to sign in.
--
-- No SMTP dependency and no recovery secret in a URL, a log or an e-mail.

ALTER TABLE users
  ADD COLUMN activated_at DATETIME NULL AFTER created_at;

-- Existing accounts have already chosen a password. Backfill the fact rather
-- than inventing an activation step for people who are working today.
--
-- The default matters for two reasons: an upgrade, a restore or a fixture
-- that inserts a user row directly keeps the legacy "already activated"
-- meaning, while the application's own provisioning path always writes NULL
-- explicitly for a pending account.
ALTER TABLE users
  MODIFY COLUMN activated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP;

UPDATE users SET activated_at = COALESCE(created_at, NOW()) WHERE activated_at IS NULL;

CREATE TABLE IF NOT EXISTS account_activation_tokens (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  purpose       ENUM('activation','recovery') NOT NULL,
  code_prefix   VARCHAR(16) NOT NULL,
  code_digest   CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  code_hash     VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  -- 1 while this is the single active code for this account+purpose; NULL
  -- once used or revoked. MySQL treats NULLs as distinct in a unique index,
  -- so any number of spent rows may coexist with one active row.
  active_slot   TINYINT UNSIGNED NULL DEFAULT 1,
  attempts      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  issued_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at    DATETIME NOT NULL,
  used_at       DATETIME NULL,
  used_ip       VARCHAR(45) NULL,
  created_by    INT UNSIGNED NULL,
  revoked_at    DATETIME NULL,
  revoked_by    INT UNSIGNED NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_activation_code_digest (code_digest),
  UNIQUE KEY uq_activation_active (user_id, purpose, active_slot),
  KEY idx_activation_user (user_id, purpose, used_at),
  KEY idx_activation_expiry (expires_at, used_at),
  CONSTRAINT chk_activation_slot CHECK (active_slot IS NULL OR active_slot = 1),
  CONSTRAINT fk_activation_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_activation_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_activation_revoker
    FOREIGN KEY (revoked_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
