-- Nizam -- health record voiding (REQ-32.8, REQ-F.1).
--
-- A clinic or allergy entry is evidence about a learner: a mistaken entry is
-- voided with a written reason, never erased. The row stays, the reason and
-- the officer stay with it, and the active registers stop showing it.

ALTER TABLE health_records
  ADD COLUMN status ENUM('active','voided') NOT NULL DEFAULT 'active' AFTER details,
  ADD COLUMN void_reason VARCHAR(255) NULL,
  ADD COLUMN voided_at DATETIME NULL,
  ADD COLUMN voided_by INT UNSIGNED NULL,
  ADD CONSTRAINT fk_health_voider FOREIGN KEY (voided_by) REFERENCES users(id) ON DELETE SET NULL;

CREATE INDEX idx_health_status ON health_records (student_id, status);
