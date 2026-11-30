-- Nizam -- coherent identity: one person, many responsibilities, one account
-- (REQ-3.2).
--
-- Until now a portal account was matched to a person by convention:
--
--   * a teacher account was inferred from `teachers.teacher_code = users.username`
--     (or a shared e-mail address),
--   * a learner account from `students.student_code = users.username`,
--   * a guardian from the single `guardians.user_id` column.
--
-- Inference is ambiguous. Renaming a teacher code or changing an e-mail
-- silently moved portal access to another person, and there was no record of
-- who granted it. This migration makes the link an explicit, auditable row:
--
--   person_account_links        current state of each link (one active link
--                               per account+person type, one active account per
--                               person)
--   person_account_link_events  append-only history of every link and unlink
--
-- A person may hold several responsibilities: a teacher who is also a parent
-- has a teacher link and a guardian link on the same account. They are still
-- one person with one login.
--
-- Existing accounts are backfilled only where the old inference was
-- unambiguous (exactly one active match on either side). Anything ambiguous is
-- deliberately left unlinked: the school resolves it on the identity screen.

-- The two active_*_key columns are VIRTUAL, not STORED: MySQL refuses
-- CASCADE/SET NULL on the base column of a stored generated column, and
-- person_account_links.user_id is both a CASCADE foreign key and a base of
-- active_user_key. A virtual column recomputes on read, so the unique keys
-- still enforce one active link while the cascade keeps its meaning.
CREATE TABLE IF NOT EXISTS person_account_links (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NOT NULL,
  person_type     ENUM('teacher','guardian','student') NOT NULL,
  person_id       INT UNSIGNED NOT NULL,
  linked_at       DATETIME NOT NULL,
  linked_by       INT UNSIGNED NULL,
  unlinked_at     DATETIME NULL,
  unlinked_by     INT UNSIGNED NULL,
  unlink_reason   VARCHAR(255) NULL,
  active_user_key VARCHAR(80) GENERATED ALWAYS AS
                    (IF(unlinked_at IS NULL, CONCAT(user_id, ':', person_type), NULL)) VIRTUAL,
  active_person_key VARCHAR(80) GENERATED ALWAYS AS
                    (IF(unlinked_at IS NULL, CONCAT(person_type, ':', person_id), NULL)) VIRTUAL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pal_active_user (active_user_key),
  UNIQUE KEY uq_pal_active_person (active_person_key),
  KEY idx_pal_user (user_id, person_type, unlinked_at),
  KEY idx_pal_person (person_type, person_id, unlinked_at),
  CONSTRAINT fk_pal_user FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_pal_linked_by FOREIGN KEY (linked_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_pal_unlinked_by FOREIGN KEY (unlinked_by) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS person_account_link_events (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  link_id       INT UNSIGNED NOT NULL,
  action        ENUM('linked','unlinked') NOT NULL,
  actor_user_id INT UNSIGNED NULL,
  note          VARCHAR(255) NULL,
  happened_at   DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_pal_events_link (link_id, happened_at),
  CONSTRAINT fk_pal_events_link FOREIGN KEY (link_id) REFERENCES person_account_links(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_pal_events_actor FOREIGN KEY (actor_user_id) REFERENCES users(id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------- backfill
-- Guardians: the old column was already explicit, so it is a link.
INSERT IGNORE INTO person_account_links (user_id, person_type, person_id, linked_at)
SELECT u.id, 'guardian', g.id, NOW()
  FROM users u
  JOIN guardians g ON g.user_id = u.id
 WHERE NOT EXISTS (
   SELECT 1 FROM person_account_links l
    WHERE l.user_id = u.id AND l.person_type = 'guardian' AND l.unlinked_at IS NULL
 );

-- Teachers: only a teacher code that matches exactly one active teacher and
-- exactly one account.
INSERT IGNORE INTO person_account_links (user_id, person_type, person_id, linked_at)
SELECT u.id, 'teacher', t.id, NOW()
  FROM users u
  JOIN teachers t ON t.teacher_code = u.username AND t.status = 'active'
 WHERE NOT EXISTS (
   SELECT 1 FROM person_account_links l
    WHERE l.user_id = u.id AND l.person_type = 'teacher' AND l.unlinked_at IS NULL
 )
   AND (SELECT COUNT(*) FROM teachers t2 WHERE t2.teacher_code = u.username AND t2.status = 'active') = 1
   AND (SELECT COUNT(*) FROM users u2 WHERE u2.username = t.teacher_code) = 1;

-- Teachers matched by e-mail: the same two-sided uniqueness rule.
INSERT IGNORE INTO person_account_links (user_id, person_type, person_id, linked_at)
SELECT u.id, 'teacher', t.id, NOW()
  FROM users u
  JOIN teachers t ON t.email IS NOT NULL AND t.email <> ''
                  AND LOWER(t.email) = LOWER(u.email) AND t.status = 'active'
 WHERE NOT EXISTS (
   SELECT 1 FROM person_account_links l
    WHERE l.user_id = u.id AND l.person_type = 'teacher' AND l.unlinked_at IS NULL
 )
   AND (SELECT COUNT(*) FROM teachers t2
         WHERE t2.email IS NOT NULL AND t2.email <> ''
           AND LOWER(t2.email) = LOWER(u.email) AND t2.status = 'active') = 1
   AND (SELECT COUNT(*) FROM users u2
         WHERE u2.email IS NOT NULL AND u2.email <> ''
           AND LOWER(u2.email) = LOWER(t.email)) = 1;

-- Learners: a student code that matches exactly one account.
INSERT IGNORE INTO person_account_links (user_id, person_type, person_id, linked_at)
SELECT u.id, 'student', s.id, NOW()
  FROM users u
  JOIN students s ON s.student_code = u.username AND s.status = 'active'
 WHERE NOT EXISTS (
   SELECT 1 FROM person_account_links l
    WHERE l.user_id = u.id AND l.person_type = 'student' AND l.unlinked_at IS NULL
 )
   AND (SELECT COUNT(*) FROM students s2 WHERE s2.student_code = u.username AND s2.status = 'active') = 1
   AND (SELECT COUNT(*) FROM users u2 WHERE u2.username = s.student_code) = 1;

-- Every backfilled link gets its opening history row.
INSERT INTO person_account_link_events (link_id, action, actor_user_id, note, happened_at)
SELECT l.id, 'linked', NULL, 'backfilled from the legacy username match', l.linked_at
  FROM person_account_links l
 WHERE NOT EXISTS (SELECT 1 FROM person_account_link_events e WHERE e.link_id = l.id);
