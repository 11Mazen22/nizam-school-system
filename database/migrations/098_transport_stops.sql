-- Nizam -- transport stops (REQ-12.5).
--
-- A route is a vehicle; a stop is a place on that route, in order. Transport
-- assignments point at a stop so a passenger list can be read in boarding
-- order and a pickup time is not free text on every row.
--
-- A stop belongs to exactly one route. Its sequence is unique inside the route
-- and its name is unique inside the route, so the same street name can exist on
-- two different buses. `fee_amount` is NULL when the route fee applies: the
-- school may price a stop separately, but the software never invents a price.

CREATE TABLE transport_stops (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  route_id     INT UNSIGNED NOT NULL,
  name         VARCHAR(120) NOT NULL,
  sequence_no  SMALLINT UNSIGNED NOT NULL,
  pickup_time  TIME NULL,
  dropoff_time TIME NULL,
  fee_amount   DECIMAL(10,2) NULL COMMENT 'NULL = the route fee applies',
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_transport_stop_sequence (route_id, sequence_no),
  UNIQUE KEY uq_transport_stop_name (route_id, name),
  KEY idx_transport_stop_route (route_id, sequence_no),
  CONSTRAINT fk_transport_stop_route
    FOREIGN KEY (route_id) REFERENCES transport_routes(id) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE student_transport
  ADD COLUMN stop_id INT UNSIGNED NULL AFTER route_id,
  ADD KEY idx_student_transport_stop (stop_id),
  ADD CONSTRAINT fk_student_transport_stop
    FOREIGN KEY (stop_id) REFERENCES transport_stops(id) ON DELETE SET NULL;
