-- Nizam -- finance segregation of duties and period locking (PostgreSQL twin of 083).

CREATE TABLE finance_periods (
  id           SERIAL PRIMARY KEY,
  label        VARCHAR(120) NOT NULL UNIQUE,
  starts_on    DATE NOT NULL,
  ends_on      DATE NOT NULL,
  status       VARCHAR(6) NOT NULL DEFAULT 'open' CHECK (status IN ('open','closed')),
  closed_by    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  closed_at    TIMESTAMP NULL,
  close_reason VARCHAR(500) NULL,
  created_by   INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_finance_period_dates ON finance_periods (starts_on, ends_on);
CREATE INDEX idx_finance_period_status ON finance_periods (status);

CREATE TABLE finance_approval_limits (
  id         SERIAL PRIMARY KEY,
  user_id    INTEGER NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  max_amount NUMERIC(12,2) NOT NULL,
  set_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE finance_waivers (
  id            SERIAL PRIMARY KEY,
  invoice_id    INTEGER NOT NULL REFERENCES student_invoices(id) ON DELETE CASCADE ON UPDATE CASCADE,
  amount        NUMERIC(10,2) NOT NULL,
  reason        VARCHAR(500) NOT NULL,
  status        VARCHAR(8) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected')),
  requested_by  INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  requested_at  TIMESTAMP NOT NULL,
  decided_by    INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  decided_at    TIMESTAMP NULL,
  decision_note VARCHAR(500) NULL
);

CREATE INDEX idx_finance_waivers_invoice ON finance_waivers (invoice_id, status);
CREATE INDEX idx_finance_waivers_status ON finance_waivers (status, requested_at);

INSERT INTO permissions (code, name_en, name_ar, module) VALUES
  ('finance.approve', 'Approve waivers, close finance periods and set limits', 'اعتماد الإعفاءات وإغلاق الفترات المالية', 'finance')
ON CONFLICT (code) DO UPDATE SET name_en = EXCLUDED.name_en, name_ar = EXCLUDED.name_ar, module = EXCLUDED.module;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code = 'finance.approve'
ON CONFLICT DO NOTHING;

ALTER TABLE public.finance_periods ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.finance_periods;
CREATE POLICY nizam_app_full_access ON public.finance_periods
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.finance_approval_limits ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.finance_approval_limits;
CREATE POLICY nizam_app_full_access ON public.finance_approval_limits
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.finance_waivers ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.finance_waivers;
CREATE POLICY nizam_app_full_access ON public.finance_waivers
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
