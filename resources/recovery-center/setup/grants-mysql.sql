-- Nizam Admin Recovery Center -- least-privilege database account (MySQL / MariaDB).
--
-- setup/install.php generates and runs exactly these privileges. This file is
-- the same grant set written out so a school's database administrator can
-- review it and run it by hand instead.
--
-- Replace the three tokens first:
--   %DATABASE%  the school database name            (for example: nizam)
--   %USER%      the restricted login to create      (for example: nizam_recovery)
--   %PASSWORD%  a long random password for it
--
-- Run as a database administrator, then put the same user and password in
-- config/config.php (setup/configure-recovery.ps1 does that for you).
--
-- The account is deliberately not root, not the application account, and not
-- granted ALL PRIVILEGES. It can:
--   * read the identity columns of users it must resolve;
--   * update only the six credential columns a reset changes;
--   * read roles to enforce the administrator-only role gate;
--   * read/insert/update recovery cards;
--   * append to the audit trail;
--   * read/insert/delete throttling rows.
-- It cannot read a student, a grade, a fee or an MFA secret, and it cannot
-- delete an account.

CREATE USER IF NOT EXISTS '%USER%'@'127.0.0.1' IDENTIFIED BY '%PASSWORD%';
CREATE USER IF NOT EXISTS '%USER%'@'localhost'  IDENTIFIED BY '%PASSWORD%';

GRANT SELECT (
  id, username, password_hash, full_name, role_id, is_active,
  failed_attempts, locked_until, session_epoch, must_change_password
) ON `%DATABASE%`.`users` TO '%USER%'@'127.0.0.1';
GRANT SELECT (
  id, username, password_hash, full_name, role_id, is_active,
  failed_attempts, locked_until, session_epoch, must_change_password
) ON `%DATABASE%`.`users` TO '%USER%'@'localhost';

GRANT UPDATE (
  password_hash, failed_attempts, locked_until, must_change_password, session_epoch
) ON `%DATABASE%`.`users` TO '%USER%'@'127.0.0.1';
GRANT UPDATE (
  password_hash, failed_attempts, locked_until, must_change_password, session_epoch
) ON `%DATABASE%`.`users` TO '%USER%'@'localhost';

GRANT SELECT ON `%DATABASE%`.`roles` TO '%USER%'@'127.0.0.1';
GRANT SELECT ON `%DATABASE%`.`roles` TO '%USER%'@'localhost';

GRANT SELECT, INSERT, UPDATE ON `%DATABASE%`.`user_recovery_keys` TO '%USER%'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE ON `%DATABASE%`.`user_recovery_keys` TO '%USER%'@'localhost';

-- Append-only: no UPDATE, no DELETE on the trail.
GRANT SELECT, INSERT ON `%DATABASE%`.`recovery_events` TO '%USER%'@'127.0.0.1';
GRANT SELECT, INSERT ON `%DATABASE%`.`recovery_events` TO '%USER%'@'localhost';

GRANT SELECT, INSERT, DELETE ON `%DATABASE%`.`recovery_attempts` TO '%USER%'@'127.0.0.1';
GRANT SELECT, INSERT, DELETE ON `%DATABASE%`.`recovery_attempts` TO '%USER%'@'localhost';

FLUSH PRIVILEGES;

-- To remove the account later (it does not remove any data):
--   DROP USER '%USER%'@'127.0.0.1', '%USER%'@'localhost';
