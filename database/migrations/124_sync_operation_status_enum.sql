-- Nizam -- close the sync operation lifecycle vocabulary (migration 124).
--
-- The lifecycle contract requires every status/state/stage column in the
-- MySQL schema to be a closed ENUM set. Migration 121 created
-- sync_operations.status as VARCHAR(20); this converts it to the exact four
-- states the sync engine writes (pending_review on insert, then accepted,
-- rejected or conflicted once processed). The PostgreSQL tree already
-- enforces the same closed set with a CHECK constraint (see 124 in
-- database/migrations-pg), so the two engines agree on the vocabulary.

ALTER TABLE sync_operations
  MODIFY status ENUM('pending_review','accepted','rejected','conflicted')
    NOT NULL DEFAULT 'pending_review';
