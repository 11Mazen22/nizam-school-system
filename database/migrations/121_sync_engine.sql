-- Nizam -- unified offline synchronization engine (migration 121).
--
-- One product, three ways to reach it: the cloud (Railway/PostgreSQL), the
-- installable PWA / native app on a device, and the school-local gateway.
-- All of them reconcile through this engine instead of keeping independent
-- copies of school business logic.
--
--   * sync_devices   -- a registered device per member, with a digest-only
--                       bearer token (mobile/gateway), an offline lease
--                       (expiry + role/permission/operation snapshot) and
--                       revocation. Web PWA devices authenticate by session
--                       and carry no token.
--   * sync_changes   -- append-only server change log. Every write to a
--                       synced table lands here through a capture trigger,
--                       so pulls see exactly what changed, in order, with a
--                       monotonic sequence -- including writes made by the
--                       web UI, imports or the gateway, not only sync pushes.
--   * sync_operations-- the durable inbox of client operations. operation_id
--                       is unique: a replayed push is answered from the
--                       stored result, never applied twice. Status carries
--                       accepted / rejected / conflicted / pending_review so
--                       a queued operation is never shown as official before
--                       the server rules on it.
--
-- Capture triggers are single-statement bodies on purpose: the migration
-- runner splits on ';' and MySQL BEGIN...END blocks would not survive it.
-- Payloads are minimized rosters/records -- no national ids, phones,
-- addresses, religion or birth dates leave the server through sync.

