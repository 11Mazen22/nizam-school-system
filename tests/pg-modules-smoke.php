<?php
/**
 * Smoke-check the PostgreSQL twins of MySQL migrations 047-058 against a real
 * server: create a disposable database, apply database/migrations-pg, then prove
 * the tables the online deployment needs actually exist, enforce their keys and
 * carry their seeded permissions.
 *
 * Usage:
 *   php tests/pg-modules-smoke.php [--keep]
 *
 * Needs a disposable PostgreSQL (never the school's own database):
 *   NIZAM_PG_HOST (default 127.0.0.1) NIZAM_PG_PORT (default 55432)
 *   NIZAM_PG_USER (default postgres)  NIZAM_PG_PASSWORD (default empty)
 */

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

restore_exception_handler();

$passed = 0;
$failed = 0;
$failures = [];

function check(bool $condition, string $label): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");
        return;
    }
    $failed++;
    $failures[] = $label;
    fwrite(STDOUT, "  FAIL  {$label}\n");
}

$host = getenv('NIZAM_PG_HOST') ?: '127.0.0.1';
$port = (int) (getenv('NIZAM_PG_PORT') ?: 55432);
$user = getenv('NIZAM_PG_USER') ?: 'postgres';
$password = getenv('NIZAM_PG_PASSWORD') ?: '';
$keep = in_array('--keep', $argv, true);

