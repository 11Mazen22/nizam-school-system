-- Nizam -- retention policy, legal hold and disposal (PostgreSQL twin of 084).

CREATE TABLE retention_policies (
  id              SERIAL PRIMARY KEY,
  domain          VARCHAR(60) NOT NULL UNIQUE,
  label           VARCHAR(120) NOT NULL,
  retention_value SMALLINT NOT NULL CONSTRAINT chk_retention_value CHECK (retention_value BETWEEN 1 AND 6000),
  retention_unit  VARCHAR(6) NOT NULL CHECK (retention_unit IN ('days','months','years')),
  basis           VARCHAR(500) NOT NULL,
  status          VARCHAR(7) NOT NULL DEFAULT 'active' CHECK (status IN ('active','retired')),
  created_by      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  retired_by      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  retired_at      TIMESTAMP NULL,
  retire_reason   VARCHAR(500) NULL
);

CREATE INDEX idx_retention_status ON retention_policies (status);

CREATE TABLE legal_holds (
  id                  SERIAL PRIMARY KEY,
  domain              VARCHAR(60) NULL,
  reason              VARCHAR(500) NOT NULL,
  authority_reference VARCHAR(200) NULL,
  status              VARCHAR(8) NOT NULL DEFAULT 'active' CHECK (status IN ('active','released')),
  placed_by           INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  placed_at           TIMESTAMP NOT NULL,
  released_by         INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  released_at         TIMESTAMP NULL,
  release_reason      VARCHAR(500) NULL
);

CREATE INDEX idx_legal_holds_domain ON legal_holds (domain, status);
CREATE INDEX idx_legal_holds_status ON legal_holds (status, placed_at);

CREATE TABLE retention_dispositions (
  id             SERIAL PRIMARY KEY,
  policy_id      INTEGER NOT NULL REFERENCES retention_policies(id) ON DELETE CASCADE ON UPDATE CASCADE,
  domain         VARCHAR(60) NOT NULL,
  cutoff_date    DATE NOT NULL,
  eligible_count INTEGER NOT NULL,
  status         VARCHAR(9) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','completed','rejected')),
  requested_by   INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  requested_at   TIMESTAMP NOT NULL,
  decided_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  decided_at     TIMESTAMP NULL,
  decision_note  VARCHAR(500) NULL,
  disposed_count INTEGER NULL,
  executed_at    TIMESTAMP NULL
);

CREATE INDEX idx_dispositions_policy ON retention_dispositions (policy_id, status);
CREATE INDEX idx_dispositions_status ON retention_dispositions (status, requested_at);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('records.manage', 'Manage retention policies and legal holds', 'إدارة سياسات الاحتفاظ والحجز القانوني', 'records'),
  ('records.approve', 'Approve retention disposals', 'اعتماد إتلاف السجلات', 'records')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('records.manage', 'records.approve')
ON CONFLICT DO NOTHING;

ALTER TABLE public.retention_policies ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.retention_policies;
CREATE POLICY nizam_app_full_access ON public.retention_policies
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.legal_holds ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.legal_holds;
CREATE POLICY nizam_app_full_access ON public.legal_holds
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.retention_dispositions ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.retention_dispositions;
CREATE POLICY nizam_app_full_access ON public.retention_dispositions
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
