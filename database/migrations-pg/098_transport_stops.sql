-- Nizam (PostgreSQL) -- transport stops, twin of 098.
-- See database/migrations/098_transport_stops.sql.

CREATE TABLE transport_stops (
  id           INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  route_id     INTEGER NOT NULL REFERENCES transport_routes(id) ON DELETE CASCADE,
  name         VARCHAR(120) NOT NULL,
  sequence_no  SMALLINT NOT NULL CHECK (sequence_no >= 1),
  pickup_time  TIME NULL,
  dropoff_time TIME NULL,
  fee_amount   NUMERIC(10,2) NULL,
  is_active    BOOLEAN NOT NULL DEFAULT TRUE,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (route_id, sequence_no),
  UNIQUE (route_id, name)
);

CREATE INDEX idx_transport_stop_route ON transport_stops (route_id, sequence_no);

ALTER TABLE student_transport
  ADD COLUMN stop_id INTEGER NULL REFERENCES transport_stops(id) ON DELETE SET NULL;

CREATE INDEX idx_student_transport_stop ON student_transport (stop_id);

ALTER TABLE public.transport_stops ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.transport_stops;
CREATE POLICY nizam_app_full_access ON public.transport_stops FOR ALL TO nizam_app USING (true) WITH CHECK (true);

