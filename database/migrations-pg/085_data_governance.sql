-- Nizam -- data ownership and data dictionary (PostgreSQL twin of 085).

CREATE TABLE data_domains (
  id                SERIAL PRIMARY KEY,
  code              VARCHAR(60) NOT NULL UNIQUE,
  name_en           VARCHAR(120) NOT NULL,
  name_ar           VARCHAR(120) NOT NULL,
  purpose           VARCHAR(500) NOT NULL,
  owner_user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  custodian_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  sensitivity       VARCHAR(12) NOT NULL CHECK (sensitivity IN ('public','internal','confidential','restricted')),
  status            VARCHAR(7) NOT NULL DEFAULT 'active' CHECK (status IN ('active','retired')),
  last_reviewed_on  DATE NULL,
  next_review_on    DATE NULL,
  created_by        INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  retired_by        INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  retired_at        TIMESTAMP NULL,
  retire_reason     VARCHAR(500) NULL
);

CREATE INDEX idx_data_domain_status ON data_domains (status);

CREATE TABLE data_dictionary_fields (
  id            SERIAL PRIMARY KEY,
  domain_id     INTEGER NOT NULL REFERENCES data_domains(id) ON DELETE CASCADE ON UPDATE CASCADE,
  table_name    VARCHAR(64) NOT NULL,
  column_name   VARCHAR(64) NOT NULL,
  meaning_en    VARCHAR(500) NOT NULL,
  meaning_ar    VARCHAR(500) NOT NULL,
  sensitivity   VARCHAR(12) NOT NULL CHECK (sensitivity IN ('public','internal','confidential','restricted')),
  owner_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  notes         VARCHAR(500) NULL,
  created_by    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  updated_by    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_data_field_column UNIQUE (table_name, column_name)
);

CREATE INDEX idx_data_field_domain ON data_dictionary_fields (domain_id);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('data.manage', 'Manage data ownership and the data dictionary', 'إدارة ملكية البيانات وقاموس البيانات', 'data')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code = 'data.manage'
ON CONFLICT DO NOTHING;

ALTER TABLE public.data_domains ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.data_domains;
CREATE POLICY nizam_app_full_access ON public.data_domains
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.data_dictionary_fields ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.data_dictionary_fields;
CREATE POLICY nizam_app_full_access ON public.data_dictionary_fields
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
