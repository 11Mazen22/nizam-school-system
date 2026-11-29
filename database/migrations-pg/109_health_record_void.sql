-- Nizam (PostgreSQL) -- health record voiding, twin of 109.
-- See database/migrations/109_health_record_void.sql.

ALTER TABLE health_records
  ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'active'
      CHECK (status IN ('active','voided')),
  ADD COLUMN void_reason VARCHAR(255) NULL,
  ADD COLUMN voided_at TIMESTAMP NULL,
  ADD COLUMN voided_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL;

CREATE INDEX idx_health_status ON health_records (student_id, status);
