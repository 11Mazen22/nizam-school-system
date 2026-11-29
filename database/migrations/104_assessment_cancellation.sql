-- Nizam -- assessment cancellation (Decision 150/2026, Article 8).
--
-- An assessment that was scheduled and then cancelled must stop counting in
-- the 60% completion denominator without destroying the fact that it was once
-- scheduled or that some learners were already marked. Deleting the row (the
-- existing "mistaken assessment" path) is the wrong tool for a real
-- cancellation, because the cancellation is itself a record the school may
-- have to defend.
--
-- A cancelled assessment keeps its row and any recorded outcomes; every
-- completion query filters on status = 'scheduled'.

ALTER TABLE assessments
  ADD COLUMN status ENUM('scheduled', 'cancelled') NOT NULL DEFAULT 'scheduled' AFTER assessment_type,
  ADD COLUMN cancelled_at DATETIME NULL AFTER status,
  ADD COLUMN cancelled_by INT UNSIGNED NULL AFTER cancelled_at,
  ADD COLUMN cancel_reason VARCHAR(255) NULL AFTER cancelled_by,
  ADD KEY idx_assessment_status (academic_year_id, status),
  ADD CONSTRAINT fk_assessment_canceller
    FOREIGN KEY (cancelled_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE;
