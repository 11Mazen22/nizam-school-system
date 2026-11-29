-- Nizam -- teacher collaboration spaces (PostgreSQL twin of 077).

CREATE TABLE planning_spaces (
  id          SERIAL PRIMARY KEY,
  code        VARCHAR(40) NOT NULL UNIQUE,
  name_en     VARCHAR(150) NOT NULL,
  name_ar     VARCHAR(150) NOT NULL,
  subject_id  INTEGER NULL REFERENCES subjects(id) ON DELETE SET NULL ON UPDATE CASCADE,
  description VARCHAR(500) NULL,
  is_active   SMALLINT NOT NULL DEFAULT 1,
  created_by  INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_planning_spaces_active ON planning_spaces (is_active, name_en);

CREATE TABLE planning_notes (
  id         SERIAL PRIMARY KEY,
  space_id   INTEGER NOT NULL REFERENCES planning_spaces(id) ON DELETE CASCADE ON UPDATE CASCADE,
  author_id  INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  title      VARCHAR(190) NOT NULL,
  body       TEXT NOT NULL,
  is_pinned  SMALLINT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_planning_notes_space ON planning_notes (space_id, is_pinned, created_at);

CREATE TABLE planning_replies (
  id         SERIAL PRIMARY KEY,
  note_id    INTEGER NOT NULL REFERENCES planning_notes(id) ON DELETE CASCADE ON UPDATE CASCADE,
  author_id  INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  body       VARCHAR(2000) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_planning_replies_note ON planning_replies (note_id, created_at);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('collaboration.view', 'Read shared planning spaces', 'قراءة مساحات التخطيط المشترك', 'academics'),
  ('collaboration.post', 'Post notes and replies in planning spaces', 'نشر الملاحظات والردود في مساحات التخطيط', 'academics'),
  ('collaboration.manage', 'Create and deactivate planning spaces', 'إنشاء مساحات التخطيط وتعطيلها', 'academics')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('collaboration.view', 'collaboration.post', 'collaboration.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('teacher', 'class_teacher', 'staff', 'student_affairs', 'registrar')
  AND p.code IN ('collaboration.view', 'collaboration.post')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('collaboration.view')
ON CONFLICT DO NOTHING;

ALTER TABLE public.planning_spaces ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.planning_spaces;
CREATE POLICY nizam_app_full_access ON public.planning_spaces
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.planning_notes ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.planning_notes;
CREATE POLICY nizam_app_full_access ON public.planning_notes
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.planning_replies ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.planning_replies;
CREATE POLICY nizam_app_full_access ON public.planning_replies
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
