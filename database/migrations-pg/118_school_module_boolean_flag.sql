-- Nizam (PostgreSQL only) -- make school_modules.is_enabled a real BOOLEAN.
--
-- Migration 116 translated MySQL's TINYINT(1) mechanically into SMALLINT.
-- Every other flag column in the PostgreSQL tree is BOOLEAN (installed_modules
-- .is_enabled, users.is_active, ...), so this one was inconsistent with the
-- engine's own convention. The mismatch was not cosmetic: it made
-- COALESCE(school_modules.is_enabled, installed_modules.is_enabled) fail with
-- SQLSTATE 42804 ("COALESCE types smallint and boolean cannot be matched"),
-- which broke every authenticated screen on PostgreSQL.
--
-- MySQL needs no twin: TINYINT(1) already behaves as a boolean flag there.
-- The block is idempotent, so fresh installs (116 then 118) and upgraded
-- installations converge on the same column type.

DO $$
BEGIN
  IF EXISTS (
    SELECT 1
      FROM information_schema.columns
     WHERE table_schema = 'public'
       AND table_name = 'school_modules'
       AND column_name = 'is_enabled'
       AND data_type = 'smallint'
  ) THEN
    ALTER TABLE school_modules ALTER COLUMN is_enabled DROP DEFAULT;
    ALTER TABLE school_modules
      ALTER COLUMN is_enabled TYPE BOOLEAN USING (is_enabled <> 0);
    ALTER TABLE school_modules ALTER COLUMN is_enabled SET DEFAULT TRUE;
  END IF;
END $$;
