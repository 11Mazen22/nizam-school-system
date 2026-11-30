-- Nizam -- Executive Office document management and delegated authority
-- (PostgreSQL twin of migration 048).
--
-- See database/migrations/048_executive_documents_delegations.sql for the full
-- reasoning. Files are stored outside the document root and served through a
-- permission-checked controller; document links are polymorphic by design
-- because one document may support several matters.

CREATE TABLE executive_documents (
  id                  INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  reference           VARCHAR(30)  NOT NULL,
  title               VARCHAR(200) NOT NULL,
  description         TEXT         NULL,
  category            VARCHAR(40)  NOT NULL DEFAULT 'general',
  confidentiality     VARCHAR(12)  NOT NULL DEFAULT 'normal',
  status              VARCHAR(10)  NOT NULL DEFAULT 'active',
  owner_membership_id INTEGER      NULL REFERENCES executive_memberships(id) ON DELETE SET NULL ON UPDATE CASCADE,
  department_id       INTEGER      NULL REFERENCES executive_departments(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_by          INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_executive_document_confidentiality CHECK (confidentiality IN ('normal', 'restricted')),
  CONSTRAINT chk_executive_document_status CHECK (status IN ('active', 'archived'))
);

CREATE UNIQUE INDEX uq_executive_document_reference ON executive_documents (reference);
CREATE INDEX idx_executive_document_status ON executive_documents (status, category);
CREATE INDEX idx_executive_document_department ON executive_documents (department_id);

CREATE TRIGGER trg_executive_documents_updated_at
  BEFORE UPDATE ON executive_documents
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

CREATE TABLE executive_document_versions (
  id              INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  document_id     INTEGER      NOT NULL REFERENCES executive_documents(id) ON DELETE CASCADE ON UPDATE CASCADE,
  version_no      SMALLINT     NOT NULL,
  original_name   VARCHAR(255) NOT NULL,
  stored_name     VARCHAR(255) NOT NULL,
  mime_type       VARCHAR(120) NOT NULL,
  size_bytes      INTEGER      NOT NULL,
  checksum_sha256 CHAR(64)     NOT NULL,
  uploaded_by     INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX uq_executive_document_version ON executive_document_versions (document_id, version_no);
CREATE INDEX idx_executive_document_version_file ON executive_document_versions (stored_name);

CREATE TABLE executive_document_links (
  id          INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  document_id INTEGER     NOT NULL REFERENCES executive_documents(id) ON DELETE CASCADE ON UPDATE CASCADE,
  entity_type VARCHAR(20) NOT NULL,
  entity_id   INTEGER     NOT NULL,
  created_by  INTEGER     NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_executive_document_link_entity
    CHECK (entity_type IN ('task', 'decision', 'meeting', 'request', 'correspondence'))
);

CREATE UNIQUE INDEX uq_executive_document_link ON executive_document_links (document_id, entity_type, entity_id);
CREATE INDEX idx_executive_document_link_entity ON executive_document_links (entity_type, entity_id);

CREATE TABLE executive_delegations (
  id                      INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  -- Plain references: MySQL cannot combine the distinctness CHECK below with a
  -- referential action on the same columns, so both trees use the defaults
  -- (delete RESTRICT, update NO ACTION) and a delegation stays put.
  delegator_membership_id INTEGER     NOT NULL REFERENCES executive_memberships(id),
  delegate_membership_id  INTEGER     NOT NULL REFERENCES executive_memberships(id),
  scope                   VARCHAR(10) NOT NULL DEFAULT 'tasks',
  starts_on               DATE        NOT NULL,
  ends_on                 DATE        NOT NULL,
  status                  VARCHAR(10) NOT NULL DEFAULT 'pending',
  reason                  TEXT        NULL,
  created_by              INTEGER     NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  approved_by             INTEGER     NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  approved_at             TIMESTAMP   NULL,
  revoked_by              INTEGER     NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  revoked_at              TIMESTAMP   NULL,
  revocation_reason       TEXT        NULL,
  created_at              TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at              TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_executive_delegation_scope CHECK (scope IN ('tasks', 'approvals', 'all')),
  CONSTRAINT chk_executive_delegation_status CHECK (status IN ('pending', 'active', 'revoked', 'expired')),
  CONSTRAINT chk_executive_delegation_distinct CHECK (delegator_membership_id <> delegate_membership_id),
  CONSTRAINT chk_executive_delegation_dates CHECK (ends_on >= starts_on)
);

CREATE INDEX idx_executive_delegation_delegate
  ON executive_delegations (delegate_membership_id, status, starts_on, ends_on);
CREATE INDEX idx_executive_delegation_delegator
  ON executive_delegations (delegator_membership_id, status);

CREATE TRIGGER trg_executive_delegations_updated_at
  BEFORE UPDATE ON executive_delegations
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

-- Attribution for actions taken under delegated authority. The acting user
-- remains the actor; the delegator and delegation are preserved alongside.
ALTER TABLE executive_tasks
  ADD COLUMN acting_delegation_id INTEGER NULL REFERENCES executive_delegations(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD COLUMN verified_for_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE executive_task_updates
  ADD COLUMN delegation_id INTEGER NULL REFERENCES executive_delegations(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD COLUMN acting_for_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE executive_decisions
  ADD COLUMN acting_delegation_id INTEGER NULL REFERENCES executive_delegations(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD COLUMN approved_for_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE executive_decision_actions
  ADD COLUMN delegation_id INTEGER NULL REFERENCES executive_delegations(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD COLUMN acting_for_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE executive_requests
  ADD COLUMN acting_delegation_id INTEGER NULL REFERENCES executive_delegations(id) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD COLUMN decided_for_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE;

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('executive.documents.view', 'View executive documents', 'عرض وثائق المكتب التنفيذي', 'executive'),
  ('executive.documents.manage', 'Manage executive documents', 'إدارة وثائق المكتب التنفيذي', 'executive'),
  ('executive.documents.confidential', 'Access confidential executive documents', 'الوصول إلى الوثائق التنفيذية المقيدة', 'executive'),
  ('executive.delegations.view', 'View delegated authority', 'عرض التفويضات', 'executive'),
  ('executive.delegations.manage', 'Manage delegated authority', 'إدارة التفويضات', 'executive')
ON CONFLICT (code) DO UPDATE
  SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner') AND p.code IN (
  'executive.documents.view', 'executive.documents.manage', 'executive.documents.confidential',
  'executive.delegations.view', 'executive.delegations.manage'
)
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('principal', 'director') AND p.code IN (
  'executive.documents.view', 'executive.documents.manage', 'executive.documents.confidential',
  'executive.delegations.view', 'executive.delegations.manage'
)
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('executive.documents.view', 'executive.delegations.view')
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'student_affairs', 'attendance_officer', 'hr_officer', 'accountant', 'registrar', 'librarian', 'transport_manager', 'health_officer')
  AND p.code = 'executive.delegations.view'
ON CONFLICT DO NOTHING;

ALTER TABLE public.executive_documents ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_documents;
CREATE POLICY nizam_app_full_access ON public.executive_documents FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_document_versions ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_document_versions;
CREATE POLICY nizam_app_full_access ON public.executive_document_versions FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_document_links ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_document_links;
CREATE POLICY nizam_app_full_access ON public.executive_document_links FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.executive_delegations ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.executive_delegations;
CREATE POLICY nizam_app_full_access ON public.executive_delegations FOR ALL TO nizam_app USING (true) WITH CHECK (true);
