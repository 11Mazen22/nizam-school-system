-- Nizam -- the operating calendar (REQ-A.3).
--
-- The calendar screen already merges terms, assessments, homework, projects and
-- tasks into one dated read model. What it could not express is the school's
-- own operating pattern: which weekdays the school actually teaches, and which
-- processes repeat every week for the whole year.
--
--   operating_weekdays  per year, per weekday: does the school operate?
--   calendar_routines   weekly recurring processes (assembly, duty, meeting)
--
-- Deliberate limits:
--   * no operating pattern is seeded -- a year with no configuration reports the
--     documented default (Saturday to Thursday) and says it is a default;
--   * a routine must land on a weekday the school operates, otherwise it is a
--     reminder about a day nobody is there;
--   * routines are deactivated, never deleted, so the year's pattern stays
--     explainable after it changes.

CREATE TABLE IF NOT EXISTS operating_weekdays (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  academic_year_id INT UNSIGNED NOT NULL,
  weekday          TINYINT UNSIGNED NOT NULL COMMENT '1=Monday .. 7=Sunday (ISO-8601)',
  is_operating     TINYINT(1) NOT NULL DEFAULT 1,
  updated_by       INT UNSIGNED NULL,
  updated_at       DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_operating_weekday (academic_year_id, weekday),
  CONSTRAINT fk_operating_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_operating_actor FOREIGN KEY (updated_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_operating_weekday CHECK (weekday BETWEEN 1 AND 7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS calendar_routines (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  academic_year_id INT UNSIGNED NOT NULL,
  title_en         VARCHAR(180) NOT NULL,
  title_ar         VARCHAR(180) NOT NULL,
  weekday          TINYINT UNSIGNED NOT NULL,
  event_type       ENUM('holiday','closure','event','meeting','deadline','note') NOT NULL DEFAULT 'event',
  audience         ENUM('all','staff','students','families') NOT NULL DEFAULT 'all',
  notes            TEXT NULL,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  created_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_routines_year (academic_year_id, weekday, is_active),
  CONSTRAINT fk_routines_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_routines_creator FOREIGN KEY (created_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_routines_weekday CHECK (weekday BETWEEN 1 AND 7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
