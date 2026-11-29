-- Nizam School Management System
-- Migration 075: access reviews and offboarding.
--
-- Two questions the school could not answer before: "does every live account
-- still belong here, with no more access than the job needs?" and "when a
-- person leaves, can we prove their access was removed, step by step?"
--
--   access_reviews            one review cycle, draft -> completed
--   access_review_decisions   one row per active account, a human decision
--   offboarding_cases         one leaver, open -> completed (or cancelled)
--   offboarding_tasks         the checklist; completion performs the revocation
--
-- The review does not invent a "stale account" threshold. It presents the
-- objective facts for each account (role, permission count, last sign-in, MFA
-- state, never-signed-in) and requires the reviewer to record a decision with
-- a reason. Completion is refused while any account is undecided.
--
-- Offboarding completion is the revocation, not a note that it happened: the
-- service deactivates the account, rotates the session epoch (which signs out
-- every live session), clears MFA and forces a password change, after the
-- mandatory human tasks are ticked. A cancelled case never reactivates anyone.

CREATE TABLE IF NOT EXISTS access_reviews (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference    VARCHAR(30) NOT NULL,
  title        VARCHAR(190) NOT NULL,
  scope        ENUM('all','privileged') NOT NULL DEFAULT 'all',
  status       ENUM('draft','completed') NOT NULL DEFAULT 'draft',
  started_by   INT UNSIGNED NULL,
  started_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_by INT UNSIGNED NULL,
  completed_at DATETIME NULL,
  notes        VARCHAR(500) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_access_reviews_reference (reference),
  KEY idx_access_reviews_status (status, started_at),
  CONSTRAINT fk_access_reviews_starter
    FOREIGN KEY (started_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_access_reviews_completer
    FOREIGN KEY (completed_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS access_review_decisions (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  review_id        INT UNSIGNED NOT NULL,
  user_id          INT UNSIGNED NOT NULL,
  role_code        VARCHAR(50) NULL,
  permission_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  last_login_at    DATETIME NULL,
  mfa_enabled      TINYINT(1) NOT NULL DEFAULT 0,
  never_signed_in  TINYINT(1) NOT NULL DEFAULT 0,
  decision         ENUM('pending','keep','reduce','suspend','offboard') NOT NULL DEFAULT 'pending',
  reason           VARCHAR(500) NULL,
  decided_by       INT UNSIGNED NULL,
  decided_at       DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_access_review_user (review_id, user_id),
  KEY idx_access_review_decision_state (review_id, decision),
  CONSTRAINT fk_access_decision_review
    FOREIGN KEY (review_id) REFERENCES access_reviews(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_access_decision_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_access_decision_actor
    FOREIGN KEY (decided_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offboarding_cases (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference        VARCHAR(30) NOT NULL,
  user_id          INT UNSIGNED NOT NULL,
  status           ENUM('open','completed','cancelled') NOT NULL DEFAULT 'open',
  last_working_day DATE NULL,
  reason           VARCHAR(500) NOT NULL,
  review_id        INT UNSIGNED NULL,
  opened_by        INT UNSIGNED NULL,
  opened_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_by     INT UNSIGNED NULL,
  completed_at     DATETIME NULL,
  cancelled_by     INT UNSIGNED NULL,
  cancelled_at     DATETIME NULL,
  cancel_reason    VARCHAR(500) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_offboarding_reference (reference),
  KEY idx_offboarding_status (status, opened_at),
  KEY idx_offboarding_user (user_id, status),
  CONSTRAINT fk_offboarding_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_offboarding_review
    FOREIGN KEY (review_id) REFERENCES access_reviews(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_offboarding_opener
    FOREIGN KEY (opened_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_offboarding_completer
    FOREIGN KEY (completed_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_offboarding_canceller
    FOREIGN KEY (cancelled_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS offboarding_tasks (
  id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  case_id  INT UNSIGNED NOT NULL,
  task_key VARCHAR(40) NOT NULL,
  is_done  TINYINT(1) NOT NULL DEFAULT 0,
  done_by  INT UNSIGNED NULL,
  done_at  DATETIME NULL,
  note     VARCHAR(500) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_offboarding_task (case_id, task_key),
  CONSTRAINT fk_offboarding_task_case
    FOREIGN KEY (case_id) REFERENCES offboarding_cases(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_offboarding_task_actor
    FOREIGN KEY (done_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('access.review', 'Run access reviews', 'مراجعة صلاحيات الوصول', 'security'),
  ('offboarding.manage', 'Offboard accounts and revoke access', 'إنهاء حسابات الموظفين وسحب الوصول', 'security');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('access.review', 'offboarding.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('hr_officer', 'auditor')
  AND p.code IN ('access.review', 'offboarding.manage');
