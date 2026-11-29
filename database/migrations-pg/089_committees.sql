-- Nizam -- the committee layer (PostgreSQL twin of 089).
--
-- See database/migrations/089_committees.sql for the full reasoning. Four
-- additive tables, no seeded rows, nothing hard-deleted.

CREATE TABLE committees (
  id         SERIAL PRIMARY KEY,
  code       VARCHAR(30)  NOT NULL UNIQUE,
  name_en    VARCHAR(150) NOT NULL,
  name_ar    VARCHAR(150) NOT NULL,
  purpose    VARCHAR(1000) NULL,
  kind       VARCHAR(8)   NOT NULL DEFAULT 'standing',
  is_active  SMALLINT     NOT NULL DEFAULT 1,
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_committee_kind CHECK (kind IN ('standing', 'ad_hoc')),
  CONSTRAINT chk_committee_active CHECK (is_active IN (0, 1))
);

CREATE TABLE committee_members (
  id           SERIAL PRIMARY KEY,
  committee_id INTEGER NOT NULL REFERENCES committees(id) ON DELETE CASCADE ON UPDATE CASCADE,
  user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  seat         VARCHAR(9) NOT NULL DEFAULT 'member',
  appointed_at DATE NOT NULL,
  ended_at     DATE NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_committee_seat CHECK (seat IN ('chair', 'secretary', 'member'))
);

CREATE INDEX idx_committee_members_active ON committee_members (committee_id, ended_at, seat);
CREATE INDEX idx_committee_members_user ON committee_members (user_id, ended_at);

CREATE TABLE committee_meetings (
  id           SERIAL PRIMARY KEY,
  committee_id INTEGER NOT NULL REFERENCES committees(id) ON DELETE CASCADE ON UPDATE CASCADE,
  scheduled_at TIMESTAMP NOT NULL,
  location     VARCHAR(150) NULL,
  agenda       VARCHAR(2000) NULL,
  minutes      TEXT NULL,
  status       VARCHAR(9) NOT NULL DEFAULT 'planned',
  held_at      TIMESTAMP NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_committee_meeting_status CHECK (status IN ('planned', 'held', 'cancelled'))
);

CREATE INDEX idx_committee_meetings ON committee_meetings (committee_id, scheduled_at);

CREATE TABLE committee_actions (
  id            SERIAL PRIMARY KEY,
  committee_id  INTEGER NOT NULL REFERENCES committees(id) ON DELETE CASCADE ON UPDATE CASCADE,
  meeting_id    INTEGER NULL REFERENCES committee_meetings(id) ON DELETE SET NULL ON UPDATE CASCADE,
  title         VARCHAR(200) NOT NULL,
  owner_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  due_date      DATE NOT NULL,
  status        VARCHAR(9) NOT NULL DEFAULT 'open',
  completed_at  TIMESTAMP NULL,
  outcome       VARCHAR(1000) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_committee_action_status CHECK (status IN ('open', 'done', 'cancelled'))
);

CREATE INDEX idx_committee_actions_open ON committee_actions (committee_id, status, due_date);
CREATE INDEX idx_committee_actions_owner ON committee_actions (owner_user_id, status);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('committees.view', 'View committees, meetings and actions', 'عرض اللجان والاجتماعات والقرارات', 'committees'),
  ('committees.manage', 'Manage committees, meetings and actions', 'إدارة اللجان والاجتماعات والقرارات', 'committees')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('committees.view', 'committees.manage')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'student_affairs', 'registrar', 'hr_officer')
  AND p.code = 'committees.view'
ON CONFLICT DO NOTHING;

ALTER TABLE public.committees ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.committees;
CREATE POLICY nizam_app_full_access ON public.committees
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.committee_members ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.committee_members;
CREATE POLICY nizam_app_full_access ON public.committee_members
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.committee_meetings ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.committee_meetings;
CREATE POLICY nizam_app_full_access ON public.committee_meetings
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.committee_actions ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.committee_actions;
CREATE POLICY nizam_app_full_access ON public.committee_actions
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
