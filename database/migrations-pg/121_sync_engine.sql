-- Nizam (PostgreSQL) -- unified offline synchronization engine, twin of 121.
-- See database/migrations/121_sync_engine.sql for the design notes.
--
-- One capture function serves all thirteen synced tables: it serializes the
-- row, strips the sensitive roster fields (same minimization as the MySQL
-- twin's explicit JSON_OBJECT lists), resolves the tenant from the owning
-- row, and appends to sync_changes. Dollar-quoted body is safe for the
-- migration runner's statement splitter.

CREATE TABLE sync_devices (
  id                SERIAL PRIMARY KEY,
  user_id           INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  school_id         INTEGER NULL REFERENCES schools(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  device_uid        CHAR(36) NOT NULL,
  name              VARCHAR(120) NOT NULL,
  platform          VARCHAR(16) NOT NULL CHECK (platform IN ('pwa','android','gateway')),
  token_digest      CHAR(64) NULL,
  session_epoch     INTEGER NOT NULL DEFAULT 0,
  lease_expires_at  TIMESTAMP NULL,
  lease_roles       TEXT NULL,
  lease_permissions TEXT NULL,
  lease_operations  TEXT NULL,
  last_seen_at      TIMESTAMP NULL,
  last_sync_seq     BIGINT NOT NULL DEFAULT 0,
  revoked_at        TIMESTAMP NULL,
  revoked_by        INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_sync_device_uid UNIQUE (user_id, device_uid)
);
CREATE UNIQUE INDEX uq_sync_device_token ON sync_devices (token_digest);
CREATE INDEX idx_sync_device_user ON sync_devices (user_id, revoked_at);
CREATE TRIGGER trg_sync_devices_updated_at
  BEFORE UPDATE ON sync_devices
  FOR EACH ROW EXECUTE FUNCTION set_updated_at();

CREATE TABLE sync_changes (
  seq         BIGSERIAL PRIMARY KEY,
  school_id   INTEGER NULL REFERENCES schools(id) ON DELETE CASCADE ON UPDATE CASCADE,
  entity_type VARCHAR(40) NOT NULL,
  entity_id   INTEGER NOT NULL,
  op          VARCHAR(8) NOT NULL CHECK (op IN ('upsert','delete')),
  payload     JSONB NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_sync_changes_school_seq ON sync_changes (school_id, seq);
CREATE INDEX idx_sync_changes_entity ON sync_changes (entity_type, entity_id);

CREATE TABLE sync_operations (
  id            SERIAL PRIMARY KEY,
  operation_id  CHAR(36) NOT NULL,
  device_id     INTEGER NOT NULL REFERENCES sync_devices(id) ON DELETE CASCADE ON UPDATE CASCADE,
  user_id       INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
  school_id     INTEGER NULL REFERENCES schools(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  entity_type   VARCHAR(40) NOT NULL,
  entity_id     INTEGER NULL,
  action        VARCHAR(40) NOT NULL,
  base_version  VARCHAR(40) NULL,
  payload       JSONB NOT NULL,
  status        VARCHAR(20) NOT NULL DEFAULT 'pending_review'
                  CHECK (status IN ('accepted','rejected','conflicted','pending_review')),
  result        JSONB NULL,
  conflict      JSONB NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at  TIMESTAMP NULL,
  resolved_by   INTEGER NULL REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  resolved_at   TIMESTAMP NULL,
  resolution    VARCHAR(20) NULL
                  CHECK (resolution IN ('accept_local','keep_server','discard')),
  CONSTRAINT uq_sync_operation UNIQUE (operation_id)
);
CREATE INDEX idx_sync_operations_device ON sync_operations (device_id, created_at);
CREATE INDEX idx_sync_operations_status ON sync_operations (status, created_at);

CREATE FUNCTION sync_capture() RETURNS trigger
LANGUAGE plpgsql
SET search_path = public, pg_temp
AS $$
DECLARE
  rec      JSONB;
  payload  JSONB;
  sid      INTEGER;
  excluded TEXT[] := ARRAY[
    'national_id','source_student_code','gender','gender_source','date_of_birth',
    'religion','inclusion_category','religion_source','second_language',
    'second_language_source','phone','guardian_phone','address',
    'class_attribute_raw','import_source','class_attribute_source','email'
  ];
BEGIN
  IF TG_OP = 'DELETE' THEN
    rec := to_jsonb(OLD);
    payload := jsonb_build_object('id', OLD.id);
  ELSE
    rec := to_jsonb(NEW);
    IF TG_TABLE_NAME IN ('students','teachers') THEN
      payload := rec - excluded - ARRAY['notes'];
    ELSE
      payload := rec - excluded;
    END IF;
  END IF;

  CASE TG_TABLE_NAME
    WHEN 'classes', 'subjects', 'students', 'teachers', 'announcements' THEN
      sid := (rec->>'school_id')::INTEGER;
    WHEN 'student_enrollments', 'exam_scores' THEN
      SELECT school_id INTO sid FROM students WHERE id = (rec->>'student_id')::INTEGER;
    WHEN 'teacher_assignments' THEN
      SELECT school_id INTO sid FROM teachers WHERE id = (rec->>'teacher_id')::INTEGER;
    WHEN 'timetables', 'homework_assignments', 'attendance_records' THEN
      SELECT school_id INTO sid FROM classes WHERE id = (rec->>'class_id')::INTEGER;
    WHEN 'exam_sittings' THEN
      SELECT school_id INTO sid FROM classes WHERE id = (rec->>'class_id')::INTEGER;
      IF sid IS NULL THEN
        SELECT school_id INTO sid FROM academic_years WHERE id = (rec->>'academic_year_id')::INTEGER;
      END IF;
    WHEN 'notifications' THEN
      SELECT school_id INTO sid FROM users WHERE id = (rec->>'user_id')::INTEGER;
  END CASE;

  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (sid, TG_TABLE_NAME, (rec->>'id')::INTEGER,
          CASE WHEN TG_OP = 'DELETE' THEN 'delete' ELSE 'upsert' END,
          payload);

  IF TG_OP = 'DELETE' THEN
    RETURN OLD;
  END IF;
  RETURN NEW;
END $$;

CREATE TRIGGER sync_capture_classes AFTER INSERT OR UPDATE OR DELETE ON classes
  FOR EACH ROW EXECUTE FUNCTION sync_capture();
CREATE TRIGGER sync_capture_subjects AFTER INSERT OR UPDATE OR DELETE ON subjects
  FOR EACH ROW EXECUTE FUNCTION sync_capture();
CREATE TRIGGER sync_capture_students AFTER INSERT OR UPDATE OR DELETE ON students
  FOR EACH ROW EXECUTE FUNCTION sync_capture();
CREATE TRIGGER sync_capture_enrollments AFTER INSERT OR UPDATE OR DELETE ON student_enrollments
  FOR EACH ROW EXECUTE FUNCTION sync_capture();
CREATE TRIGGER sync_capture_teachers AFTER INSERT OR UPDATE OR DELETE ON teachers
  FOR EACH ROW EXECUTE FUNCTION sync_capture();
CREATE TRIGGER sync_capture_teacher_assignments AFTER INSERT OR UPDATE OR DELETE ON teacher_assignments
  FOR EACH ROW EXECUTE FUNCTION sync_capture();
CREATE TRIGGER sync_capture_timetables AFTER INSERT OR UPDATE OR DELETE ON timetables
  FOR EACH ROW EXECUTE FUNCTION sync_capture();
CREATE TRIGGER sync_capture_homework AFTER INSERT OR UPDATE OR DELETE ON homework_assignments
  FOR EACH ROW EXECUTE FUNCTION sync_capture();
CREATE TRIGGER sync_capture_attendance AFTER INSERT OR UPDATE OR DELETE ON attendance_records
  FOR EACH ROW EXECUTE FUNCTION sync_capture();
CREATE TRIGGER sync_capture_exam_sittings AFTER INSERT OR UPDATE OR DELETE ON exam_sittings
  FOR EACH ROW EXECUTE FUNCTION sync_capture();
CREATE TRIGGER sync_capture_exam_scores AFTER INSERT OR UPDATE OR DELETE ON exam_scores
  FOR EACH ROW EXECUTE FUNCTION sync_capture();
CREATE TRIGGER sync_capture_notifications AFTER INSERT OR UPDATE OR DELETE ON notifications
  FOR EACH ROW EXECUTE FUNCTION sync_capture();
CREATE TRIGGER sync_capture_announcements AFTER INSERT OR UPDATE OR DELETE ON announcements
  FOR EACH ROW EXECUTE FUNCTION sync_capture();

ALTER TABLE public.sync_devices ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.sync_devices;
CREATE POLICY nizam_app_full_access ON public.sync_devices
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.sync_changes ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.sync_changes;
CREATE POLICY nizam_app_full_access ON public.sync_changes
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

ALTER TABLE public.sync_operations ENABLE ROW LEVEL SECURITY;
DROP POLICY IF EXISTS nizam_app_full_access ON public.sync_operations;
CREATE POLICY nizam_app_full_access ON public.sync_operations
  FOR ALL TO nizam_app USING (true) WITH CHECK (true);

GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.sync_devices TO nizam_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.sync_changes TO nizam_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.sync_operations TO nizam_app;
GRANT USAGE, SELECT ON SEQUENCE public.sync_devices_id_seq TO nizam_app;
GRANT USAGE, SELECT ON SEQUENCE public.sync_changes_seq_seq TO nizam_app;
GRANT USAGE, SELECT ON SEQUENCE public.sync_operations_id_seq TO nizam_app;
GRANT EXECUTE ON FUNCTION public.sync_capture() TO nizam_app;

DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon') THEN
    REVOKE ALL ON TABLE public.sync_devices FROM anon;
    REVOKE ALL ON TABLE public.sync_changes FROM anon;
    REVOKE ALL ON TABLE public.sync_operations FROM anon;
  END IF;
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
    REVOKE ALL ON TABLE public.sync_devices FROM authenticated;
    REVOKE ALL ON TABLE public.sync_changes FROM authenticated;
    REVOKE ALL ON TABLE public.sync_operations FROM authenticated;
  END IF;
END $$;
-- Baseline backfill, twin of the MySQL ledger's: existing rows enter the
-- log once so a newly registered device receives the established school
-- data, with the same minimized payloads the capture trigger produces.

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT school_id, 'classes', id, 'upsert', to_jsonb(c) FROM classes c;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT school_id, 'subjects', id, 'upsert', to_jsonb(s) FROM subjects s;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT school_id, 'students', id, 'upsert',
  to_jsonb(s) - ARRAY['national_id','source_student_code','gender','gender_source','date_of_birth',
    'religion','inclusion_category','religion_source','second_language','second_language_source',
    'phone','guardian_phone','address','class_attribute_raw','import_source','class_attribute_source',
    'email','notes']
FROM students s;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT st.school_id, 'student_enrollments', e.id, 'upsert', to_jsonb(e)
FROM student_enrollments e JOIN students st ON st.id = e.student_id;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT school_id, 'teachers', id, 'upsert',
  to_jsonb(t) - ARRAY['phone','email','religion','notes']
FROM teachers t;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT t.school_id, 'teacher_assignments', a.id, 'upsert', to_jsonb(a)
FROM teacher_assignments a JOIN teachers t ON t.id = a.teacher_id;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT c.school_id, 'timetables', t.id, 'upsert', to_jsonb(t)
FROM timetables t JOIN classes c ON c.id = t.class_id;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT c.school_id, 'homework_assignments', h.id, 'upsert', to_jsonb(h)
FROM homework_assignments h JOIN classes c ON c.id = h.class_id;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT c.school_id, 'attendance_records', a.id, 'upsert', to_jsonb(a)
FROM attendance_records a JOIN classes c ON c.id = a.class_id;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT COALESCE(c.school_id, y.school_id), 'exam_sittings', s.id, 'upsert', to_jsonb(s)
FROM exam_sittings s
LEFT JOIN classes c ON c.id = s.class_id
LEFT JOIN academic_years y ON y.id = s.academic_year_id;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT st.school_id, 'exam_scores', s.id, 'upsert', to_jsonb(s)
FROM exam_scores s JOIN students st ON st.id = s.student_id;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT u.school_id, 'notifications', n.id, 'upsert', to_jsonb(n)
FROM notifications n JOIN users u ON u.id = n.user_id;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT school_id, 'announcements', id, 'upsert', to_jsonb(a) FROM announcements a;
