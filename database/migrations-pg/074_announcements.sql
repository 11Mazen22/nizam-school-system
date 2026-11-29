-- Nizam -- announcements and bilingual templates (PostgreSQL twin of 074).

CREATE TABLE announcement_templates (
  id          SERIAL PRIMARY KEY,
  code        VARCHAR(30) NOT NULL UNIQUE,
  name_en     VARCHAR(150) NOT NULL,
  name_ar     VARCHAR(150) NOT NULL,
  audience    VARCHAR(15) NOT NULL DEFAULT 'all'
              CHECK (audience IN ('all','staff','students','guardians','classes')),
  title_en    VARCHAR(200) NOT NULL,
  title_ar    VARCHAR(200) NOT NULL,
  body_en     TEXT NOT NULL,
  body_ar     TEXT NOT NULL,
  is_active   SMALLINT NOT NULL DEFAULT 1,
  created_by  INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_announcement_template_active ON announcement_templates (is_active, audience);

CREATE TABLE announcements (
  id                SERIAL PRIMARY KEY,
  reference         VARCHAR(30) NOT NULL UNIQUE,
  template_id       INTEGER NULL REFERENCES announcement_templates(id) ON DELETE SET NULL ON UPDATE CASCADE,
  title_en          VARCHAR(200) NOT NULL,
  title_ar          VARCHAR(200) NOT NULL,
  body_en           TEXT NOT NULL,
  body_ar           TEXT NOT NULL,
  audience          VARCHAR(15) NOT NULL DEFAULT 'all'
                    CHECK (audience IN ('all','staff','students','guardians','classes')),
  audience_class_id INTEGER NULL REFERENCES classes(id) ON DELETE SET NULL ON UPDATE CASCADE,
  priority          VARCHAR(10) NOT NULL DEFAULT 'normal'
                    CHECK (priority IN ('normal','important','urgent')),
  status            VARCHAR(15) NOT NULL DEFAULT 'draft'
                    CHECK (status IN ('draft','scheduled','published','withdrawn')),
  publish_at        TIMESTAMP NULL,
  expires_at        TIMESTAMP NULL,
  published_by      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  published_at      TIMESTAMP NULL,
  withdrawn_by      INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  withdrawn_at      TIMESTAMP NULL,
  withdraw_reason   VARCHAR(500) NULL,
  created_by        INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_announcements_status_publish ON announcements (status, publish_at);
CREATE INDEX idx_announcements_audience ON announcements (audience, audience_class_id);
CREATE INDEX idx_announcements_template ON announcements (template_id);

CREATE TABLE announcement_acknowledgements (
  id              SERIAL PRIMARY KEY,
  announcement_id INTEGER NOT NULL REFERENCES announcements(id) ON DELETE CASCADE ON UPDATE CASCADE,
  user_id         INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  acknowledged_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (announcement_id, user_id)
);

CREATE INDEX idx_announcement_ack_user ON announcement_acknowledgements (user_id, acknowledged_at);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('announcements.view', 'Read school announcements', 'قراءة إعلانات المدرسة', 'communication'),
  ('announcements.manage', 'Draft, publish and withdraw announcements', 'إعداد الإعلانات ونشرها وسحبها', 'communication'),
  ('announcements.templates', 'Maintain bilingual announcement templates', 'إدارة قوالب الإعلانات ثنائية اللغة', 'communication')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE p.code = 'announcements.view'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director', 'registrar', 'hr_officer')
  AND p.code = 'announcements.manage'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code = 'announcements.templates'
ON CONFLICT DO NOTHING;

ALTER TABLE public.announcement_templates ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.announcement_templates;
CREATE POLICY nizam_app_full_access ON public.announcement_templates
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.announcements ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.announcements;
CREATE POLICY nizam_app_full_access ON public.announcements
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.announcement_acknowledgements ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.announcement_acknowledgements;
CREATE POLICY nizam_app_full_access ON public.announcement_acknowledgements
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
