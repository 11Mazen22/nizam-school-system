-- Nizam -- school-local edge gateway bridge state (migration 122).
--
-- The gateway is the same codebase on school hardware with its own local
-- database. It links to the cloud as a registered 'gateway' device and keeps
-- a controlled replica through the sync engine. This migration adds the two
-- pieces the bridge needs on top of migration 121:
--
--   * sync_gateway_state -- the bridge's cursors on the LOCAL installation:
--                           how far the cloud change log has been replicated
--                           and when each pass last ran. One row (id = 1).
--                           The cloud installs the same table (harmless,
--                           unused there) so the schema stays identical.
--   * sync_operations.relayed_at -- on the gateway, marks an operation that
--                           has been forwarded to the cloud and answered.
--                           NULL means "still owed to the cloud". On the
--                           cloud the column stays NULL forever: the cloud
--                           is the authority, it relays nothing.

CREATE TABLE IF NOT EXISTS sync_gateway_state (
  id                INT UNSIGNED NOT NULL,
  cloud_seq         BIGINT UNSIGNED NOT NULL DEFAULT 0,
  last_pull_at      DATETIME NULL,
  last_reference_at DATETIME NULL,
  last_relay_at     DATETIME NULL,
  last_error        VARCHAR(500) NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE sync_operations ADD COLUMN relayed_at DATETIME NULL;