-- `rank` is a reserved word in MySQL 8.0.2+ and only a non-reserved keyword in
-- PostgreSQL, so the shared column name was portable to PostgreSQL but not to
-- MySQL. Rename it here too, so both trees end with the same portable name and
-- the application SQL never needs engine-specific quoting.

ALTER TABLE executive_positions RENAME COLUMN rank TO position_rank;
