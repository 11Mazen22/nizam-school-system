-- Nizam -- assessment cancellation, PostgreSQL twin of migration 104.
ALTER TABLE assessments
  ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'scheduled'
    CHECK (status IN ('scheduled', 'cancelled')),
  ADD COLUMN cancelled_at TIMESTAMP NULL,
  ADD COLUMN cancelled_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD COLUMN cancel_reason VARCHAR(255) NULL;

CREATE INDEX idx_assessment_status ON assessments (academic_year_id, status);
