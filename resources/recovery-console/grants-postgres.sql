-- ============================================================================
--  Nizam Recovery Console -- PostgreSQL permissions
-- ============================================================================
--  Run this ONCE, as the database owner (for example `postgres`), against
--  the school database:
--
--      psql -h 127.0.0.1 -p 5432 -U postgres -d nizam -f grants-postgres.sql
--
--  Before running it:
--    1. Replace CHANGE-ME below with a long random password.
--    2. If your database or schema is not `nizam` / `public`, adjust below.
--    3. Put the same values into config.php.
--
--  The account can read accounts, write only the five password/lock columns,
--  and append an audit line. It cannot read any other school data.
--
--  Requires migration 065_recovery_system.sql (columns session_epoch and
--  must_change_password).
-- ============================================================================

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'nizam_recovery') THEN
        CREATE ROLE nizam_recovery LOGIN PASSWORD 'CHANGE-ME';
    ELSE
        ALTER ROLE nizam_recovery WITH LOGIN PASSWORD 'CHANGE-ME';
    END IF;
END $$;

GRANT CONNECT ON DATABASE nizam TO nizam_recovery;
GRANT USAGE ON SCHEMA public TO nizam_recovery;

GRANT SELECT ON users, roles TO nizam_recovery;
GRANT UPDATE (password_hash, failed_attempts, locked_until, must_change_password, session_epoch)
    ON users TO nizam_recovery;
GRANT INSERT ON activity_logs TO nizam_recovery;

-- activity_logs.id is a serial/identity column; the sequence name follows the
-- default. If your schema names it differently, verify.php will report it.
GRANT USAGE, SELECT ON SEQUENCE activity_logs_id_seq TO nizam_recovery;

-- Verify what the account can actually do:
--   \dp users
--
-- To remove the console's access completely:
--   REVOKE ALL ON users, roles, activity_logs FROM nizam_recovery;
--   REVOKE ALL ON SEQUENCE activity_logs_id_seq FROM nizam_recovery;
--   DROP ROLE nizam_recovery;
