-- Keep both engines' executive membership identity keys identical. MySQL 8.4
-- cannot express the identity CHECK alongside ON DELETE SET NULL, so 047 (and
-- migration 111 on MySQL) uses RESTRICT. PostgreSQL could keep SET NULL, but
-- then a freshly built MySQL pair and a freshly built PostgreSQL pair would
-- disagree, and a membership could lose its subject on one engine only.
--
-- RESTRICT matches the institutional rule: people are deactivated, not deleted,
-- and an executive membership is a historical record.

ALTER TABLE executive_memberships DROP CONSTRAINT IF EXISTS executive_memberships_user_id_fkey;
ALTER TABLE executive_memberships DROP CONSTRAINT IF EXISTS executive_memberships_teacher_id_fkey;

ALTER TABLE executive_memberships
  ADD CONSTRAINT executive_memberships_user_id_fkey
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE executive_memberships
  ADD CONSTRAINT executive_memberships_teacher_id_fkey
    FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE RESTRICT ON UPDATE CASCADE;
