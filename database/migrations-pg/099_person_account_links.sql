-- Nizam -- coherent identity links (PostgreSQL twin of 099).
--
-- See database/migrations/099_person_account_links.sql for the full reasoning.
-- PostgreSQL expresses "one active link" as a partial unique index instead of
-- a generated column, which is the native equivalent.

CREATE TABLE person_account_links (
  id            SERIAL PRIMARY KEY,
  user_id       INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  person_type   VARCHAR(12) NOT NULL,
  person_id     INTEGER NOT NULL,
  linked_at     TIMESTAMP NOT NULL,
  linked_by     INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  unlinked_at   TIMESTAMP NULL,
  unlinked_by   INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  unlink_reason VARCHAR(255) NULL,
  CONSTRAINT chk_pal_person_type CHECK (person_type IN ('teacher', 'guardian', 'student'))
);

CREATE UNIQUE INDEX uq_pal_active_user
  ON person_account_links (user_id, person_type) WHERE unlinked_at IS NULL;
CREATE UNIQUE INDEX uq_pal_active_person
  ON person_account_links (person_type, person_id) WHERE unlinked_at IS NULL;
CREATE INDEX idx_pal_user ON person_account_links (user_id, person_type, unlinked_at);
CREATE INDEX idx_pal_person ON person_account_links (person_type, person_id, unlinked_at);

CREATE TABLE person_account_link_events (
  id            SERIAL PRIMARY KEY,
  link_id       INTEGER NOT NULL REFERENCES person_account_links(id) ON DELETE CASCADE ON UPDATE CASCADE,
  action        VARCHAR(10) NOT NULL,
  actor_user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  note          VARCHAR(255) NULL,
  happened_at   TIMESTAMP NOT NULL,
  CONSTRAINT chk_pal_event_action CHECK (action IN ('linked', 'unlinked'))
);

CREATE INDEX idx_pal_events_link ON person_account_link_events (link_id, happened_at);

INSERT INTO person_account_links (user_id, person_type, person_id, linked_at)
SELECT u.id, 'guardian', g.id, NOW()
  FROM users u
  JOIN guardians g ON g.user_id = u.id
 WHERE NOT EXISTS (
   SELECT 1 FROM person_account_links l
    WHERE l.user_id = u.id AND l.person_type = 'guardian' AND l.unlinked_at IS NULL
 )
ON CONFLICT DO NOTHING;

INSERT INTO person_account_links (user_id, person_type, person_id, linked_at)
SELECT u.id, 'teacher', t.id, NOW()
  FROM users u
  JOIN teachers t ON t.teacher_code = u.username AND t.status = 'active'
 WHERE NOT EXISTS (
   SELECT 1 FROM person_account_links l
    WHERE l.user_id = u.id AND l.person_type = 'teacher' AND l.unlinked_at IS NULL
 )
   AND (SELECT COUNT(*) FROM teachers t2 WHERE t2.teacher_code = u.username AND t2.status = 'active') = 1
   AND (SELECT COUNT(*) FROM users u2 WHERE u2.username = t.teacher_code) = 1
ON CONFLICT DO NOTHING;

INSERT INTO person_account_links (user_id, person_type, person_id, linked_at)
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
           AND LOWER(u2.email) = LOWER(t.email)) = 1
ON CONFLICT DO NOTHING;

INSERT INTO person_account_links (user_id, person_type, person_id, linked_at)
SELECT u.id, 'student', s.id, NOW()
  FROM users u
  JOIN students s ON s.student_code = u.username AND s.status = 'active'
 WHERE NOT EXISTS (
   SELECT 1 FROM person_account_links l
    WHERE l.user_id = u.id AND l.person_type = 'student' AND l.unlinked_at IS NULL
 )
   AND (SELECT COUNT(*) FROM students s2 WHERE s2.student_code = u.username AND s2.status = 'active') = 1
   AND (SELECT COUNT(*) FROM users u2 WHERE u2.username = s.student_code) = 1
ON CONFLICT DO NOTHING;

INSERT INTO person_account_link_events (link_id, action, actor_user_id, note, happened_at)
SELECT l.id, 'linked', NULL, 'backfilled from the legacy username match', l.linked_at
  FROM person_account_links l
 WHERE NOT EXISTS (SELECT 1 FROM person_account_link_events e WHERE e.link_id = l.id);

ALTER TABLE public.person_account_links ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.person_account_links;
CREATE POLICY nizam_app_full_access ON public.person_account_links
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.person_account_link_events ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.person_account_link_events;
CREATE POLICY nizam_app_full_access ON public.person_account_link_events
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);
