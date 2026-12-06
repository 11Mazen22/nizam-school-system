-- Nizam -- transactional e-mail delivery and e-mail password reset (125).
--
-- Two concerns share one migration because they are one journey: a member
-- who forgot their password receives a single-use reset link by e-mail, and
-- every transactional message (reset, confirmation, activation invitation,
-- recovery-code notice) is delivered through one auditable outbox.
--
-- Rules:
--
--   * password_reset_tokens stores only a SHA-256 digest of a 256-bit random
--     token. Consumption is one conditional UPDATE (`used_at IS NULL AND
--     revoked_at IS NULL AND expires_at > NOW()`), so two concurrent
--     submissions cannot both reset the account.
--   * Issuing a new link revokes the account's unused links, so an older
--     e-mail stops working the moment a newer one is requested.
--   * email_outbox records one row per intended message with an optional
--     idempotency key; a retried request reuses the row instead of sending a
--     duplicate. Failed provider calls stay queued with a backoff and are
--     retried by bin/email-outbox.php.
--   * Bodies are the rendered message. Nothing secret (passwords, plaintext
--     recovery codes, reset tokens) is ever rendered into a stored body.
--
-- users.email already exists (migration 015); email_verified_at records when
-- the school confirmed the address, so delivery policy can distinguish the
-- two states without a second e-mail column.

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  token_digest  CHAR(64) NOT NULL,
  requested_ip  VARCHAR(45) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at    DATETIME NOT NULL,
  used_at       DATETIME NULL,
  revoked_at    DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_password_reset_digest (token_digest),
  KEY idx_password_reset_user (user_id, used_at, revoked_at),
  KEY idx_password_reset_expiry (expires_at),
  CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_outbox (
  id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  school_id            INT UNSIGNED NULL,
  recipient            VARCHAR(255) NOT NULL,
  message_type         VARCHAR(60) NOT NULL,
  locale               VARCHAR(5) NOT NULL DEFAULT 'ar',
  subject              VARCHAR(255) NOT NULL,
  html_body            MEDIUMTEXT NOT NULL,
  text_body            MEDIUMTEXT NOT NULL,
  idempotency_key      VARCHAR(120) NULL,
  status               ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
  attempts             TINYINT UNSIGNED NOT NULL DEFAULT 0,
  provider_message_id  VARCHAR(120) NULL,
  failure_category     VARCHAR(60) NULL,
  last_error           VARCHAR(255) NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_attempt_at      DATETIME NULL,
  sent_at              DATETIME NULL,
  next_attempt_at      DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_email_outbox_idempotency (idempotency_key),
  KEY idx_email_outbox_due (status, next_attempt_at),
  KEY idx_email_outbox_recipient (recipient),
  CONSTRAINT fk_email_outbox_school FOREIGN KEY (school_id)
    REFERENCES schools (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users ADD COLUMN email_verified_at DATETIME NULL AFTER email;
