-- Nizam -- close the sync operation lifecycle vocabulary (migration 124).
--
-- Counterpart of database/migrations/124_sync_operation_status_enum.sql,
-- which converts the MySQL column to ENUM('pending_review','accepted',
-- 'rejected','conflicted'). PostgreSQL represents the same closed set with
-- the CHECK constraint migration 121 already installed on this column
-- (status IN ('accepted','rejected','conflicted','pending_review')), so no
-- type change is needed here; the default is re-asserted to keep this file a
-- real, idempotent statement and the numbered pairing intact.

ALTER TABLE sync_operations ALTER COLUMN status SET DEFAULT 'pending_review';
