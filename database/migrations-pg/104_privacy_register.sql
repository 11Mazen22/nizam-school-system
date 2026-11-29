-- Nizam -- privacy register (PostgreSQL twin of 104).
--
-- See database/migrations/104_privacy_register.sql for the legal reasoning.
-- States are closed sets; withdrawal, refusal and closure are dated facts and
-- no row is deleted.

CREATE TABLE privacy_consents (
  id                 SERIAL PRIMARY KEY,
  subject_type       VARCHAR(8) NOT NULL CHECK (subject_type IN ('student','guardian','staff')),
  subject_id         INTEGER NOT NULL,
  purpose            VARCHAR(120) NOT NULL,
  lawful_basis       VARCHAR(20) NOT NULL CHECK (lawful_basis IN ('consent','contract','legal_obligation','vital_interest','public_task','legitimate_interest')),
  scope              VARCHAR(500) NOT NULL,
  form               VARCHAR(10) NOT NULL CHECK (form IN ('paper','electronic')),
  reference          VARCHAR(120) NOT NULL,
  guardian_reference VARCHAR(120) NULL,
  granted_on         DATE NOT NULL,
  expires_on         DATE NULL,
  withdrawn_on       DATE NULL,
  withdrawn_reason   VARCHAR(500) NULL,
  recorded_by        INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at         TIMESTAMP NOT NULL
);

CREATE INDEX idx_privacy_consent_subject ON privacy_consents (subject_type, subject_id, purpose);
CREATE INDEX idx_privacy_consent_withdrawn ON privacy_consents (withdrawn_on);

CREATE TABLE privacy_requests (
  id             SERIAL PRIMARY KEY,
  reference      VARCHAR(30) NOT NULL UNIQUE,
  subject_type   VARCHAR(8) NOT NULL CHECK (subject_type IN ('student','guardian','staff')),
  subject_id     INTEGER NOT NULL,
  kind           VARCHAR(16) NOT NULL CHECK (kind IN ('access','correction','erasure','restrict','object','withdraw_consent')),
  consent_id     INTEGER NULL REFERENCES privacy_consents(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  details        VARCHAR(1000) NOT NULL,
  status         VARCHAR(8) NOT NULL DEFAULT 'received' CHECK (status IN ('received','verified','fulfilled','refused')),
  received_on    DATE NOT NULL,
  verified_on    DATE NULL,
  verification_note VARCHAR(500) NULL,
  decided_on     DATE NULL,
  decided_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  decision_note  VARCHAR(1000) NULL,
  created_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at     TIMESTAMP NOT NULL
);

CREATE INDEX idx_privacy_request_subject ON privacy_requests (subject_type, subject_id);
CREATE INDEX idx_privacy_request_status ON privacy_requests (status, received_on);
CREATE INDEX idx_privacy_request_consent ON privacy_requests (consent_id);

CREATE TABLE privacy_incidents (
  id                    SERIAL PRIMARY KEY,
  reference             VARCHAR(30) NOT NULL UNIQUE,
  discovered_at         TIMESTAMP NOT NULL,
  description           VARCHAR(1000) NOT NULL,
  categories_affected   VARCHAR(300) NOT NULL,
  estimated_records     INTEGER NULL,
  containment           VARCHAR(1000) NULL,
  contained_at          TIMESTAMP NULL,
  status                VARCHAR(9) NOT NULL DEFAULT 'open' CHECK (status IN ('open','contained','closed')),
  notified_center_at    TIMESTAMP NULL,
  notified_subjects_at  TIMESTAMP NULL,
  created_by            INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at            TIMESTAMP NOT NULL,
  closed_at             TIMESTAMP NULL
);

CREATE INDEX idx_privacy_incident_status ON privacy_incidents (status, discovered_at);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('privacy.view', 'View the privacy register', 'عرض سجل الخصوصية', 'privacy'),
  ('privacy.manage', 'Record consents, requests and breaches', 'تسجيل الموافقات وطلبات أصحاب البيانات والحوادث', 'privacy')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director', 'auditor')
  AND p.code = 'privacy.view'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal')
  AND p.code = 'privacy.manage'
ON CONFLICT DO NOTHING;

ALTER TABLE public.privacy_consents ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.privacy_consents;
CREATE POLICY nizam_app_full_access ON public.privacy_consents
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.privacy_requests ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.privacy_requests;
CREATE POLICY nizam_app_full_access ON public.privacy_requests
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.privacy_incidents ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.privacy_incidents;
CREATE POLICY nizam_app_full_access ON public.privacy_incidents
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
