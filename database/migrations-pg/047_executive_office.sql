-- Nizam -- Executive Office foundations (PostgreSQL twin of migration 047).
--
-- See database/migrations/047_executive_office.sql for the full reasoning.
-- Postgres translation notes: INT UNSIGNED AUTO_INCREMENT becomes an identity
-- column, inline ENUMs become VARCHAR + CHECK (the convention established in
-- 001), TINYINT(1) becomes SMALLINT holding 0/1 so the PHP layer keeps
-- reading (int) $row === 1 exactly as it did on MySQL, and the MySQL
-- ON UPDATE CURRENT_TIMESTAMP clauses are replaced by the shared
-- set_updated_at() trigger created in migration 001.

CREATE TABLE executive_positions (
  id           INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  code         VARCHAR(40)  NOT NULL,
  name_en      VARCHAR(80)  NOT NULL,
  name_ar      VARCHAR(80)  NOT NULL,
  rank         SMALLINT     NOT NULL DEFAULT 100,
  is_executive SMALLINT     NOT NULL DEFAULT 1,
  is_active    SMALLINT     NOT NULL DEFAULT 1,
  created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_executive_position_flags CHECK (is_executive IN (0, 1) AND is_active IN (0, 1))
);

CREATE UNIQUE INDEX uq_executive_position_code ON executive_positions (code);
CREATE INDEX idx_executive_position_order ON executive_positions (is_active, rank);

CREATE TRIGGER trg_executive_positions_updated_at
  BEFORE UPDATE ON executive_positions
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

CREATE TABLE executive_departments (
  id         INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  code       VARCHAR(40)  NOT NULL,
  name_en    VARCHAR(100) NOT NULL,
  name_ar    VARCHAR(100) NOT NULL,
  parent_id  INTEGER      NULL REFERENCES executive_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
  is_active  SMALLINT     NOT NULL DEFAULT 1,
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_executive_department_active CHECK (is_active IN (0, 1))
);

CREATE UNIQUE INDEX uq_executive_department_code ON executive_departments (code);
CREATE INDEX idx_executive_department_parent ON executive_departments (parent_id);

CREATE TRIGGER trg_executive_departments_updated_at
  BEFORE UPDATE ON executive_departments
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

