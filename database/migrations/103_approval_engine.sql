-- Nizam -- one approval/task engine (REQ-15.5).
--
-- The school already had three separate places where a person decides
-- something: a finance waiver, an executive decision, an improvement-plan goal
-- (and staff leave). Each kept its own queue, its own screen and its own audit
-- trail, so nobody could answer "what is waiting for me?" without visiting
-- three screens.
--
-- This table is the one shared record of an approval decision. The domain
-- services stay the owners of their own rules and state machines -- this does
-- not duplicate them -- but every decision taken through the shared engine
-- appends one row here, which gives the school a single readable history.
--
-- Deliberate limits:
--   * no approval is seeded;
--   * a decision is append-only: there is no update and no delete path;
--   * the subject label is snapshotted, so history stays readable after the
--     subject is renamed or withdrawn.

CREATE TABLE IF NOT EXISTS approval_decisions (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  source        VARCHAR(40) NOT NULL COMMENT 'executive.decision | finance.waiver | improvement.goal | hr.leave',
  subject_id    BIGINT UNSIGNED NOT NULL,
  subject_label VARCHAR(200) NOT NULL,
  action        VARCHAR(24) NOT NULL COMMENT 'approve | reject | achieved | not_achieved',
  note          TEXT NULL,
  actor_id      INT UNSIGNED NULL,
  decided_at    DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_approval_decisions_subject (source, subject_id, decided_at),
  KEY idx_approval_decisions_actor (actor_id, decided_at),
  CONSTRAINT fk_approval_decisions_actor FOREIGN KEY (actor_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
