-- Nizam -- staff leave balances and decisions (REQ-K.2).
--
-- A leave is not a status switch. It draws on an entitlement for one staff
-- member, one academic year and one leave type, and the balance is the
-- difference between what is granted and what has already been approved.
--
-- No entitlement is seeded: the school enters its own contractual figures,
-- so the system never invents an HR policy. Unpaid leave is unlimited by
-- design (it draws no entitlement) and is labelled as such on screen.

ALTER TABLE staff_leaves
  ADD COLUMN academic_year_id INT UNSIGNED NULL AFTER teacher_id,
  ADD COLUMN days_count DECIMAL(6,2) NULL AFTER end_date,
  ADD COLUMN decided_at DATETIME NULL AFTER action_notes,
  ADD KEY idx_leaves_year_type (academic_year_id, teacher_id, leave_type, status),
  ADD CONSTRAINT fk_leaves_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT;

-- Existing rows: attach the year the leave falls in, falling back to the
-- active year, and count its calendar days once.
UPDATE staff_leaves l
  LEFT JOIN academic_years y
    ON l.start_date BETWEEN y.start_date AND y.end_date
   SET l.academic_year_id = COALESCE(y.id, (SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1)),
       l.days_count = DATEDIFF(l.end_date, l.start_date) + 1
 WHERE l.academic_year_id IS NULL;

CREATE TABLE staff_leave_entitlements (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  teacher_id       INT UNSIGNED NOT NULL,
  academic_year_id INT UNSIGNED NOT NULL,
  leave_type       ENUM('annual','sick','emergency','unpaid') NOT NULL,
  entitled_days    DECIMAL(6,2) NOT NULL DEFAULT 0,
  set_by           INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_leave_entitlement (teacher_id, academic_year_id, leave_type),
  CONSTRAINT fk_entitlement_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
  CONSTRAINT fk_entitlement_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
  CONSTRAINT fk_entitlement_actor FOREIGN KEY (set_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
