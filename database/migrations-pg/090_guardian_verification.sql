-- Nizam -- guardian relationship verification and revocation
-- (PostgreSQL twin of 090).
--
-- See database/migrations/090_guardian_verification.sql for the full reasoning.
-- Additive only: six nullable columns on the existing link, one append-only
-- event table, and one narrower permission. Existing links stay unverified.

ALTER TABLE student_guardians
  ADD COLUMN verified_at TIMESTAMP NULL,
  ADD COLUMN verified_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD COLUMN verification_reference VARCHAR(150) NULL,
  ADD COLUMN revoked_at TIMESTAMP NULL,
  ADD COLUMN revoked_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD COLUMN revocation_reason VARCHAR(255) NULL;

CREATE INDEX idx_sg_verified ON student_guardians (guardian_id, verified_at, revoked_at);

CREATE TABLE guardian_link_events (
  id            SERIAL PRIMARY KEY,
  student_id    INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE ON UPDATE CASCADE,
  guardian_id   INTEGER NOT NULL REFERENCES guardians(id) ON DELETE CASCADE ON UPDATE CASCADE,
  action        VARCHAR(8) NOT NULL,
  actor_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  note          VARCHAR(255) NULL,
  happened_at   TIMESTAMP NOT NULL,
  CONSTRAINT chk_guardian_event_action CHECK (action IN ('verified', 'revoked'))
);

CREATE INDEX idx_guardian_events_link ON guardian_link_events (student_id, guardian_id, happened_at);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('guardians.verify', 'Verify or revoke guardian relationships', 'التحقق من صلة ولي الأمر وإلغاؤها', 'people')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'registrar')
  AND p.code = 'guardians.verify'
ON CONFLICT DO NOTHING;

ALTER TABLE public.guardian_link_events ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.guardian_link_events;
CREATE POLICY nizam_app_full_access ON public.guardian_link_events
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
