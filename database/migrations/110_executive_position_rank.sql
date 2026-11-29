-- `rank` is a reserved word in MySQL 8.0.2+ (the window function RANK). MariaDB
-- accepted it as an identifier, so the column worked on the offline XAMPP
-- install and broke a fresh MySQL 8.4 install in CI: 047 was the first
-- migration that MySQL refused, which stopped the whole chain.
--
-- 047 now quotes the identifier so a fresh install parses, and this migration
-- gives the column a portable name so no call site has to quote it. Both
-- engines accept `position_rank` unquoted.

ALTER TABLE executive_positions
  CHANGE COLUMN `rank` position_rank SMALLINT UNSIGNED NOT NULL DEFAULT 100;
