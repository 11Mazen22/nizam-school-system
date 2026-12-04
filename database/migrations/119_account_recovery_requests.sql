-- Nizam -- school-assisted account recovery requests.
--
-- The one recovery path that did not exist: a member who has lost the
-- password AND every recovery factor asks the school for help, proves who
-- they are to a recovery officer, and receives a single-use code after an
-- independent second officer approves. Until now the only assisted path was
-- an administrator who already knew which account to act on.
--
-- Design rules, matching the rest of the recovery architecture:
--
--   * A request carries NO credential. The requester never supplies a
--     password and the school never chooses one; approval mints an ordinary
--     account_activation_tokens row (purpose 'recovery') and the holder
--     chooses their own password at /activate.
--   * The public form must not disclose whether an account exists. Unknown
--     identifiers create a request with user_id NULL and receive the same
--     confirmation page and reference shape.
--   * One open request per account at a time (open_slot = 1 while pending or
--     verified, NULL once approved, rejected or cancelled). MySQL treats
--     NULLs as distinct, so closed rows never block a later request.
--   * Independence is a data rule: approved_by must differ from verified_by.
--     That is enforced in RecoveryRequestService, and the columns keep both
--     officers on the record.
--   * The identity-verification procedure itself belongs to the school's
--     recovery policy; the software records the officer, the note and the
--     time, and refuses approval that skips verification.

CREATE TABLE IF NOT EXISTS account_recovery_requests (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference           VARCHAR(24) NOT NULL,
  -- Resolved at submission when the identifier matches an account, or at
  -- verification when the officer names the account from the school record.
  user_id             INT UNSIGNED NULL,
  claimed_identifier  VARCHAR(190) NOT NULL,
  requester_name      VARCHAR(190) NULL,
  contact_note        VARCHAR(255) NULL,
  reason              VARCHAR(500) NULL,
  status              ENUM('pending','verified','approved','rejected','cancelled')
                        NOT NULL DEFAULT 'pending',
  -- 1 while the request is still in the officer queue; NULL once closed.
  open_slot           TINYINT UNSIGNED NULL DEFAULT 1,
  requested_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  requested_ip        VARCHAR(45) NULL,
  verified_at         DATETIME NULL,
  verified_by         INT UNSIGNED NULL,
  verification_note   VARCHAR(500) NULL,
  approved_at         DATETIME NULL,
  approved_by         INT UNSIGNED NULL,
  rejected_at         DATETIME NULL,
  rejected_by         INT UNSIGNED NULL,
  rejection_reason    VARCHAR(500) NULL,
  -- The single-use recovery code issued by approval. Only the token row holds
  -- the digest; this column links the audit trail to that redemption.
  activation_token_id INT UNSIGNED NULL,
  issued_at           DATETIME NULL,
  expires_at          DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_recovery_request_reference (reference),
  UNIQUE KEY uq_recovery_request_open (user_id, open_slot),
  KEY idx_recovery_request_queue (status, requested_at),
  KEY idx_recovery_request_ip (requested_ip, requested_at),
  CONSTRAINT chk_recovery_request_open CHECK (open_slot IS NULL OR open_slot = 1),
  CONSTRAINT fk_recovery_request_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_recovery_request_verifier
    FOREIGN KEY (verified_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_recovery_request_approver
    FOREIGN KEY (approved_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_recovery_request_rejector
    FOREIGN KEY (rejected_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_recovery_request_token
    FOREIGN KEY (activation_token_id) REFERENCES account_activation_tokens(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
