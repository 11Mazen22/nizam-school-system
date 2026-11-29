-- Nizam School Management System
-- Migration 076: school improvement plans (goal -> action -> evidence -> review).
--
-- The curriculum review cycle (migration 069) closes the loop for teaching and
-- learning. This is the institution-level loop: a plan names what the school
-- wants to change, why it matters, how success will be measured and who owns
-- it; each goal carries concrete actions; an action cannot be called done
-- without evidence; a goal cannot be reviewed until its actions are finished;
-- and the plan cannot be completed while any goal is still unreviewed.
--
--   improvement_plans     one cycle, draft -> active -> completed/cancelled
--   improvement_goals     what will change, with a baseline, target and measure
--   improvement_actions   the work, planned -> in_progress -> done/cancelled
--   improvement_evidence  the proof attached to an action
--
-- Nothing is seeded: a school starts with an empty plan book.

CREATE TABLE IF NOT EXISTS improvement_plans (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference      VARCHAR(30) NOT NULL,
  title          VARCHAR(190) NOT NULL,
  summary        TEXT NULL,
  academic_year_id INT UNSIGNED NULL,
  owner_id       INT UNSIGNED NULL,
  status         ENUM('draft','active','completed','cancelled') NOT NULL DEFAULT 'draft',
  started_on     DATE NULL,
  completed_by   INT UNSIGNED NULL,
  completed_at   DATETIME NULL,
  cancelled_by   INT UNSIGNED NULL,
  cancelled_at   DATETIME NULL,
  cancel_reason  VARCHAR(500) NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_improvement_plans_reference (reference),
  KEY idx_improvement_plans_status (status, created_at),
  CONSTRAINT fk_improvement_plans_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_improvement_plans_owner
    FOREIGN KEY (owner_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_improvement_plans_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_improvement_plans_completer
    FOREIGN KEY (completed_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_improvement_plans_canceller
    FOREIGN KEY (cancelled_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS improvement_goals (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_id      INT UNSIGNED NOT NULL,
  seq          SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  title        VARCHAR(190) NOT NULL,
  baseline     VARCHAR(500) NULL,
  target       VARCHAR(500) NOT NULL,
  measure      VARCHAR(500) NULL,
  due_on       DATE NULL,
  status       ENUM('open','achieved','not_achieved') NOT NULL DEFAULT 'open',
  reviewed_by  INT UNSIGNED NULL,
  reviewed_at  DATETIME NULL,
  verdict_note VARCHAR(1000) NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_improvement_goal_seq (plan_id, seq),
  KEY idx_improvement_goals_status (plan_id, status),
  CONSTRAINT fk_improvement_goals_plan
    FOREIGN KEY (plan_id) REFERENCES improvement_plans(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_improvement_goals_reviewer
    FOREIGN KEY (reviewed_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS improvement_actions (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  goal_id        INT UNSIGNED NOT NULL,
  description    VARCHAR(500) NOT NULL,
  owner_id       INT UNSIGNED NULL,
  due_on         DATE NULL,
  status         ENUM('planned','in_progress','done','cancelled') NOT NULL DEFAULT 'planned',
  started_at     DATETIME NULL,
  completed_at   DATETIME NULL,
  cancelled_at   DATETIME NULL,
  cancel_reason  VARCHAR(500) NULL,
  created_by     INT UNSIGNED NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_improvement_actions_goal (goal_id, status),
  CONSTRAINT fk_improvement_actions_goal
    FOREIGN KEY (goal_id) REFERENCES improvement_goals(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_improvement_actions_owner
    FOREIGN KEY (owner_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_improvement_actions_creator
    FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS improvement_evidence (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  action_id  INT UNSIGNED NOT NULL,
  note       VARCHAR(1000) NOT NULL,
  added_by   INT UNSIGNED NULL,
  added_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_improvement_evidence_action (action_id, added_at),
  CONSTRAINT fk_improvement_evidence_action
    FOREIGN KEY (action_id) REFERENCES improvement_actions(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_improvement_evidence_actor
    FOREIGN KEY (added_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permissions (code, name_en, name_ar, module) VALUES
  ('improvement.view', 'View school improvement plans', 'عرض خطط تحسين المدرسة', 'operations'),
  ('improvement.manage', 'Create and run improvement plans', 'إنشاء خطط التحسين وتنفيذها', 'operations'),
  ('improvement.review', 'Review improvement goals', 'مراجعة أهداف التحسين', 'operations');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('admin', 'owner', 'principal', 'director')
  AND p.code IN ('improvement.view', 'improvement.manage', 'improvement.review');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code IN ('staff', 'teacher', 'class_teacher', 'student_affairs', 'hr_officer', 'registrar')
  AND p.code IN ('improvement.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.code = 'auditor' AND p.code IN ('improvement.view');