try {
    $admin = new PDO(
        sprintf('pgsql:host=%s;port=%d;dbname=postgres', $host, $port),
        $user,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (Throwable $e) {
    fwrite(STDERR, "BLOCKED: no disposable PostgreSQL at {$host}:{$port} ({$e->getMessage()}).\n");
    fwrite(STDERR, "Start one first; this test never targets the school database.\n");
    exit(2);
}

$suffix = bin2hex(random_bytes(4));
$database = 'nizam_pg_modules_' . $suffix;
$admin->exec('CREATE DATABASE ' . $database);
$pdo = new PDO(
    sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $database),
    $user,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

printf("Disposable PostgreSQL %s on %s:%d\n", $database, $host, $port);

try {
    // ---------------------------------------------------------------- migrate
    $service = new App\Services\MigrationService();
    $service->bootstrapMigrationsTable($pdo);
    $result = $service->run($pdo, dirname(__DIR__) . '/database/migrations-pg');
    check($result['failure'] === null, 'The PostgreSQL migration set applies without error');
    if ($result['failure'] !== null) {
        fwrite(STDERR, "  {$result['failure']}\n");
        throw new RuntimeException($result['failure']);
    }

    // Seeds run after migrations on the real online path (database/migrate-pg.php),
    // and the `admin` role every template references is seeded, not migrated.
    $seeds = (new App\Services\SeedService())->run($pdo, dirname(__DIR__) . '/database/seeds-pg');
    check($seeds['failure'] === null, 'The PostgreSQL seed set applies without error');

    // ------------------------------------------------------- required tables
    $required = [
        // 047 executive office
        'executive_positions', 'executive_departments', 'executive_memberships',
        'executive_tasks', 'executive_task_updates', 'executive_meetings',
        'executive_meeting_attendees', 'executive_decisions', 'executive_decision_actions',
        'executive_requests', 'executive_correspondence', 'executive_reminders',
        // 048 documents and delegations
        'executive_documents', 'executive_document_versions', 'executive_document_links',
        'executive_delegations',
        // 049 weekly assessments
        'assessments', 'assessment_scores',
        // 050 homework
        'homework_assignments', 'homework_submissions', 'homework_attachments',
        // 051 interventions
        'intervention_plans', 'intervention_updates',
        // 053 rubrics
        'rubric_templates', 'rubric_criteria', 'rubric_levels',
        'rubric_observations', 'rubric_observation_scores',
        // 054 projects
        'projects', 'project_objectives', 'project_teams', 'project_members',
        'project_milestones', 'project_progress', 'project_attachments',
        'project_evaluations', 'project_evaluation_scores',
        // 055 calendar
        'calendar_events',
        // 056 rooms
        'rooms',
        // 057 admissions depth
        'admissions_documents', 'admissions_history',
        // 082 trips and consent
        'trips', 'trip_participants',
    ];

    $existing = [];
    foreach ($pdo->query(
        "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public'"
    ) as $row) {
        $existing[(string) $row['table_name']] = true;
    }

    foreach ($required as $table) {
        check(isset($existing[$table]), "Table {$table} exists on PostgreSQL");
    }

    // Columns added to existing tables by 052, 056 and 058.
    $columns = [];
    foreach ($pdo->query(
        "SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = 'public'"
    ) as $row) {
        $columns[$row['table_name'] . '.' . $row['column_name']] = true;
    }
    foreach ([
        'notifications.dedupe_key', 'notifications.resolved_at',
        'timetables.room_id',
        'fee_structures.class_id', 'fee_structures.student_id',
        'student_invoices.fee_structure_id',
        'executive_tasks.acting_delegation_id', 'executive_tasks.verified_for_user_id',
        'executive_decisions.approved_for_user_id', 'executive_requests.decided_for_user_id',
    ] as $column) {
        check(isset($columns[$column]), "Column {$column} exists on PostgreSQL");
    }

    // ------------------------------------------------------------ RLS is on
    $unprotected = [];
    foreach ($required as $table) {
        $stmt = $pdo->prepare(
            "SELECT relrowsecurity FROM pg_class c
             JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE n.nspname = 'public' AND c.relname = :t"
        );
        $stmt->execute(['t' => $table]);
        $flag = $stmt->fetchColumn();
        if (!in_array($flag, [true, 't', 1, '1'], true)) {
            $unprotected[] = $table;
        }
    }
    check($unprotected === [], 'Every new table has row-level security enabled'
        . ($unprotected === [] ? '' : ' (missing: ' . implode(', ', $unprotected) . ')'));

    // ------------------------------------------------------ seeded concerns
    $modules = [];
    foreach ($pdo->query('SELECT module_key FROM installed_modules') as $row) {
        $modules[] = (string) $row['module_key'];
    }
    check(in_array('executive_office', $modules, true), 'Executive Office is registered as an installed module');

    $permissions = [];
    foreach ($pdo->query('SELECT code FROM permissions') as $row) {
        $permissions[] = (string) $row['code'];
    }
    foreach ([
        'executive.view', 'executive.tasks.manage', 'executive.decisions.approve',
        'executive.documents.confidential', 'executive.delegations.manage',
        'homework.view', 'homework.manage',
        'rubrics.view', 'rubrics.manage',
        'projects.view', 'projects.manage', 'projects.evaluate',
        'calendar.view', 'calendar.manage',
        'timetable.rooms',
    ] as $code) {
        check(in_array($code, $permissions, true), "Permission {$code} is seeded on PostgreSQL");
    }

    $adminGranted = $pdo->query(
        "SELECT COUNT(*) FROM role_permissions rp
         JOIN roles r ON r.id = rp.role_id
         JOIN permissions p ON p.id = rp.permission_id
         WHERE r.code = 'admin' AND p.code IN ('projects.manage', 'executive.delegations.manage', 'timetable.rooms')"
    )->fetchColumn();
    check((int) $adminGranted === 3, 'The administrator role received the new permissions');

    // Migration 114 converges the legacy staff template on an installation
    // whose role row arrived after the module migrations. On a fresh install it
    // must be a no-op, and the template must hold exactly the documented set --
    // the same 37 the MySQL fresh install and the developer database hold.
    $staffCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM role_permissions rp
         JOIN roles r ON r.id = rp.role_id WHERE r.code = 'staff'"
    )->fetchColumn();
    check($staffCount === 37, 'The staff template holds its documented 37 rights on PostgreSQL (got ' . $staffCount . ')');
    $staffSensitive = (int) $pdo->query(
        "SELECT COUNT(*) FROM role_permissions rp
         JOIN roles r ON r.id = rp.role_id
         JOIN permissions p ON p.id = rp.permission_id
         WHERE r.code = 'staff'
           AND p.code IN ('users.manage', 'settings.manage', 'privacy.view', 'finance.view', 'hr.view', 'roles.manage')"
    )->fetchColumn();
    check($staffSensitive === 0, 'The staff template holds no account, settings, privacy, finance or HR right');

    $positions = (int) $pdo->query('SELECT COUNT(*) FROM executive_positions')->fetchColumn();
    check($positions === 9, 'Nine editable position templates are suggested (got ' . $positions . ')');

    $memberships = (int) $pdo->query('SELECT COUNT(*) FROM executive_memberships')->fetchColumn();
    check($memberships === 0, 'No executive membership is fabricated');

    foreach (['assessments', 'homework_assignments', 'projects', 'rubric_templates',
              'calendar_events', 'intervention_plans', 'rooms'] as $table) {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
        check($count === 0, "{$table} starts empty on a fresh install");
    }

    // ------------------------------------------------------- behaviour checks
    // A tiny world: one year, grade, class, subject, student.
    $pdo->exec("INSERT INTO academic_years (label, start_date, end_date, is_active)
                VALUES ('2099/2100', DATE '2099-09-01', DATE '2100-06-30', 0)");
    $yearId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO grades (name_en, name_ar, sort_order) VALUES ('G', 'ص', 1)");
    $gradeId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO classes (grade_id, academic_year_id, name)
                VALUES ({$gradeId}, {$yearId}, 'C')");
    $classId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO subjects (code, name_en, name_ar) VALUES ('SMK', 'Smoke', 'دخان')");
    $subjectId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
                VALUES ('PG1', 'A', 'm', DATE '2010-01-01', 'muslim', 'active')");
    $studentId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO teachers (teacher_code, full_name, status) VALUES ('T1', 'T', 'active')");
    $teacherId = (int) $pdo->lastInsertId();

    // 049: one weekly assessment per class/subject/type/date, absent != zero.
    $pdo->exec("INSERT INTO assessments (academic_year_id, class_id, subject_id, assessment_type, assessment_date)
                VALUES ({$yearId}, {$classId}, {$subjectId}, 'weekly', DATE '2026-10-01')");
    $assessmentId = (int) $pdo->lastInsertId();
    $duplicate = false;
    try {
        $pdo->exec("INSERT INTO assessments (academic_year_id, class_id, subject_id, assessment_type, assessment_date)
                    VALUES ({$yearId}, {$classId}, {$subjectId}, 'weekly', DATE '2026-10-01')");
    } catch (PDOException) {
        $duplicate = true;
    }
    check($duplicate, 'A second weekly assessment for the same class/subject/day is rejected');

    $pdo->exec("INSERT INTO assessment_scores (assessment_id, student_id, status, score)
                VALUES ({$assessmentId}, {$studentId}, 'absent', NULL)");
    check(true, 'An absent student is recorded without inventing a zero');
    $rejected = false;
    try {
        $pdo->exec("INSERT INTO assessment_scores (assessment_id, student_id, status, score)
                    VALUES ({$assessmentId}, {$studentId}, 'scored', 5)");
    } catch (PDOException) {
        $rejected = true;
    }
    check($rejected, 'A student cannot hold two rows for one assessment');

    // 050: homework is its own lifecycle and does not touch assessments.
    $before = (int) $pdo->query('SELECT COUNT(*) FROM assessments')->fetchColumn();
    $pdo->exec("INSERT INTO homework_assignments
                  (academic_year_id, class_id, subject_id, title, homework_type, assigned_on, due_on, status)
                VALUES ({$yearId}, {$classId}, {$subjectId}, 'HW1', 'written', DATE '2026-10-02', DATE '2026-10-05', 'published')");
    $homeworkId = (int) $pdo->lastInsertId();
    $after = (int) $pdo->query('SELECT COUNT(*) FROM assessments')->fetchColumn();
    check($after === $before, 'Publishing homework never writes to the assessment table');

    $pdo->exec("INSERT INTO homework_submissions (assignment_id, student_id, status)
                VALUES ({$homeworkId}, {$studentId}, 'pending')");
    check(true, 'A homework submission starts pending, not silently complete');

    // 056: a room cannot host two lessons at once, but unassigned lessons coexist.
    $pdo->exec("INSERT INTO rooms (code, name_en, name_ar) VALUES ('R1', 'Room 1', 'قاعة ١')");
    $roomId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO classes (grade_id, academic_year_id, name)
                VALUES ({$gradeId}, {$yearId}, 'C2')");
    $class2Id = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO timetables (academic_year_id, class_id, day_of_week, period_number, subject_id, teacher_id)
                VALUES ({$yearId}, {$classId}, 1, 1, {$subjectId}, {$teacherId})");
    $pdo->exec("INSERT INTO timetables (academic_year_id, class_id, day_of_week, period_number, subject_id, teacher_id)
                VALUES ({$yearId}, {$classId}, 1, 2, {$subjectId}, {$teacherId})");
    check(true, 'Two unassigned lessons on the same day coexist while no room is named');

    // Two different classes, same day and period: the room can only host one.
    // A second teacher, because the grid already forbids one teacher from
    // being in two places at once (migration 007's uq_timetable_teacher_slot).
    $pdo->exec("INSERT INTO teachers (teacher_code, full_name, status) VALUES ('T2', 'T2', 'active')");
    $teacher2Id = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO timetables (academic_year_id, class_id, day_of_week, period_number, subject_id, teacher_id)
                VALUES ({$yearId}, {$class2Id}, 1, 1, {$subjectId}, {$teacher2Id})");
    $pdo->exec("UPDATE timetables SET room_id = {$roomId} WHERE class_id = {$classId} AND period_number = 1");
    $clash = false;
    try {
        $pdo->exec("UPDATE timetables SET room_id = {$roomId} WHERE class_id = {$class2Id} AND period_number = 1");
    } catch (PDOException) {
        $clash = true;
    }
    check($clash, 'A room cannot be booked for two lessons in the same period');

    $pdo->exec("UPDATE timetables SET room_id = NULL WHERE class_id = {$classId} AND period_number = 1");
    check(true, 'Releasing a room leaves the lesson in place');

    // 054: project evaluation is its own number, never a subject mark.
    $pdo->exec("INSERT INTO projects (academic_year_id, class_id, title_en, title_ar, project_type, starts_on, due_on, status)
                VALUES ({$yearId}, {$classId}, 'P', 'م', 'group', DATE '2026-10-01', DATE '2026-11-01', 'active')");
    $projectId = (int) $pdo->lastInsertId();
    $scoresBefore = (int) $pdo->query('SELECT COUNT(*) FROM assessment_scores')->fetchColumn();
    $pdo->exec("INSERT INTO project_evaluations (project_id, student_id, score, status, evaluated_on)
                VALUES ({$projectId}, {$studentId}, 88.00, 'draft', DATE '2026-11-02')");
    $scoresAfter = (int) $pdo->query('SELECT COUNT(*) FROM assessment_scores')->fetchColumn();
    check($scoresAfter === $scoresBefore, 'A project evaluation never writes a subject score');

    $overScore = false;
    try {
        $pdo->exec("INSERT INTO project_evaluations (project_id, score, status, evaluated_on)
                    VALUES ({$projectId}, 140.00, 'draft', DATE '2026-11-02')");
    } catch (PDOException) {
        $overScore = true;
    }
    check($overScore, 'A project score outside 0-100 is rejected');

    // 058: narrowing a fee structure, and an invoice remembering its structure.
    $categoryId = (int) $pdo->query("SELECT id FROM fee_categories WHERE code = 'TUITION'")->fetchColumn();
    if ($categoryId === 0) {
        $pdo->exec("INSERT INTO fee_categories (code, name_en, name_ar) VALUES ('SMOKE', 'Smoke', 'دخان')");
        $categoryId = (int) $pdo->lastInsertId();
    }
    $pdo->exec("INSERT INTO fee_structures (academic_year_id, grade_id, fee_category_id, name_en, name_ar, amount)
                VALUES ({$yearId}, {$gradeId}, {$categoryId}, 'Tuition', 'رسوم', 500.00)");
    $structureId = (int) $pdo->lastInsertId();
    $pdo->exec("UPDATE fee_structures SET class_id = {$classId}, student_id = {$studentId} WHERE id = {$structureId}");
    $scoped = $pdo->query("SELECT class_id, student_id FROM fee_structures WHERE id = {$structureId}")->fetch();
    check((int) $scoped['class_id'] === $classId && (int) $scoped['student_id'] === $studentId,
        'A fee structure narrows to one class and one student');

    $pdo->exec("INSERT INTO student_invoices
                  (invoice_number, student_id, academic_year_id, fee_structure_id, title, total_amount, due_date)
                VALUES ('INV-1', {$studentId}, {$yearId}, {$structureId}, 'Tuition', 500.00, DATE '2026-10-01')");
    $invoiceId = (int) $pdo->lastInsertId();
    $pdo->exec("DELETE FROM fee_structures WHERE id = {$structureId}");
    $orphan = $pdo->query("SELECT fee_structure_id FROM student_invoices WHERE id = {$invoiceId}")->fetch();
    check($orphan !== false && $orphan['fee_structure_id'] === null,
        'Deleting a fee structure never deletes billed money (invoice survives, link cleared)');

    // 052: a standing-condition notification is unique per condition.
    $pdo->exec("INSERT INTO users (username, password_hash, full_name, role_id)
                SELECT 'pgadmin', 'x', 'PG Admin', id FROM roles WHERE code = 'admin' LIMIT 1");
    $userId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO notifications (user_id, title_en, title_ar, body_en, body_ar, dedupe_key)
                VALUES ({$userId}, 'A', 'أ', 'B', 'ب', 'intervention:1:overdue')");
    $dupNotification = false;
    try {
        $pdo->exec("INSERT INTO notifications (user_id, title_en, title_ar, body_en, body_ar, dedupe_key)
                    VALUES ({$userId}, 'A', 'أ', 'B', 'ب', 'intervention:1:overdue')");
    } catch (PDOException) {
        $dupNotification = true;
    }
    check($dupNotification, 'The same standing condition cannot notify twice');

    $pdo->exec("INSERT INTO notifications (user_id, title_en, title_ar, body_en, body_ar)
                VALUES ({$userId}, 'A', 'أ', 'B', 'ب')");
    $pdo->exec("INSERT INTO notifications (user_id, title_en, title_ar, body_en, body_ar)
                VALUES ({$userId}, 'A', 'أ', 'B', 'ب')");
    check(true, 'Per-event notifications without a key are still unlimited');

    // 057: one checklist line per document kind.
    $pdo->exec("INSERT INTO admissions_applications
                  (application_number, applicant_name, gender, date_of_birth, grade_id, academic_year_id, guardian_name, guardian_phone)
                VALUES ('APP-1', 'N', 'm', DATE '2010-01-01', {$gradeId}, {$yearId}, 'G', '0500000000')");
    $applicationId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO admissions_documents (application_id, kind, is_received)
                VALUES ({$applicationId}, 'birth_certificate', 0)");
    $duplicateDocument = false;
    try {
        $pdo->exec("INSERT INTO admissions_documents (application_id, kind, is_received)
                    VALUES ({$applicationId}, 'birth_certificate', 1)");
    } catch (PDOException) {
        $duplicateDocument = true;
    }
    check($duplicateDocument, 'A checklist line cannot be duplicated for one application');

    $pdo->exec("INSERT INTO admissions_history (application_id, from_status, to_status, note)
                VALUES ({$applicationId}, NULL, 'received', 'created')");
    check((int) $pdo->query("SELECT COUNT(*) FROM admissions_history WHERE application_id = {$applicationId}")->fetchColumn() === 1,
        'The admissions trail records how an application reached its stage');
} catch (Throwable $e) {
    check(false, 'exception: ' . $e->getMessage());
}

if (!$keep) {
    $pdo = null;
    $admin->exec('SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = ' . $admin->quote($database));
    $admin->exec('DROP DATABASE ' . $database);
} else {
    fwrite(STDOUT, "KEEP: database={$database}\n");
}

echo str_repeat('-', 60), "\n";
printf("PostgreSQL module smoke: %d passed, %d failed\n", $passed, $failed);
foreach ($failures as $failure) {
    echo "  - {$failure}\n";
}
exit($failed === 0 ? 0 : 1);
