-- Nizam -- fee applicability: one structure applies to one student
-- (PostgreSQL twin of migration 058).
--
-- See database/migrations/058_fee_applicability.sql for the full reasoning. A
-- fee structure was always grade-wide: right for tuition, wrong for a lab fee
-- that only applies to one section, a transport fee for the children who take
-- the bus, or a sibling discount for one family.
--
-- Two nullable scope columns narrow a structure from "this grade" to "this
-- class" or "this one student". NULL means "not narrowed", so every existing
-- row keeps exactly the meaning it had.
--
-- Additive only. ON DELETE CASCADE on the narrowings is deliberate: a structure
-- that names a class cannot outlive that class, because nobody could then say
-- who it applies to.

ALTER TABLE fee_structures
  ADD COLUMN class_id   INTEGER NULL REFERENCES classes(id) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD COLUMN student_id INTEGER NULL REFERENCES students(id) ON DELETE CASCADE ON UPDATE CASCADE;

CREATE INDEX idx_fee_structure_scope
  ON fee_structures (academic_year_id, grade_id, class_id, student_id);

-- An invoice remembers which structure produced it. That is what makes a
-- billing run idempotent: the second run can see the first run's work instead of
-- charging the family again. SET NULL (not CASCADE) because deleting a
-- structure must never delete money that was already billed.
ALTER TABLE student_invoices
  ADD COLUMN fee_structure_id INTEGER NULL REFERENCES fee_structures(id) ON DELETE SET NULL ON UPDATE CASCADE;

CREATE INDEX idx_invoice_structure ON student_invoices (fee_structure_id);
