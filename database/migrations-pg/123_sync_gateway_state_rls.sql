-- Nizam (PostgreSQL) -- access contract for the gateway bridge state table.
-- 122 created sync_gateway_state without row-level security, policy or runtime
-- grants, unlike the three tables 121 created; the schema gate rightly refused
-- a database where a new table bypasses the least-privilege role model. This
-- is PostgreSQL-only: MySQL has no row-level security.

ALTER TABLE public.sync_gateway_state ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.sync_gateway_state;
CREATE POLICY nizam_app_full_access ON public.sync_gateway_state
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.sync_gateway_state TO nizam_app;

DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon') THEN
    REVOKE ALL ON TABLE public.sync_gateway_state FROM anon;
  END IF;
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
    REVOKE ALL ON TABLE public.sync_gateway_state FROM authenticated;
  END IF;
END $$;
