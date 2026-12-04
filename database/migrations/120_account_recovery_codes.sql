-- Nizam -- member-held recovery codes (migration 120).
--
-- Until now a member's only self-service factor was the printed Recovery
-- Card: a single long key kept in a drawer. This adds the ordinary thing a
-- person expects from a school platform -- a set of one-time codes they keep
-- themselves, each usable exactly once, with a visible count of what is left.
--
-- Rules, matching the rest of the credential architecture:
--
--   * Only a SHA-256 lookup digest is stored. An 80-bit random code needs no
--     slow password hash, and a digest is enough to find it without ever
--     keeping the plaintext. The plaintext set is shown once, at the moment
--     it is generated, and is never returned again, not even to an
--     administrator.
--   * Redemption is a single conditional UPDATE (`used_at IS NULL AND
--     revoked_at IS NULL`), so two concurrent attempts cannot both succeed.
--   * Issuing a new set revokes the unused codes of the previous set in the
--     same transaction; a used code's history is never rewritten.
--   * A code is bound to its account by user_id and can only reset that
--     account.
--
-- The codes are account-recovery codes. TOTP backup codes live in
-- mfa_recovery_codes and keep their own purpose.

CREATE TABLE IF NOT EXISTS account_recovery_codes (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED NOT NULL,
  batch        CHAR(32) NOT NULL,
  position     TINYINT UNSIGNED NOT NULL,
  code_digest  CHAR(64) NOT NULL,
  created_by   INT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at   DATETIME NOT NULL,
  used_at      DATETIME NULL,
  used_ip      VARCHAR(45) NULL,
  revoked_at   DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_recovery_code_digest (code_digest),
  KEY idx_recovery_code_user (user_id, used_at, revoked_at),
  KEY idx_recovery_code_expiry (expires_at),
  CONSTRAINT fk_recovery_code_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_recovery_code_creator FOREIGN KEY (created_by)
    REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