CREATE TABLE IF NOT EXISTS sync_devices (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id          INT UNSIGNED NOT NULL,
  school_id        INT UNSIGNED NULL,
  device_uid       CHAR(36) NOT NULL,
  name             VARCHAR(120) NOT NULL,
  platform         VARCHAR(16) NOT NULL,
  token_digest     CHAR(64) NULL,
  session_epoch    INT UNSIGNED NOT NULL DEFAULT 0,
  lease_expires_at DATETIME NULL,
  lease_roles      TEXT NULL,
  lease_permissions TEXT NULL,
  lease_operations TEXT NULL,
  last_seen_at     DATETIME NULL,
  last_sync_seq    BIGINT UNSIGNED NOT NULL DEFAULT 0,
  revoked_at       DATETIME NULL,
  revoked_by       INT UNSIGNED NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sync_device_uid (user_id, device_uid),
  UNIQUE KEY uq_sync_device_token (token_digest),
  KEY idx_sync_device_user (user_id, revoked_at),
  CONSTRAINT fk_sync_device_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_sync_device_revoker FOREIGN KEY (revoked_by)
    REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sync_changes (
  seq           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  school_id     INT UNSIGNED NULL,
  entity_type   VARCHAR(40) NOT NULL,
  entity_id     INT UNSIGNED NOT NULL,
  op            VARCHAR(8) NOT NULL,
  payload       JSON NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (seq),
  KEY idx_sync_changes_school_seq (school_id, seq),
  KEY idx_sync_changes_entity (entity_type, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sync_operations (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  operation_id    CHAR(36) NOT NULL,
  device_id       INT UNSIGNED NOT NULL,
  user_id         INT UNSIGNED NOT NULL,
  school_id       INT UNSIGNED NULL,
  entity_type     VARCHAR(40) NOT NULL,
  entity_id       INT UNSIGNED NULL,
  action          VARCHAR(40) NOT NULL,
  base_version    VARCHAR(40) NULL,
  payload         JSON NOT NULL,
  status          VARCHAR(20) NOT NULL DEFAULT 'pending_review',
  result          JSON NULL,
  conflict        JSON NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at    DATETIME NULL,
  resolved_by     INT UNSIGNED NULL,
  resolved_at     DATETIME NULL,
  resolution      VARCHAR(20) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sync_operation (operation_id),
  KEY idx_sync_operations_device (device_id, created_at),
  KEY idx_sync_operations_status (status, created_at),
  CONSTRAINT fk_sync_operation_device FOREIGN KEY (device_id)
    REFERENCES sync_devices (id) ON DELETE CASCADE,
  CONSTRAINT fk_sync_operation_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_sync_operation_resolver FOREIGN KEY (resolved_by)
    REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Change capture. One trigger per event per synced table; tenant is resolved
-- from the owning row so a pull can never cross schools.

CREATE TRIGGER sync_ai_classes AFTER INSERT ON classes FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (NEW.school_id, 'classes', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'school_id', NEW.school_id, 'grade_id', NEW.grade_id, 'academic_year_id', NEW.academic_year_id, 'name', NEW.name, 'capacity', NEW.capacity, 'is_active', NEW.is_active, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_au_classes AFTER UPDATE ON classes FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (NEW.school_id, 'classes', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'school_id', NEW.school_id, 'grade_id', NEW.grade_id, 'academic_year_id', NEW.academic_year_id, 'name', NEW.name, 'capacity', NEW.capacity, 'is_active', NEW.is_active, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_ad_classes AFTER DELETE ON classes FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (OLD.school_id, 'classes', OLD.id, 'delete', JSON_OBJECT('id', OLD.id));

CREATE TRIGGER sync_ai_subjects AFTER INSERT ON subjects FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (NEW.school_id, 'subjects', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'school_id', NEW.school_id, 'code', NEW.code, 'name_en', NEW.name_en, 'name_ar', NEW.name_ar, 'is_active', NEW.is_active));
CREATE TRIGGER sync_au_subjects AFTER UPDATE ON subjects FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (NEW.school_id, 'subjects', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'school_id', NEW.school_id, 'code', NEW.code, 'name_en', NEW.name_en, 'name_ar', NEW.name_ar, 'is_active', NEW.is_active));
CREATE TRIGGER sync_ad_subjects AFTER DELETE ON subjects FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (OLD.school_id, 'subjects', OLD.id, 'delete', JSON_OBJECT('id', OLD.id));

CREATE TRIGGER sync_ai_students AFTER INSERT ON students FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (NEW.school_id, 'students', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'school_id', NEW.school_id, 'student_code', NEW.student_code, 'full_name', NEW.full_name, 'status', NEW.status, 'photo_path', NEW.photo_path, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_au_students AFTER UPDATE ON students FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (NEW.school_id, 'students', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'school_id', NEW.school_id, 'student_code', NEW.student_code, 'full_name', NEW.full_name, 'status', NEW.status, 'photo_path', NEW.photo_path, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_ad_students AFTER DELETE ON students FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (OLD.school_id, 'students', OLD.id, 'delete', JSON_OBJECT('id', OLD.id));

CREATE TRIGGER sync_ai_enrollments AFTER INSERT ON student_enrollments FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM students WHERE id = NEW.student_id), 'student_enrollments', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'student_id', NEW.student_id, 'academic_year_id', NEW.academic_year_id, 'grade_id', NEW.grade_id, 'class_id', NEW.class_id, 'academic_track', NEW.academic_track, 'status', NEW.status, 'created_at', NEW.created_at));
CREATE TRIGGER sync_au_enrollments AFTER UPDATE ON student_enrollments FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM students WHERE id = NEW.student_id), 'student_enrollments', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'student_id', NEW.student_id, 'academic_year_id', NEW.academic_year_id, 'grade_id', NEW.grade_id, 'class_id', NEW.class_id, 'academic_track', NEW.academic_track, 'status', NEW.status, 'created_at', NEW.created_at));
CREATE TRIGGER sync_ad_enrollments AFTER DELETE ON student_enrollments FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM students WHERE id = OLD.student_id), 'student_enrollments', OLD.id, 'delete', JSON_OBJECT('id', OLD.id));

