-- Nizam School Management System
-- Migration 058: fee applicability -- one structure applies to one student.
--
-- A fee structure was always grade-wide. That is right for tuition and wrong
-- for everything else a school actually charges: a lab fee that only applies to
-- one section, a transport fee for the children who take the bus, a sibling
-- discount for one family. The school worked around it by hand-writing
-- invoices, which is how the same family gets billed twice or not at all.
--
-- Two nullable scope columns narrow a structure from "this grade" to
-- "this class" or "this one student". NULL means "not narrowed", so every
-- existing row keeps exactly the meaning it had.
--
-- Additive only. ON DELETE CASCADE on the narrowings is deliberate: a structure
-- that names a class cannot outlive that class, because nobody could then say
-- who it applies to.

ALTER TABLE fee_structures
  ADD COLUMN class_id INT UNSIGNED NULL AFTER grade_id,
  ADD COLUMN student_id INT UNSIGNED NULL AFTER class_id,
  ADD KEY idx_fee_structure_scope (academic_year_id, grade_id, class_id, student_id),
  ADD CONSTRAINT fk_fee_struct_class
    FOREIGN KEY (class_id) REFERENCES classes(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT fk_fee_struct_student
    FOREIGN KEY (student_id) REFERENCES students(id)
    ON DELETE CASCADE ON UPDATE CASCADE;

-- An invoice remembers which structure produced it. That is what makes a
-- billing run idempotent: the second run can see the first run's work instead
-- of charging the family again. SET NULL (not CASCADE) because deleting a
-- structure must never delete money that was already billed.
ALTER TABLE student_invoices
  ADD COLUMN fee_structure_id INT UNSIGNED NULL AFTER academic_year_id,
  ADD KEY idx_invoice_structure (fee_structure_id),
  ADD CONSTRAINT fk_invoice_structure
    FOREIGN KEY (fee_structure_id) REFERENCES fee_structures(id)
    ON DELETE SET NULL ON UPDATE CASCADE;
