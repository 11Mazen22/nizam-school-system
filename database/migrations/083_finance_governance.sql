-- Nizam School Management System
-- Migration 083: finance segregation of duties and period locking.
--
-- Two controls the school's own money needs and which must never be implied:
--
--   finance_periods          a dated accounting period the school opens and
--                            later closes with a written reason. A payment
--                            dated inside a closed period is refused, and a
--                            waiver cannot be decided inside one.
--
--   finance_approval_limits  the most a named approver may authorise. There is
--                            no default number: the school records its own
--                            delegation limits. An approver with no recorded
--                            limit cannot approve anything.
--
--   finance_waivers          a discount on an issued invoice, requested by one
--                            officer and decided by another. The requester can
--                            never decide their own waiver. Approval applies
--                            the amount to the invoice's discount once, inside
--                            the same transaction that locks the invoice row.
--
-- No period, limit, waiver or amount is seeded.
--
-- Permissions: finance.approve (approve waivers, close periods, set limits).

CREATE TABLE IF NOT EXISTS finance_periods (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  label       VARCHAR(120) NOT NULL,
  starts_on   DATE NOT NULL,
  ends_on     DATE NOT NULL,
  status      ENUM('open','closed') NOT NULL DEFAULT 'open',
  closed_by   INT UNSIGNED NULL,
  closed_at   DATETIME NULL,
  close_reason VARCHAR(500) NULL,
  created_by  INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_finance_period_label (label),
  KEY idx_finance_period_dates (starts_on, ends_on),
  KEY idx_finance_period_status (status),
  CONSTRAINT fk_finance_period_closer FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_finance_period_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_approval_limits (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  max_amount  DECIMAL(12,2) NOT NULL,
  set_by      INT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_finance_limit_user (user_id),
  CONSTRAINT fk_finance_limit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_finance_limit_setter FOREIGN KEY (set_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS finance_waivers (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_id     INT UNSIGNED NOT NULL,
  amount         DECIMAL(10,2) NOT NULL,
  reason         VARCHAR(500) NOT NULL,
  status         ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  requested_by   INT UNSIGNED NULL,
  requested_at   DATETIME NOT NULL,
  decided_by     INT UNSIGNED NULL,
  decided_at     DATETIME NULL,
  decision_note  VARCHAR(500) NULL,
  PRIMARY KEY (id),
  KEY idx_finance_waivers_invoice (invoice_id, status),
  KEY idx_finance_waivers_status (status, requested_at),
  CONSTRAINT fk_finance_waiver_invoice FOREIGN KEY (invoice_id) REFERENCES student_invoices(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_finance_waiver_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_finance_waiver_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('finance.approve', 'Approve waivers, close finance periods and set limits', 'اعتماد الإعفاءات وإغلاق الفترات المالية', 'finance');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code = 'finance.approve';