CREATE TRIGGER sync_ai_teachers AFTER INSERT ON teachers FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (NEW.school_id, 'teachers', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'school_id', NEW.school_id, 'teacher_code', NEW.teacher_code, 'full_name', NEW.full_name, 'status', NEW.status, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_au_teachers AFTER UPDATE ON teachers FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (NEW.school_id, 'teachers', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'school_id', NEW.school_id, 'teacher_code', NEW.teacher_code, 'full_name', NEW.full_name, 'status', NEW.status, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_ad_teachers AFTER DELETE ON teachers FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (OLD.school_id, 'teachers', OLD.id, 'delete', JSON_OBJECT('id', OLD.id));

CREATE TRIGGER sync_ai_teacher_assignments AFTER INSERT ON teacher_assignments FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM teachers WHERE id = NEW.teacher_id), 'teacher_assignments', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'teacher_id', NEW.teacher_id, 'subject_id', NEW.subject_id, 'class_id', NEW.class_id, 'academic_year_id', NEW.academic_year_id, 'weekly_periods', NEW.weekly_periods, 'status', NEW.status, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_au_teacher_assignments AFTER UPDATE ON teacher_assignments FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM teachers WHERE id = NEW.teacher_id), 'teacher_assignments', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'teacher_id', NEW.teacher_id, 'subject_id', NEW.subject_id, 'class_id', NEW.class_id, 'academic_year_id', NEW.academic_year_id, 'weekly_periods', NEW.weekly_periods, 'status', NEW.status, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_ad_teacher_assignments AFTER DELETE ON teacher_assignments FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM teachers WHERE id = OLD.teacher_id), 'teacher_assignments', OLD.id, 'delete', JSON_OBJECT('id', OLD.id));

CREATE TRIGGER sync_ai_timetables AFTER INSERT ON timetables FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM classes WHERE id = NEW.class_id), 'timetables', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'academic_year_id', NEW.academic_year_id, 'class_id', NEW.class_id, 'day_of_week', NEW.day_of_week, 'period_number', NEW.period_number, 'subject_id', NEW.subject_id, 'teacher_id', NEW.teacher_id, 'room_id', NEW.room_id, 'note', NEW.note, 'created_at', NEW.created_at, 'manual_edited_at', NEW.manual_edited_at));
CREATE TRIGGER sync_au_timetables AFTER UPDATE ON timetables FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM classes WHERE id = NEW.class_id), 'timetables', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'academic_year_id', NEW.academic_year_id, 'class_id', NEW.class_id, 'day_of_week', NEW.day_of_week, 'period_number', NEW.period_number, 'subject_id', NEW.subject_id, 'teacher_id', NEW.teacher_id, 'room_id', NEW.room_id, 'note', NEW.note, 'created_at', NEW.created_at, 'manual_edited_at', NEW.manual_edited_at));
CREATE TRIGGER sync_ad_timetables AFTER DELETE ON timetables FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM classes WHERE id = OLD.class_id), 'timetables', OLD.id, 'delete', JSON_OBJECT('id', OLD.id));

CREATE TRIGGER sync_ai_homework AFTER INSERT ON homework_assignments FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM classes WHERE id = NEW.class_id), 'homework_assignments', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'academic_year_id', NEW.academic_year_id, 'term_id', NEW.term_id, 'class_id', NEW.class_id, 'subject_id', NEW.subject_id, 'teacher_id', NEW.teacher_id, 'title', NEW.title, 'instructions', NEW.instructions, 'homework_type', NEW.homework_type, 'assigned_on', NEW.assigned_on, 'due_on', NEW.due_on, 'status', NEW.status, 'max_score', NEW.max_score, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_au_homework AFTER UPDATE ON homework_assignments FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM classes WHERE id = NEW.class_id), 'homework_assignments', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'academic_year_id', NEW.academic_year_id, 'term_id', NEW.term_id, 'class_id', NEW.class_id, 'subject_id', NEW.subject_id, 'teacher_id', NEW.teacher_id, 'title', NEW.title, 'instructions', NEW.instructions, 'homework_type', NEW.homework_type, 'assigned_on', NEW.assigned_on, 'due_on', NEW.due_on, 'status', NEW.status, 'max_score', NEW.max_score, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_ad_homework AFTER DELETE ON homework_assignments FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM classes WHERE id = OLD.class_id), 'homework_assignments', OLD.id, 'delete', JSON_OBJECT('id', OLD.id));

