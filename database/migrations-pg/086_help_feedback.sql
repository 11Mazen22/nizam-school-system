-- Nizam -- in-app help and feedback channel (PostgreSQL twin of 086).

CREATE TABLE feedback_entries (
  id            SERIAL PRIMARY KEY,
  category      VARCHAR(10) NOT NULL CHECK (category IN ('bug','suggestion','question','access')),
  subject       VARCHAR(150) NOT NULL,
  message       VARCHAR(2000) NOT NULL,
  page_path     VARCHAR(255) NULL,
  status        VARCHAR(8) NOT NULL DEFAULT 'new' CHECK (status IN ('new','reviewed','closed')),
  submitted_by  INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  submitted_at  TIMESTAMP NOT NULL,
  handled_by    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  handled_at    TIMESTAMP NULL,
  response_note VARCHAR(1000) NULL
);

CREATE INDEX idx_feedback_status ON feedback_entries (status, submitted_at);
CREATE INDEX idx_feedback_submitter ON feedback_entries (submitted_by, submitted_at);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('help.manage', 'Review and answer help feedback', 'مراجعة ملاحظات المساعدة والرد عليها', 'help')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code = 'help.manage'
ON CONFLICT DO NOTHING;

ALTER TABLE public.feedback_entries ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.feedback_entries;
CREATE POLICY nizam_app_full_access ON public.feedback_entries
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
