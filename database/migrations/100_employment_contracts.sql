-- Nizam -- staff employment contracts and assignment history (REQ-9.4, REQ-K.1).
--
-- The school already records who teaches what and who is on leave, but not the
-- employment relationship behind it. That is the record a school actually has
-- to answer for years later: when a person started, on what kind of contract,
-- what they were engaged to teach, and how it ended.
--
-- This adds:
--
--   employment_contracts        one row per contract; never deleted
--   employment_contract_events  append-only history of created/activated/ended
--
-- Deliberate limits:
--   * no salary figure is stored or inferred -- the school keeps pay records in
--     its payroll system, and inventing a number here would be a false record;
--   * a teacher may hold at most one `active` contract at a time;
--   * ending or terminating a contract needs a written reason and an end date;
--   * `end_date` is required for a fixed-term contract and optional for an
--     open-ended one.
--
-- Assignment history is preserved by the existing `teacher_assignments` rows:
-- they are archived, never deleted, and keep their created/updated stamps.

CREATE TABLE IF NOT EXISTS employment_contracts (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id      INT UNSIGNED NOT NULL,
  contract_number VARCHAR(40) NOT NULL,
  job_title       VARCHAR(120) NULL,
  contract_type   ENUM('permanent','fixed_term','part_time') NOT NULL,
  start_date      DATE NOT NULL,
  end_date        DATE NULL,
  status          ENUM('draft','active','ended','terminated') NOT NULL DEFAULT 'draft',
  signed_on       DATE NULL,
  ended_on        DATE NULL,
  end_reason      VARCHAR(255) NULL,
  notes           TEXT NULL,
  created_by      INT UNSIGNED NULL,
  created_at      DATETIME NOT NULL,
  updated_at      DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_contracts_number (contract_number),
  KEY idx_contracts_teacher (teacher_id, status, start_date),
  CONSTRAINT fk_contracts_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_contracts_creator FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_contracts_dates CHECK (end_date IS NULL OR end_date >= start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS employment_contract_events (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  contract_id    INT UNSIGNED NOT NULL,
  action         ENUM('created','activated','ended','terminated') NOT NULL,
  actor_user_id  INT UNSIGNED NULL,
  note           VARCHAR(255) NULL,
  happened_at    DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_contract_events (contract_id, happened_at),
  CONSTRAINT fk_contract_events_contract FOREIGN KEY (contract_id) REFERENCES employment_contracts(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_contract_events_actor FOREIGN KEY (actor_user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
