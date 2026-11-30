-- Keep both engines' executive membership identity keys identical. MySQL 8.0.16+
-- cannot express the identity CHECK alongside a foreign-key referential action
-- (error 3823), so 047 now declares user_id and teacher_id as plain foreign
-- keys. PostgreSQL would accept the check with SET NULL or RESTRICT, but then a
-- freshly built MySQL pair and a freshly built PostgreSQL pair would disagree,
-- and a membership could lose its subject on one engine only. This migration
-- brings databases installed from the earlier definition to the same shape.

ALTER TABLE executive_memberships DROP CONSTRAINT IF EXISTS executive_memberships_user_id_fkey;
ALTER TABLE executive_memberships DROP CONSTRAINT IF EXISTS executive_memberships_teacher_id_fkey;

ALTER TABLE executive_memberships
  ADD CONSTRAINT executive_memberships_user_id_fkey
    FOREIGN KEY (user_id) REFERENCES users(id);

ALTER TABLE executive_memberships
  ADD CONSTRAINT executive_memberships_teacher_id_fkey
    FOREIGN KEY (teacher_id) REFERENCES teachers(id);
