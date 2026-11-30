-- MySQL 8.0.16+ refuses a CHECK constraint on a column that also appears in a
-- foreign-key referential action (error 3823). MariaDB 10.4 accepts the
-- combination, so 047's membership identity check installed on every machine
-- the team used and failed on the first fresh MySQL 8.4 install.
--
-- 047 now declares executive_memberships.user_id and .teacher_id as plain
-- foreign keys, keeping the identity check. This migration brings databases
-- installed from the earlier definition to the same shape. Only those two keys
-- are touched: every other key in the file keeps its explicit actions.
--
-- The drop and the add are separate statements on purpose: a single ALTER that
-- drops and re-adds the same constraint name fails with errno 121.
--
-- Behaviour is unchanged for normal operation. The default delete rule is
-- RESTRICT in both engines, so deleting a person who holds a recorded
-- membership is still refused (people are deactivated, never deleted), and the
-- default update rule is NO ACTION, which is what the identity columns need.

ALTER TABLE executive_memberships
  DROP FOREIGN KEY fk_executive_membership_user,
  DROP FOREIGN KEY fk_executive_membership_teacher;

ALTER TABLE executive_memberships
  ADD CONSTRAINT fk_executive_membership_user
    FOREIGN KEY (user_id) REFERENCES users(id);

ALTER TABLE executive_memberships
  ADD CONSTRAINT fk_executive_membership_teacher
    FOREIGN KEY (teacher_id) REFERENCES teachers(id);
