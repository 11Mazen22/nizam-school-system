-- Nizam Admin Recovery Center -- least-privilege role (PostgreSQL).
--
-- setup/install.php generates and runs exactly these statements. This file is
-- the same privilege set written out so a school's database owner can review
-- it and run it by hand instead.
--
-- Replace the three tokens first:
--   %DATABASE%  the school database name          (for example: nizam)
--   %USER%      the restricted login to create    (for example: nizam_recovery)
--   %PASSWORD%  a long random password for it
--
-- Connect to the school database as its owner, not as a superuser if a
-- suitable owner role exists. The account is deliberately not the owner and
-- not the application account.

CREATE ROLE "%USER%" LOGIN PASSWORD '%PASSWORD%';

GRANT CONNECT ON DATABASE "%DATABASE%" TO "%USER%";
GRANT USAGE ON SCHEMA public TO "%USER%";

GRANT SELECT (
  id, username, password_hash, full_name, role_id, is_active,
  failed_attempts, locked_until, session_epoch, must_change_password
) ON public.users TO "%USER%";

GRANT UPDATE (
  password_hash, failed_attempts, locked_until, must_change_password, session_epoch
) ON public.users TO "%USER%";

GRANT SELECT ON public.roles TO "%USER%";

GRANT SELECT, INSERT, UPDATE ON public.user_recovery_keys TO "%USER%";

-- Append-only: no UPDATE, no DELETE on the trail.
GRANT SELECT, INSERT ON public.recovery_events TO "%USER%";

GRANT SELECT, INSERT, DELETE ON public.recovery_attempts TO "%USER%";

GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO "%USER%";

-- Row level security is enabled on these tables by migration 065/066. A grant
-- alone is not enough there, so add an explicit policy for this login.
ALTER TABLE public.user_recovery_keys ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_recovery_access ON public.user_recovery_keys;
CREATE POLICY nizam_recovery_access ON public.user_recovery_keys
  FOR ALL TO "%USER%" USING (true) WITH CHECK (true);

ALTER TABLE public.recovery_events ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_recovery_access ON public.recovery_events;
CREATE POLICY nizam_recovery_access ON public.recovery_events
  FOR ALL TO "%USER%" USING (true) WITH CHECK (true);

ALTER TABLE public.recovery_attempts ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_recovery_access ON public.recovery_attempts;
CREATE POLICY nizam_recovery_access ON public.recovery_attempts
  FOR ALL TO "%USER%" USING (true) WITH CHECK (true);

-- To remove the login later (it does not remove any data):
--   DROP ROLE "%USER%";
