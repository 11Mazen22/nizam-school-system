-- Nizam -- controlled timetable publication (REQ-11.3).
--
-- A timetable that has been issued to staff is a controlled state, not just
-- whatever the grid happens to contain. Publishing records who issued which
-- version and a fingerprint of the exact slots that were issued. If the grid
-- later changes, the state is visibly stale until a new version is published.
--
-- Withdrawing is recorded too; neither publish nor withdraw is ever erased.

CREATE TABLE timetable_publications (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  academic_year_id INT UNSIGNED NOT NULL,
  version          INT UNSIGNED NOT NULL DEFAULT 0,
  slot_count       INT UNSIGNED NOT NULL DEFAULT 0,
  snapshot_hash    CHAR(64) NOT NULL,
  published_by     INT UNSIGNED NULL,
  published_at     DATETIME NULL,
  withdrawn_by     INT UNSIGNED NULL,
  withdrawn_at     DATETIME NULL,
  note             VARCHAR(255) NULL,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_timetable_publication_year (academic_year_id),
  CONSTRAINT fk_timetable_publication_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
  CONSTRAINT fk_timetable_publication_publisher FOREIGN KEY (published_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_timetable_publication_withdrawer FOREIGN KEY (withdrawn_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE timetable_publication_events (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  academic_year_id INT UNSIGNED NOT NULL,
  action           ENUM('published','withdrawn') NOT NULL,
  version          INT UNSIGNED NOT NULL,
  slot_count       INT UNSIGNED NOT NULL,
  snapshot_hash    CHAR(64) NOT NULL,
  actor_user_id    INT UNSIGNED NULL,
  note             VARCHAR(255) NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_timetable_event_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE CASCADE,
  CONSTRAINT fk_timetable_event_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_timetable_event_year (academic_year_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