CREATE TRIGGER sync_ai_attendance AFTER INSERT ON attendance_records FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM classes WHERE id = NEW.class_id), 'attendance_records', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'academic_year_id', NEW.academic_year_id, 'class_id', NEW.class_id, 'student_id', NEW.student_id, 'record_date', NEW.record_date, 'status', NEW.status, 'notes', NEW.notes, 'recorded_by', NEW.recorded_by, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_au_attendance AFTER UPDATE ON attendance_records FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM classes WHERE id = NEW.class_id), 'attendance_records', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'academic_year_id', NEW.academic_year_id, 'class_id', NEW.class_id, 'student_id', NEW.student_id, 'record_date', NEW.record_date, 'status', NEW.status, 'notes', NEW.notes, 'recorded_by', NEW.recorded_by, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_ad_attendance AFTER DELETE ON attendance_records FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM classes WHERE id = OLD.class_id), 'attendance_records', OLD.id, 'delete', JSON_OBJECT('id', OLD.id));

CREATE TRIGGER sync_ai_exam_sittings AFTER INSERT ON exam_sittings FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM classes WHERE id = NEW.class_id), 'exam_sittings', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'exam_id', NEW.exam_id, 'academic_year_id', NEW.academic_year_id, 'subject_id', NEW.subject_id, 'class_id', NEW.class_id, 'sitting_type', NEW.sitting_type, 'scheduled_date', NEW.scheduled_date, 'start_time', NEW.start_time, 'end_time', NEW.end_time, 'room_id', NEW.room_id, 'status', NEW.status, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_au_exam_sittings AFTER UPDATE ON exam_sittings FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM classes WHERE id = NEW.class_id), 'exam_sittings', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'exam_id', NEW.exam_id, 'academic_year_id', NEW.academic_year_id, 'subject_id', NEW.subject_id, 'class_id', NEW.class_id, 'sitting_type', NEW.sitting_type, 'scheduled_date', NEW.scheduled_date, 'start_time', NEW.start_time, 'end_time', NEW.end_time, 'room_id', NEW.room_id, 'status', NEW.status, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_ad_exam_sittings AFTER DELETE ON exam_sittings FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM classes WHERE id = OLD.class_id), 'exam_sittings', OLD.id, 'delete', JSON_OBJECT('id', OLD.id));

CREATE TRIGGER sync_ai_exam_scores AFTER INSERT ON exam_scores FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM students WHERE id = NEW.student_id), 'exam_scores', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'exam_id', NEW.exam_id, 'student_id', NEW.student_id, 'subject_id', NEW.subject_id, 'score', NEW.score, 'base_score', NEW.base_score, 'source', NEW.source, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_au_exam_scores AFTER UPDATE ON exam_scores FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM students WHERE id = NEW.student_id), 'exam_scores', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'exam_id', NEW.exam_id, 'student_id', NEW.student_id, 'subject_id', NEW.subject_id, 'score', NEW.score, 'base_score', NEW.base_score, 'source', NEW.source, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_ad_exam_scores AFTER DELETE ON exam_scores FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM students WHERE id = OLD.student_id), 'exam_scores', OLD.id, 'delete', JSON_OBJECT('id', OLD.id));

CREATE TRIGGER sync_ai_notifications AFTER INSERT ON notifications FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM users WHERE id = NEW.user_id), 'notifications', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'user_id', NEW.user_id, 'category', NEW.category, 'priority', NEW.priority, 'title_en', NEW.title_en, 'title_ar', NEW.title_ar, 'body_en', NEW.body_en, 'body_ar', NEW.body_ar, 'link', NEW.link, 'is_read', NEW.is_read, 'created_at', NEW.created_at));
CREATE TRIGGER sync_au_notifications AFTER UPDATE ON notifications FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM users WHERE id = NEW.user_id), 'notifications', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'user_id', NEW.user_id, 'category', NEW.category, 'priority', NEW.priority, 'title_en', NEW.title_en, 'title_ar', NEW.title_ar, 'body_en', NEW.body_en, 'body_ar', NEW.body_ar, 'link', NEW.link, 'is_read', NEW.is_read, 'created_at', NEW.created_at));
CREATE TRIGGER sync_ad_notifications AFTER DELETE ON notifications FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES ((SELECT school_id FROM users WHERE id = OLD.user_id), 'notifications', OLD.id, 'delete', JSON_OBJECT('id', OLD.id));

