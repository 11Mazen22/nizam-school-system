-- Nizam -- academic support / intervention plans
-- (PostgreSQL twin of migration 051).
--
-- See database/migrations/051_interventions.sql for the full reasoning. A plan
-- records what was observed, what the target is, who owns it, what has been
-- done, and how it ended. It is not a grade and it never writes to assessments,
-- attendance or behaviour -- those remain the evidence it points at.
--
-- Permissions are the existing welfare.view / welfare.manage pair: support
-- planning is student welfare work, and inventing a second permission family
-- for it would split one responsibility across two switches. This twin therefore
-- seeds no permissions of its own.

CREATE TABLE intervention_plans (
  id               INTEGER      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  academic_year_id INTEGER      NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE ON UPDATE CASCADE,
  student_id       INTEGER      NOT NULL REFERENCES students(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  class_id         INTEGER      NULL REFERENCES classes(id) ON DELETE SET NULL ON UPDATE CASCADE,
  subject_id       INTEGER      NULL REFERENCES subjects(id) ON DELETE SET NULL ON UPDATE CASCADE,
  reason           VARCHAR(12)  NOT NULL DEFAULT 'performance',
  concern          TEXT         NOT NULL,
  baseline         VARCHAR(255) NULL,
  target           VARCHAR(255) NOT NULL,
  owner_user_id    INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  started_on       DATE         NOT NULL,
  review_on        DATE         NULL,
  status           VARCHAR(12)  NOT NULL DEFAULT 'open',
  outcome          TEXT         NULL,
  closed_on        DATE         NULL,
  created_by       INTEGER      NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_intervention_reason CHECK (reason IN (
    'attendance', 'performance', 'homework', 'behaviour', 'curriculum', 'other'
  )),
  CONSTRAINT chk_intervention_status CHECK (status IN ('open', 'monitoring', 'achieved', 'closed'))
);

COMMENT ON COLUMN intervention_plans.class_id IS 'enrolment snapshot when the plan was opened';
COMMENT ON COLUMN intervention_plans.subject_id IS 'focus subject, when the concern is subject-specific';
COMMENT ON COLUMN intervention_plans.baseline IS 'the measured starting point, in the school own words';

CREATE INDEX idx_intervention_year_status ON intervention_plans (academic_year_id, status, review_on);
CREATE INDEX idx_intervention_student ON intervention_plans (student_id, status);
CREATE INDEX idx_intervention_owner ON intervention_plans (owner_user_id, status);

CREATE TRIGGER trg_intervention_plans_updated_at
  BEFORE UPDATE ON intervention_plans
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

-- Every follow-up is appended, never edited over: the history of a support
-- plan is the point, not just its final line.
CREATE TABLE intervention_updates (
  id              INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  intervention_id INTEGER NOT NULL REFERENCES intervention_plans(id) ON DELETE CASCADE ON UPDATE CASCADE,
  note            TEXT    NOT NULL,
  progress        VARCHAR(10) NOT NULL DEFAULT 'on_track',
  recorded_on     DATE    NOT NULL,
  recorded_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_intervention_update_progress CHECK (progress IN ('on_track', 'improved', 'concern', 'no_change'))
);

CREATE INDEX idx_intervention_update_plan ON intervention_updates (intervention_id, recorded_on);

ALTER TABLE public.intervention_plans ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.intervention_plans;
CREATE POLICY nizam_app_full_access ON public.intervention_plans FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.intervention_updates ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.intervention_updates;
CREATE POLICY nizam_app_full_access ON public.intervention_updates FOR ALL TO nizam_app USING (true) WITH CHECK (true);
