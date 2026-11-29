-- Nizam -- institutional source registry (PostgreSQL twin of 105).
--
-- See database/migrations/105_institutional_sources.sql for the reasoning.
-- A source is retired, never deleted; no source is seeded.

CREATE TABLE institutional_sources (
  id                     SERIAL PRIMARY KEY,
  name                   VARCHAR(150) NOT NULL UNIQUE,
  kind                   VARCHAR(20) NOT NULL CHECK (kind IN ('sis','spreadsheet','paper_register','external_system','email_archive','shared_drive','other')),
  owner_name             VARCHAR(150) NOT NULL,
  location               VARCHAR(255) NOT NULL,
  contains_personal_data BOOLEAN NOT NULL DEFAULT FALSE,
  data_categories        VARCHAR(300) NULL,
  access_method          VARCHAR(200) NULL,
  last_reviewed_on       DATE NOT NULL,
  next_review_on         DATE NULL,
  status                 VARCHAR(8) NOT NULL DEFAULT 'active' CHECK (status IN ('active','retired')),
  retired_on             DATE NULL,
  retired_reason         VARCHAR(500) NULL,
  notes                  VARCHAR(1000) NULL,
  created_by             INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at             TIMESTAMP NOT NULL,
  updated_at             TIMESTAMP NULL
);

CREATE INDEX idx_institutional_source_status ON institutional_sources (status, last_reviewed_on);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('sources.view', 'View the institutional source registry', 'عرض سجل مصادر البيانات المؤسسية', 'data'),
  ('sources.manage', 'Record, review and retire institutional sources', 'تسجيل مصادر البيانات ومراجعتها وسحبها', 'data')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director', 'auditor')
  AND p.code = 'sources.view'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal')
  AND p.code = 'sources.manage'
ON CONFLICT DO NOTHING;

ALTER TABLE public.institutional_sources ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.institutional_sources;
CREATE POLICY nizam_app_full_access ON public.institutional_sources
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
