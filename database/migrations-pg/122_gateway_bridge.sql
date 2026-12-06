-- Nizam (PostgreSQL) -- gateway bridge state, twin of 122.
-- See database/migrations/122_gateway_bridge.sql for the design notes.

CREATE TABLE sync_gateway_state (
  id                INTEGER PRIMARY KEY,
  cloud_seq         BIGINT NOT NULL DEFAULT 0,
  last_pull_at      TIMESTAMP NULL,
  last_reference_at TIMESTAMP NULL,
  last_relay_at     TIMESTAMP NULL,
  last_error        VARCHAR(500) NULL
);

ALTER TABLE sync_operations ADD COLUMN relayed_at TIMESTAMP NULL;