CREATE TABLE executive_memberships (
  id            INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  -- No ON DELETE / ON UPDATE clause on the two identity keys: the identity
  -- CHECK below is what stops a membership that names neither a login nor a
  -- staff record, and MySQL refuses CHECK constraints on columns that carry a
  -- referential action. Omitting the clauses keeps the engines' defaults
  -- (delete RESTRICT, update NO ACTION), which is the same rejection an
  -- explicit RESTRICT gave.
  user_id       INTEGER NULL REFERENCES users(id),
  teacher_id    INTEGER NULL REFERENCES teachers(id),
  position_id   INTEGER NOT NULL REFERENCES executive_positions(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  department_id INTEGER NULL REFERENCES executive_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
  starts_on     DATE    NOT NULL,
  ends_on       DATE    NULL,
  status        VARCHAR(12) NOT NULL DEFAULT 'active',
  notes         TEXT    NULL,
  created_by    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_executive_membership_status CHECK (status IN ('active', 'suspended', 'ended')),
  -- A membership must name a person: either a login or a staff record.
  CONSTRAINT chk_executive_membership_identity CHECK (user_id IS NOT NULL OR teacher_id IS NOT NULL)
);

CREATE INDEX idx_executive_membership_user ON executive_memberships (user_id, status);
CREATE INDEX idx_executive_membership_teacher ON executive_memberships (teacher_id);
CREATE INDEX idx_executive_membership_department ON executive_memberships (department_id, status);
CREATE INDEX idx_executive_membership_position ON executive_memberships (position_id);

CREATE TRIGGER trg_executive_memberships_updated_at
  BEFORE UPDATE ON executive_memberships
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

CREATE TABLE executive_tasks (
  id                     INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  reference              VARCHAR(30)  NOT NULL,
  title                  VARCHAR(200) NOT NULL,
  description            TEXT         NULL,
  source                 VARCHAR(40)  NOT NULL DEFAULT 'manual',
  source_id              INTEGER      NULL,
  priority               VARCHAR(10)  NOT NULL DEFAULT 'normal',
  status                 VARCHAR(20)  NOT NULL DEFAULT 'new',
  department_id          INTEGER      NULL REFERENCES executive_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
  assignee_membership_id INTEGER      NULL REFERENCES executive_memberships(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_by             INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  start_on               DATE         NULL,
  due_on                 DATE         NULL,
  progress               SMALLINT     NOT NULL DEFAULT 0,
  submitted_at           TIMESTAMP    NULL,
  completed_at           TIMESTAMP    NULL,
  verified_by            INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  verified_at            TIMESTAMP    NULL,
  completion_note        TEXT         NULL,
  cancel_reason          TEXT         NULL,
  created_at             TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at             TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_executive_task_priority CHECK (priority IN ('low', 'normal', 'high', 'urgent', 'critical')),
  CONSTRAINT chk_executive_task_status CHECK (status IN (
    'new', 'assigned', 'acknowledged', 'in_progress', 'awaiting_review',
    'returned', 'completed', 'cancelled', 'on_hold'
  )),
  CONSTRAINT chk_executive_task_progress CHECK (progress BETWEEN 0 AND 100)
);

CREATE UNIQUE INDEX uq_executive_task_reference ON executive_tasks (reference);
CREATE INDEX idx_executive_task_status_due ON executive_tasks (status, due_on);
CREATE INDEX idx_executive_task_assignee ON executive_tasks (assignee_membership_id, status);
CREATE INDEX idx_executive_task_department ON executive_tasks (department_id, status);
CREATE INDEX idx_executive_task_source ON executive_tasks (source, source_id);

CREATE TRIGGER trg_executive_tasks_updated_at
  BEFORE UPDATE ON executive_tasks
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

CREATE TABLE executive_task_updates (
  id          INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  task_id     INTEGER NOT NULL REFERENCES executive_tasks(id) ON DELETE CASCADE ON UPDATE CASCADE,
  user_id     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  kind        VARCHAR(12) NOT NULL,
  status_from VARCHAR(20) NULL,
  status_to   VARCHAR(20) NULL,
  progress    SMALLINT    NULL,
  body        TEXT        NULL,
  created_at  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_executive_task_update_kind
    CHECK (kind IN ('created', 'status', 'progress', 'comment', 'assignment', 'review')),
  CONSTRAINT chk_executive_task_update_progress CHECK (progress IS NULL OR progress BETWEEN 0 AND 100)
);

CREATE INDEX idx_executive_task_update_task ON executive_task_updates (task_id, created_at);

CREATE TABLE executive_meetings (
  id             INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  title          VARCHAR(200) NOT NULL,
  purpose        TEXT         NULL,
  scheduled_at   TIMESTAMP    NOT NULL,
  location       VARCHAR(150) NULL,
  type           VARCHAR(15)  NOT NULL DEFAULT 'executive',
  status         VARCHAR(10)  NOT NULL DEFAULT 'scheduled',
  organizer_id   INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  minutes        TEXT         NULL,
  minutes_status VARCHAR(8)   NOT NULL DEFAULT 'none',
  approved_by    INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  approved_at    TIMESTAMP    NULL,
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_executive_meeting_type CHECK (type IN ('executive', 'departmental', 'emergency', 'review', 'other')),
  CONSTRAINT chk_executive_meeting_status CHECK (status IN ('scheduled', 'held', 'cancelled')),
  CONSTRAINT chk_executive_meeting_minutes CHECK (minutes_status IN ('none', 'draft', 'approved'))
);

CREATE INDEX idx_executive_meeting_time ON executive_meetings (scheduled_at, status);

CREATE TRIGGER trg_executive_meetings_updated_at
  BEFORE UPDATE ON executive_meetings
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

CREATE TABLE executive_meeting_attendees (
  id            INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  meeting_id    INTEGER NOT NULL REFERENCES executive_meetings(id) ON DELETE CASCADE ON UPDATE CASCADE,
  membership_id INTEGER NOT NULL REFERENCES executive_memberships(id) ON DELETE CASCADE ON UPDATE CASCADE,
  status        VARCHAR(10) NOT NULL DEFAULT 'invited',
  CONSTRAINT chk_executive_attendee_status CHECK (status IN ('invited', 'attended', 'absent', 'excused'))
);

CREATE UNIQUE INDEX uq_executive_attendee ON executive_meeting_attendees (meeting_id, membership_id);
CREATE INDEX idx_executive_attendee_membership ON executive_meeting_attendees (membership_id);

CREATE TABLE executive_decisions (
  id                  INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  reference           VARCHAR(30)  NOT NULL,
  subject             VARCHAR(200) NOT NULL,
  body                TEXT         NOT NULL,
  status              VARCHAR(15)  NOT NULL DEFAULT 'draft',
  department_id       INTEGER      NULL REFERENCES executive_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
  owner_membership_id INTEGER      NULL REFERENCES executive_memberships(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_by          INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  approved_by         INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  approved_at         TIMESTAMP    NULL,
  issued_on           DATE         NULL,
  effective_on        DATE         NULL,
  due_on              DATE         NULL,
  source_meeting_id   INTEGER      NULL REFERENCES executive_meetings(id) ON DELETE SET NULL ON UPDATE CASCADE,
  rejection_reason    TEXT         NULL,
  created_at          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_executive_decision_status CHECK (status IN (
    'draft', 'review', 'approved', 'issued', 'in_progress',
    'implemented', 'verified', 'closed', 'rejected', 'cancelled'
  ))
);

CREATE UNIQUE INDEX uq_executive_decision_reference ON executive_decisions (reference);
CREATE INDEX idx_executive_decision_status ON executive_decisions (status, due_on);
CREATE INDEX idx_executive_decision_department ON executive_decisions (department_id, status);

CREATE TRIGGER trg_executive_decisions_updated_at
  BEFORE UPDATE ON executive_decisions
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

CREATE TABLE executive_decision_actions (
  id          INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  decision_id INTEGER NOT NULL REFERENCES executive_decisions(id) ON DELETE CASCADE ON UPDATE CASCADE,
  user_id     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  action      VARCHAR(30) NOT NULL,
  comment     TEXT        NULL,
  created_at  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_executive_decision_action ON executive_decision_actions (decision_id, created_at);

CREATE TABLE executive_requests (
  id            INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  reference     VARCHAR(30)  NOT NULL,
  subject       VARCHAR(200) NOT NULL,
  description   TEXT         NULL,
  category      VARCHAR(40)  NOT NULL DEFAULT 'administrative',
  status        VARCHAR(15)  NOT NULL DEFAULT 'submitted',
  requester_id  INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  department_id INTEGER      NULL REFERENCES executive_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
  assignee_id   INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  decided_by    INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  decided_at    TIMESTAMP    NULL,
  decision_note TEXT         NULL,
  priority      VARCHAR(10)  NOT NULL DEFAULT 'normal',
  due_on        DATE         NULL,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_executive_request_status CHECK (status IN (
    'submitted', 'review', 'approved', 'rejected', 'in_progress', 'completed', 'closed', 'cancelled'
  )),
  CONSTRAINT chk_executive_request_priority CHECK (priority IN ('low', 'normal', 'high', 'urgent'))
);

CREATE UNIQUE INDEX uq_executive_request_reference ON executive_requests (reference);
CREATE INDEX idx_executive_request_status ON executive_requests (status, due_on);
CREATE INDEX idx_executive_request_requester ON executive_requests (requester_id, status);
CREATE INDEX idx_executive_request_assignee ON executive_requests (assignee_id, status);

CREATE TRIGGER trg_executive_requests_updated_at
  BEFORE UPDATE ON executive_requests
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

CREATE TABLE executive_correspondence (
  id              INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  reference       VARCHAR(30)  NOT NULL,
  direction       VARCHAR(10)  NOT NULL DEFAULT 'incoming',
  subject         VARCHAR(200) NOT NULL,
  sender          VARCHAR(150) NULL,
  recipient       VARCHAR(150) NULL,
  doc_date        DATE         NOT NULL,
  department_id   INTEGER      NULL REFERENCES executive_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
  confidentiality VARCHAR(12)  NOT NULL DEFAULT 'normal',
  status          VARCHAR(12)  NOT NULL DEFAULT 'registered',
  body            TEXT         NULL,
  created_by      INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_executive_correspondence_direction CHECK (direction IN ('incoming', 'outgoing', 'internal')),
  CONSTRAINT chk_executive_correspondence_confidentiality CHECK (confidentiality IN ('normal', 'restricted')),
  CONSTRAINT chk_executive_correspondence_status CHECK (status IN ('registered', 'in_progress', 'answered', 'archived'))
);

CREATE UNIQUE INDEX uq_executive_correspondence_reference ON executive_correspondence (reference);
CREATE INDEX idx_executive_correspondence_direction ON executive_correspondence (direction, doc_date);
CREATE INDEX idx_executive_correspondence_status ON executive_correspondence (status);

CREATE TRIGGER trg_executive_correspondence_updated_at
  BEFORE UPDATE ON executive_correspondence
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

-- One row per reminder already delivered, so the scheduled run is idempotent
-- even if it is executed twice in the same day or after a crash.
CREATE TABLE executive_reminders (
  id             INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  entity_type    VARCHAR(20) NOT NULL,
  entity_id      INTEGER     NOT NULL,
  threshold_days SMALLINT    NOT NULL,
  sent_at        TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX uq_executive_reminder ON executive_reminders (entity_type, entity_id, threshold_days);

INSERT INTO installed_modules
  (module_key, name_en, name_ar, description_en, description_ar, category, is_enabled, is_core, installed_at, updated_at)
SELECT 'executive_office', 'Executive Office', 'المكتب التنفيذي',
       'Executive coordination: organization, assignments, decisions, meetings, requests, correspondence and follow-up.',
       'تنسيق العمل التنفيذي: الهيكل التنظيمي، التكليفات، القرارات، الاجتماعات، الطلبات، المراسلات والمتابعة.',
       'governance', TRUE, FALSE, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM installed_modules WHERE module_key = 'executive_office');

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('executive.view', 'View Executive Office', 'عرض المكتب التنفيذي', 'executive'),
  ('executive.manage', 'Manage Executive Office', 'إدارة المكتب التنفيذي', 'executive'),
  ('executive.configure', 'Configure Executive Office', 'تهيئة المكتب التنفيذي', 'executive'),
  ('executive.tasks.manage', 'Create and assign executive tasks', 'إنشاء وإسناد المهام التنفيذية', 'executive'),
  ('executive.tasks.review', 'Review and verify executive tasks', 'مراجعة واعتماد المهام التنفيذية', 'executive'),
  ('executive.decisions.view', 'View executive decisions', 'عرض القرارات التنفيذية', 'executive'),
  ('executive.decisions.approve', 'Approve and issue executive decisions', 'اعتماد وإصدار القرارات التنفيذية', 'executive'),
  ('executive.meetings.view', 'View executive meetings', 'عرض الاجتماعات التنفيذية', 'executive'),
  ('executive.meetings.manage', 'Manage executive meetings', 'إدارة الاجتماعات التنفيذية', 'executive'),
  ('executive.requests.process', 'Process administrative requests', 'معالجة الطلبات الإدارية', 'executive'),
  ('executive.correspondence.view', 'View official correspondence', 'عرض المراسلات الرسمية', 'executive'),
  ('executive.correspondence.manage', 'Manage official correspondence', 'إدارة المراسلات الرسمية', 'executive'),
  ('executive.reports.view', 'View executive reports', 'عرض تقارير المكتب التنفيذي', 'executive')
ON CONFLICT (code) DO UPDATE
  SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

-- Every permission, including future ones, is granted to the system
-- administrator exactly as migration 021 (MySQL) / 025 (Postgres) established.
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('principal', 'director') AND p.code IN (
  'executive.view', 'executive.manage', 'executive.tasks.manage', 'executive.tasks.review',
  'executive.decisions.view', 'executive.decisions.approve', 'executive.meetings.view',
  'executive.meetings.manage', 'executive.requests.process', 'executive.correspondence.view',
  'executive.correspondence.manage', 'executive.reports.view'
)
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'student_affairs', 'attendance_officer', 'hr_officer', 'accountant', 'registrar', 'librarian', 'transport_manager', 'health_officer')
  AND p.code = 'executive.view'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN (
  'executive.view', 'executive.decisions.view', 'executive.meetings.view',
  'executive.correspondence.view', 'executive.reports.view'
)
ON CONFLICT DO NOTHING;

-- Suggested, fully editable position templates. No membership is created.
INSERT INTO executive_positions (code, name_en, name_ar, rank, is_executive, is_active)
SELECT templates.code, templates.name_en, templates.name_ar, templates.rank,
       templates.is_executive, templates.is_active
FROM (
  SELECT 'principal' AS code, 'Principal' AS name_en, 'مدير المدرسة' AS name_ar, 10 AS rank, 1 AS is_executive, 1 AS is_active
  UNION ALL SELECT 'deputy', 'Deputy Principal', 'وكيل المدرسة', 20, 1, 1
  UNION ALL SELECT 'executive_coordinator', 'Executive Office Coordinator', 'منسق المكتب التنفيذي', 30, 1, 1
  UNION ALL SELECT 'executive_secretary', 'Executive Secretary', 'أمين سر المكتب التنفيذي', 40, 1, 1
  UNION ALL SELECT 'admin_affairs', 'Administrative Affairs Coordinator', 'مسؤول الشؤون الإدارية', 50, 1, 1
  UNION ALL SELECT 'academic_affairs', 'Academic Affairs Coordinator', 'مسؤول الشؤون التعليمية', 60, 1, 1
  UNION ALL SELECT 'student_affairs', 'Student Affairs Coordinator', 'مسؤول شؤون الطلاب', 70, 1, 1
  UNION ALL SELECT 'quality', 'Quality and Follow-up Officer', 'مسؤول الجودة والمتابعة', 80, 1, 1
  UNION ALL SELECT 'documentation', 'Documentation and Correspondence Officer', 'مسؤول الوثائق والمراسلات', 90, 1, 1
) AS templates
WHERE NOT EXISTS (SELECT 1 FROM executive_positions WHERE code = templates.code);

-- RLS on every new table, matching migration 010's per-table pattern.
ALTER TABLE public.executive_positions ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_positions;
CREATE POLICY nizam_app_full_access ON public.executive_positions FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_departments ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_departments;
CREATE POLICY nizam_app_full_access ON public.executive_departments FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_memberships ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_memberships;
CREATE POLICY nizam_app_full_access ON public.executive_memberships FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_tasks ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_tasks;
CREATE POLICY nizam_app_full_access ON public.executive_tasks FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_task_updates ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_task_updates;
CREATE POLICY nizam_app_full_access ON public.executive_task_updates FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_meetings ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_meetings;
CREATE POLICY nizam_app_full_access ON public.executive_meetings FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_meeting_attendees ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_meeting_attendees;
CREATE POLICY nizam_app_full_access ON public.executive_meeting_attendees FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_decisions ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_decisions;
CREATE POLICY nizam_app_full_access ON public.executive_decisions FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_decision_actions ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_decision_actions;
CREATE POLICY nizam_app_full_access ON public.executive_decision_actions FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_requests ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_requests;
CREATE POLICY nizam_app_full_access ON public.executive_requests FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_correspondence ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_correspondence;
CREATE POLICY nizam_app_full_access ON public.executive_correspondence FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_reminders ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_reminders;
CREATE POLICY nizam_app_full_access ON public.executive_reminders FOR ALL TO nizam_app USING (true) WITH CHECK (true);
