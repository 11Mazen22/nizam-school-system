-- MySQL 8.4 refuses a CHECK constraint on a column that also carries a
-- referential action of SET NULL (error 3823), and MariaDB allows it. The
-- membership identity check ("a membership must name a login or a staff
-- record") is worth keeping, so the two identity foreign keys move from
-- SET NULL to RESTRICT instead of dropping the check.
--
-- Semantics are unchanged for normal operation: people are deactivated, never
-- deleted, and an executive membership is a historical record. What changes is
-- that deleting a person who holds a recorded membership is now refused
-- outright rather than silently detaching the membership from its subject.
--
-- 047 carries the same definition for fresh installs; this migration brings
-- already-installed databases to it.
--
-- The drop and the add are separate statements on purpose: MySQL rejects a
-- single ALTER that drops and re-adds the same constraint name with errno 121.

ALTER TABLE executive_memberships
  DROP FOREIGN KEY fk_executive_membership_user,
  DROP FOREIGN KEY fk_executive_membership_teacher;

ALTER TABLE executive_memberships
  ADD CONSTRAINT fk_executive_membership_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE executive_memberships
  ADD CONSTRAINT fk_executive_membership_teacher
    FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE RESTRICT ON UPDATE CASCADE;