CREATE TRIGGER sync_ai_announcements AFTER INSERT ON announcements FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (NEW.school_id, 'announcements', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'school_id', NEW.school_id, 'reference', NEW.reference, 'title_en', NEW.title_en, 'title_ar', NEW.title_ar, 'body_en', NEW.body_en, 'body_ar', NEW.body_ar, 'audience', NEW.audience, 'audience_class_id', NEW.audience_class_id, 'priority', NEW.priority, 'status', NEW.status, 'publish_at', NEW.publish_at, 'expires_at', NEW.expires_at, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_au_announcements AFTER UPDATE ON announcements FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (NEW.school_id, 'announcements', NEW.id, 'upsert',
    JSON_OBJECT('id', NEW.id, 'school_id', NEW.school_id, 'reference', NEW.reference, 'title_en', NEW.title_en, 'title_ar', NEW.title_ar, 'body_en', NEW.body_en, 'body_ar', NEW.body_ar, 'audience', NEW.audience, 'audience_class_id', NEW.audience_class_id, 'priority', NEW.priority, 'status', NEW.status, 'publish_at', NEW.publish_at, 'expires_at', NEW.expires_at, 'created_at', NEW.created_at, 'updated_at', NEW.updated_at));
CREATE TRIGGER sync_ad_announcements AFTER DELETE ON announcements FOR EACH ROW
  INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
  VALUES (OLD.school_id, 'announcements', OLD.id, 'delete', JSON_OBJECT('id', OLD.id));
-- Baseline backfill: a device registering against an established school
-- must receive the data that already exists, not only writes made after
-- migration. Each existing row enters the log once, as an upsert, with the
-- same minimized payload the capture triggers produce.

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT school_id, 'classes', id, 'upsert',
  JSON_OBJECT('id', id, 'school_id', school_id, 'grade_id', grade_id, 'academic_year_id', academic_year_id, 'name', name, 'capacity', capacity, 'is_active', is_active, 'created_at', created_at, 'updated_at', updated_at)
FROM classes;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT school_id, 'subjects', id, 'upsert',
  JSON_OBJECT('id', id, 'school_id', school_id, 'code', code, 'name_en', name_en, 'name_ar', name_ar, 'is_active', is_active)
FROM subjects;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT school_id, 'students', id, 'upsert',
  JSON_OBJECT('id', id, 'school_id', school_id, 'student_code', student_code, 'full_name', full_name, 'status', status, 'photo_path', photo_path, 'created_at', created_at, 'updated_at', updated_at)
FROM students;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT (SELECT school_id FROM students s WHERE s.id = e.student_id), 'student_enrollments', e.id, 'upsert',
  JSON_OBJECT('id', e.id, 'student_id', e.student_id, 'academic_year_id', e.academic_year_id, 'grade_id', e.grade_id, 'class_id', e.class_id, 'academic_track', e.academic_track, 'status', e.status, 'created_at', e.created_at)
FROM student_enrollments e;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT school_id, 'teachers', id, 'upsert',
  JSON_OBJECT('id', id, 'school_id', school_id, 'teacher_code', teacher_code, 'full_name', full_name, 'status', status, 'created_at', created_at, 'updated_at', updated_at)
FROM teachers;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT (SELECT school_id FROM teachers t WHERE t.id = a.teacher_id), 'teacher_assignments', a.id, 'upsert',
  JSON_OBJECT('id', a.id, 'teacher_id', a.teacher_id, 'subject_id', a.subject_id, 'class_id', a.class_id, 'academic_year_id', a.academic_year_id, 'weekly_periods', a.weekly_periods, 'status', a.status, 'created_at', a.created_at, 'updated_at', a.updated_at)
FROM teacher_assignments a;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT (SELECT school_id FROM classes c WHERE c.id = t.class_id), 'timetables', t.id, 'upsert',
  JSON_OBJECT('id', t.id, 'academic_year_id', t.academic_year_id, 'class_id', t.class_id, 'day_of_week', t.day_of_week, 'period_number', t.period_number, 'subject_id', t.subject_id, 'teacher_id', t.teacher_id, 'room_id', t.room_id, 'note', t.note, 'created_at', t.created_at, 'manual_edited_at', t.manual_edited_at)
FROM timetables t;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT (SELECT school_id FROM classes c WHERE c.id = h.class_id), 'homework_assignments', h.id, 'upsert',
  JSON_OBJECT('id', h.id, 'academic_year_id', h.academic_year_id, 'term_id', h.term_id, 'class_id', h.class_id, 'subject_id', h.subject_id, 'teacher_id', h.teacher_id, 'title', h.title, 'instructions', h.instructions, 'homework_type', h.homework_type, 'assigned_on', h.assigned_on, 'due_on', h.due_on, 'status', h.status, 'max_score', h.max_score, 'created_at', h.created_at, 'updated_at', h.updated_at)
FROM homework_assignments h;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT (SELECT school_id FROM classes c WHERE c.id = a.class_id), 'attendance_records', a.id, 'upsert',
  JSON_OBJECT('id', a.id, 'academic_year_id', a.academic_year_id, 'class_id', a.class_id, 'student_id', a.student_id, 'record_date', a.record_date, 'status', a.status, 'notes', a.notes, 'recorded_by', a.recorded_by, 'created_at', a.created_at, 'updated_at', a.updated_at)
FROM attendance_records a;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT COALESCE((SELECT school_id FROM classes c WHERE c.id = s.class_id), (SELECT school_id FROM academic_years y WHERE y.id = s.academic_year_id)), 'exam_sittings', s.id, 'upsert',
  JSON_OBJECT('id', s.id, 'exam_id', s.exam_id, 'academic_year_id', s.academic_year_id, 'subject_id', s.subject_id, 'class_id', s.class_id, 'sitting_type', s.sitting_type, 'scheduled_date', s.scheduled_date, 'start_time', s.start_time, 'end_time', s.end_time, 'room_id', s.room_id, 'status', s.status, 'created_at', s.created_at, 'updated_at', s.updated_at)
FROM exam_sittings s;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT (SELECT school_id FROM students st WHERE st.id = s.student_id), 'exam_scores', s.id, 'upsert',
  JSON_OBJECT('id', s.id, 'exam_id', s.exam_id, 'student_id', s.student_id, 'subject_id', s.subject_id, 'score', s.score, 'base_score', s.base_score, 'source', s.source, 'created_at', s.created_at, 'updated_at', s.updated_at)
FROM exam_scores s;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT (SELECT school_id FROM users u WHERE u.id = n.user_id), 'notifications', n.id, 'upsert',
  JSON_OBJECT('id', n.id, 'user_id', n.user_id, 'category', n.category, 'priority', n.priority, 'title_en', n.title_en, 'title_ar', n.title_ar, 'body_en', n.body_en, 'body_ar', n.body_ar, 'link', n.link, 'is_read', n.is_read, 'created_at', n.created_at)
FROM notifications n;

INSERT INTO sync_changes (school_id, entity_type, entity_id, op, payload)
SELECT school_id, 'announcements', id, 'upsert',
  JSON_OBJECT('id', id, 'school_id', school_id, 'reference', reference, 'title_en', title_en, 'title_ar', title_ar, 'body_en', body_en, 'body_ar', body_ar, 'audience', audience, 'audience_class_id', audience_class_id, 'priority', priority, 'status', status, 'publish_at', publish_at, 'expires_at', expires_at, 'created_at', created_at, 'updated_at', updated_at)
FROM announcements;
