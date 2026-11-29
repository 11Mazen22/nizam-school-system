-- ============================================================================
--  Nizam Recovery Console -- MySQL / MariaDB permissions
-- ============================================================================
--  Run this ONCE, as root (or any account allowed to GRANT), on the machine
--  that hosts the school database:
--
--      mysql -h 127.0.0.1 -P 3319 -u root -p < grants-mysql.sql
--
--  Before running it:
--    1. Replace CHANGE-ME below with a long random password.
--    2. If your database is not called `nizam`, replace every `nizam` below.
--    3. Put the same database name, user name and password into config.php.
--
--  Why a dedicated user: the console can reset an administrator password,
--  so it must never run as root. This account can read accounts, write only
--  the five password/lock columns, and append an audit line. It cannot read
--  students, marks, finance, or anything else.
--
--  Requires migration 065_recovery_system.sql (columns session_epoch and
--  must_change_password). On a database that predates migration 065, delete
--  those two column names from the GRANT below; verify.php will tell you.
-- ============================================================================

CREATE USER IF NOT EXISTS 'nizam_recovery'@'localhost' IDENTIFIED BY 'CHANGE-ME';

-- Read the accounts the console has to list and confirm.
GRANT SELECT ON `nizam`.`users` TO 'nizam_recovery'@'localhost';
GRANT SELECT ON `nizam`.`roles` TO 'nizam_recovery'@'localhost';

-- Write only what a reset actually changes.
GRANT UPDATE (password_hash, failed_attempts, locked_until, must_change_password, session_epoch)
    ON `nizam`.`users` TO 'nizam_recovery'@'localhost';

-- Append-only audit trail.
GRANT INSERT ON `nizam`.`activity_logs` TO 'nizam_recovery'@'localhost';

FLUSH PRIVILEGES;

-- Verify what the account can actually do:
--   SHOW GRANTS FOR 'nizam_recovery'@'localhost';
--
-- To remove the console's access completely:
--   DROP USER 'nizam_recovery'@'localhost';
