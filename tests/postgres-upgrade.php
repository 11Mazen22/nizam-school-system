<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * PostgreSQL fresh-install and upgrade test.
 *
 * The schema parity test proves the two engines describe the same schema. It
 * does not prove that a real PostgreSQL database can be provisioned from
 * nothing, nor that a school already running the schema at migration 046 can
 * upgrade without losing data. This test does both against a disposable
 * server:
 *
 *   1. Fresh install: apply the whole database/migrations-pg set and the real
 *      reference seeds, then verify the deployment contract -- migration
 *      bookkeeping, reference data, the six standard grading bands, RLS and
 *      the least-privilege runtime role's table/sequence grants on every
 *      table added after 046.
 *   2. Upgrade: create a second database, apply 001-046, run the reference
 *      seeds, enter realistic pre-upgrade school data (students, staff,
 *      classes, timetable, admissions, fees, exams, notifications), then run
 *      the real full migration set. The checks assert that the old rows are
 *      byte-for-byte intact, every new module can immediately reference those
 *      old rows, and the new constraints reject the same invalid data the
 *      MySQL twins reject.
 *
 * Point it at a throwaway PostgreSQL instance (never a school database):
 *
 *   NIZAM_PG_HOST=127.0.0.1 NIZAM_PG_PORT=55432 \
 *   NIZAM_PG_USER=postgres NIZAM_PG_PASSWORD= \
 *   php tests/postgres-upgrade.php
 */

$root = dirname(__DIR__);
$passed = 0;
$failed = 0;
$failures = [];

function check(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");
        return;
    }
    $failed++;
    $failures[] = $label;
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . "\n");
}

function expectRejected(PDO $pdo, string $sql, string $label): void
{
    try {
        $pdo->exec($sql);
        check(false, $label, 'the statement was accepted');
    } catch (PDOException) {
        check(true, $label);
    }
}

function insertRow(PDO $pdo, string $sql): int
{
    $pdo->exec($sql);
    return (int) $pdo->lastInsertId();
}

function removeTree(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $child = $path . DIRECTORY_SEPARATOR . $item;
        is_dir($child) ? removeTree($child) : @unlink($child);
    }
    @rmdir($path);
}

$host = getenv('NIZAM_PG_HOST') ?: '127.0.0.1';
$port = (int) (getenv('NIZAM_PG_PORT') ?: 55432);
$user = getenv('NIZAM_PG_USER') ?: 'postgres';
$password = getenv('NIZAM_PG_PASSWORD') ?: '';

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

require $root . '/app/bootstrap.php';

$suffix = bin2hex(random_bytes(4));
$freshDb = 'nizam_pg_fresh_' . $suffix;
$upgradeDb = 'nizam_pg_upgrade_' . $suffix;
$partialDir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'nizam-pg-' . $suffix;

$admin->exec('CREATE DATABASE ' . $freshDb);
$admin->exec('CREATE DATABASE ' . $upgradeDb);

$connect = static function (string $database) use ($host, $port, $user, $password): PDO {
    return new PDO(
        sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $database),
        $user,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
};

$fresh = $connect($freshDb);
$upgrade = $connect($upgradeDb);

$migrations = $root . '/database/migrations-pg';
$migrationFiles = glob($migrations . '/*.sql') ?: [];
sort($migrationFiles, SORT_NATURAL);
$migrationCount = count($migrationFiles);
$lastMigrationName = basename((string) end($migrationFiles));
$seeds = $root . '/database/seeds-pg';
$service = new App\Services\MigrationService();
$seedService = new App\Services\SeedService();

// Every table created by migrations 047-059. These are the tables that did
// not exist when migration 028 established the least-privilege role's grants
// and RLS policies, so a deployment bug here would only surface on the new
// modules -- exactly what this list exists to catch.
$newTables = [
    'executive_positions', 'executive_departments', 'executive_memberships',
    'executive_tasks', 'executive_task_updates', 'executive_meetings',
    'executive_meeting_attendees', 'executive_decisions', 'executive_decision_actions',
    'executive_requests', 'executive_correspondence', 'executive_reminders',
    'executive_documents', 'executive_document_versions', 'executive_document_links',
    'executive_delegations', 'assessments', 'assessment_scores',
    'homework_assignments', 'homework_submissions', 'homework_attachments',
    'intervention_plans', 'intervention_updates', 'rubric_templates', 'rubric_criteria',
    'rubric_levels', 'rubric_observations', 'rubric_observation_scores',
    'projects', 'project_objectives', 'project_teams', 'project_members',
    'project_milestones', 'project_progress', 'project_attachments',
    'project_evaluations', 'project_evaluation_scores', 'calendar_events', 'rooms',
    'admissions_documents', 'admissions_history',
];

try {
    // ------------------------------------------------------------ fresh install
    fwrite(STDOUT, "Fresh install\n");

    $result = $service->run($fresh, $migrations);
    $freshFailure = $result['failure'];
    check(
        $freshFailure === null,
        'Every PostgreSQL migration applies to an empty database (' . $migrationCount . ')',
        $freshFailure === null ? '' : $freshFailure['migration'] . ': ' . $freshFailure['error']
    );
    check(count($result['applied']) === $migrationCount,
        'A fresh install records every migration (' . $migrationCount . ')', (string) count($result['applied']));

    $seedResult = $seedService->run($fresh, $seeds);
    check(
        $seedResult['failure'] === null,
        'The reference seeds apply after a fresh install (' . count($seedResult['ran']) . ' files)',
        $seedResult['failure'] === null ? '' : $seedResult['failure']['seed'] . ': ' . $seedResult['failure']['error']
    );

    $tableCount = (int) $fresh->query(
        "SELECT COUNT(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
         WHERE n.nspname = 'public' AND c.relkind = 'r' AND c.relname <> 'migrations'"
    )->fetchColumn();
    check($tableCount > 170, 'A fresh install has the full table inventory', (string) $tableCount);

    $freshTables = $fresh->query(
        "SELECT c.relname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
         WHERE n.nspname = 'public' AND c.relkind = 'r' AND c.relname <> 'migrations' ORDER BY c.relname"
    )->fetchAll(PDO::FETCH_COLUMN);

    $seededPositions = $fresh->query(
        'SELECT code FROM executive_positions ORDER BY code'
    )->fetchAll(PDO::FETCH_COLUMN);
    check(
        $seededPositions === [
            'academic_affairs', 'admin_affairs', 'deputy', 'documentation',
            'executive_coordinator', 'executive_secretary', 'principal', 'quality', 'student_affairs',
        ],
        'The fresh install seeds the nine reference Executive positions',
        implode(', ', $seededPositions)
    );

    $bandCount = (int) $fresh->query('SELECT COUNT(*) FROM grading_scale_bands')->fetchColumn();
    check($bandCount === 6, 'A fresh install seeds the six standard grading bands', (string) $bandCount);

    $executivePermissions = (int) $fresh->query(
        "SELECT COUNT(*) FROM permissions WHERE code LIKE 'executive.%'"
    )->fetchColumn();
    check($executivePermissions === 18, 'A fresh install grants all 18 Executive Office permissions', (string) $executivePermissions);

    $executiveModule = (int) $fresh->query(
        "SELECT COUNT(*) FROM installed_modules WHERE module_key = 'executive_office' AND is_enabled"
    )->fetchColumn();
    check($executiveModule === 1, 'The Executive Office module is installed and enabled');

    $placeholders = implode(', ', array_fill(0, count($newTables), '?'));
    $stmt = $fresh->prepare(
        "SELECT c.relname, c.relrowsecurity,
                (SELECT COUNT(*) FROM pg_policies p
                 WHERE p.schemaname = 'public' AND p.tablename = c.relname) AS policies
         FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
         WHERE n.nspname = 'public' AND c.relkind = 'r' AND c.relname IN ({$placeholders})"
    );
    $stmt->execute($newTables);
    $rlsRows = [];
    foreach ($stmt as $row) {
        $rlsRows[$row['relname']] = $row;
    }
    $absent = array_values(array_diff($newTables, array_keys($rlsRows)));
    check($absent === [], 'Every new-module table exists after a fresh install', implode(', ', $absent));

    $rlsOff = [];
    $noPolicy = [];
    foreach ($newTables as $table) {
        if (($rlsRows[$table]['relrowsecurity'] ?? 'f') !== true && ($rlsRows[$table]['relrowsecurity'] ?? 'f') !== 't') {
            $rlsOff[] = $table;
        }
        if ((int) ($rlsRows[$table]['policies'] ?? 0) === 0) {
            $noPolicy[] = $table;
        }
    }
    check($rlsOff === [], 'Row-level security is enabled on every new-module table', implode(', ', $rlsOff));
    check($noPolicy === [], 'Every new-module table has the runtime access policy', implode(', ', $noPolicy));

    $missingGrants = [];
    $missingSequenceGrants = [];
    foreach ($newTables as $table) {
        $qualified = 'public.' . $table;
        $granted = $fresh->query(
            'SELECT has_table_privilege(' . $fresh->quote('nizam_app') . ', '
            . $fresh->quote($qualified) . ", 'SELECT,INSERT,UPDATE,DELETE')"
        )->fetchColumn();
        if ($granted !== true && $granted !== 't') {
            $missingGrants[] = $table;
        }
        $sequence = $fresh->query(
            'SELECT pg_get_serial_sequence(' . $fresh->quote($qualified) . ", 'id')"
        )->fetchColumn();
        if (is_string($sequence) && $sequence !== '') {
            $sequenceGranted = $fresh->query(
                'SELECT has_sequence_privilege(' . $fresh->quote('nizam_app') . ', '
                . $fresh->quote($sequence) . ", 'USAGE,SELECT,UPDATE')"
            )->fetchColumn();
            if ($sequenceGranted !== true && $sequenceGranted !== 't') {
                $missingSequenceGrants[] = $table;
            }
        }
    }
    check(
        $missingGrants === [],
        'The runtime role can read and write every new-module table',
        implode(', ', $missingGrants)
    );
    check(
        $missingSequenceGrants === [],
        'The runtime role can use every new-module identity sequence',
        implode(', ', $missingSequenceGrants)
    );

    // ---------------------------------------------------------- upgrade from 046
    fwrite(STDOUT, "\nUpgrade from migration 046\n");

    mkdir($partialDir, 0777, true);
    $partialFiles = 0;
    foreach (glob($migrations . '/*.sql') ?: [] as $file) {
        if (preg_match('/^0(0[1-9]|[1-3]\d|4[0-6])_/', basename($file)) === 1) {
            copy($file, $partialDir . '/' . basename($file));
            $partialFiles++;
        }
    }
    check($partialFiles === 46, 'The 046 fixture copies exactly 46 migrations', (string) $partialFiles);

    $baseline = $service->run($upgrade, $partialDir);
    $baselineFailure = $baseline['failure'];
    check(
        $baselineFailure === null,
        'Migrations 001-046 apply to the upgrade database',
        $baselineFailure === null ? '' : $baselineFailure['migration'] . ': ' . $baselineFailure['error']
    );
    check(count($baseline['applied']) === 46, 'The upgrade database records 46 applied migrations', (string) count($baseline['applied']));

    $baselineSeedsDir = $partialDir . '-seeds';
    mkdir($baselineSeedsDir, 0777, true);
    $baselineSeedFiles = 0;
    $baselineSeedsSkipped = [];
    foreach (glob($seeds . '/*.sql') ?: [] as $file) {
        $name = basename($file);
        // 004_settings and 005_subjects write the per-school columns that
        // migration 116 introduces. An 046-era database predates them and
        // already holds its own settings/subjects, so only the stage-compatible
        // reference files can be replayed here.
        if (in_array($name, ['004_settings.sql', '005_subjects.sql'], true)) {
            $baselineSeedsSkipped[] = $name;
            continue;
        }
        copy($file, $baselineSeedsDir . '/' . $name);
        $baselineSeedFiles++;
    }

    $baselineSeeds = $seedService->run($upgrade, $baselineSeedsDir);
    check(
        $baselineSeeds['failure'] === null,
        'The 046-era reference seeds apply at the 046 stage'
        . " ({$baselineSeedFiles} files; deferred: " . implode(', ', $baselineSeedsSkipped) . ')'
        . ($baselineSeeds['failure'] === null
            ? ''
            : ' (' . $baselineSeeds['failure']['seed'] . ': ' . $baselineSeeds['failure']['error'] . ')')
    );

    // A realistic 046-era school: a year, grade, two classes, a subject,
    // three students, two teachers, a guardian, a timetable, an admissions
    // application in assessment, a fee structure and a partly paid invoice, an
    // exam score and a notification.
    $roleId = (int) $upgrade->query("SELECT id FROM roles WHERE code = 'admin' LIMIT 1")->fetchColumn();
    $userId = insertRow($upgrade, "INSERT INTO users (username, password_hash, full_name, role_id)
        VALUES ('upgrade.admin', 'x', 'مدير الترقية', {$roleId})");

    $yearId = insertRow($upgrade, "INSERT INTO academic_years (label, start_date, end_date, is_active)
        VALUES ('2098/2099', DATE '2098-09-01', DATE '2099-06-30', 0)");
    $gradeId = insertRow($upgrade, "INSERT INTO grades (name_en, name_ar, sort_order)
        VALUES ('Upgrade Grade', 'صف الترقية', 1)");
    $classId = insertRow($upgrade, "INSERT INTO classes (grade_id, academic_year_id, name)
        VALUES ({$gradeId}, {$yearId}, 'A')");
    $class2Id = insertRow($upgrade, "INSERT INTO classes (grade_id, academic_year_id, name)
        VALUES ({$gradeId}, {$yearId}, 'B')");
    $subjectId = insertRow($upgrade, "INSERT INTO subjects (code, name_en, name_ar)
        VALUES ('UPG', 'Upgrade Subject', 'مادة الترقية')");

    $student1 = insertRow($upgrade, "INSERT INTO students
        (student_code, full_name, gender, date_of_birth, religion, phone, status)
        VALUES ('UPG-001', 'طالب الترقية الأول', 'm', DATE '2010-05-04', 'muslim', '01000000001', 'active')");
    $student2 = insertRow($upgrade, "INSERT INTO students
        (student_code, full_name, gender, date_of_birth, religion, second_language, status)
        VALUES ('UPG-002', 'طالبة الترقية الثانية', 'f', DATE '2010-07-11', 'christian', 'french', 'active')");
    $student3 = insertRow($upgrade, "INSERT INTO students (student_code, full_name, status)
        VALUES ('UPG-003', 'طالب الترقية الثالث', 'active')");

    $teacher1 = insertRow($upgrade, "INSERT INTO teachers (teacher_code, full_name, religion, status)
        VALUES ('UPG-T-01', 'أ. ترقية أول', 'muslim', 'active')");
    $teacher2 = insertRow($upgrade, "INSERT INTO teachers (teacher_code, full_name, status)
        VALUES ('UPG-T-02', 'أ. ترقية ثانٍ', 'active')");
    insertRow($upgrade, "INSERT INTO teacher_assignments
        (teacher_id, subject_id, class_id, academic_year_id, weekly_periods)
        VALUES ({$teacher1}, {$subjectId}, {$classId}, {$yearId}, 5)");

    $guardianId = insertRow($upgrade, "INSERT INTO guardians (full_name, phone, relationship_type)
        VALUES ('ولي أمر الترقية', '01100000001', 'father')");
    insertRow($upgrade, "INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary)
        VALUES ({$student1}, {$guardianId}, 'father', TRUE)");

    $timetable1 = insertRow($upgrade, "INSERT INTO timetables
        (academic_year_id, class_id, day_of_week, period_number, subject_id, teacher_id)
        VALUES ({$yearId}, {$classId}, 1, 1, {$subjectId}, {$teacher1})");
    $timetable2 = insertRow($upgrade, "INSERT INTO timetables
        (academic_year_id, class_id, day_of_week, period_number, subject_id, teacher_id)
        VALUES ({$yearId}, {$classId}, 1, 2, {$subjectId}, {$teacher2})");
    $timetable3 = insertRow($upgrade, "INSERT INTO timetables
        (academic_year_id, class_id, day_of_week, period_number, subject_id, teacher_id)
        VALUES ({$yearId}, {$class2Id}, 1, 1, {$subjectId}, {$teacher2})");

    insertRow($upgrade, "INSERT INTO notifications (user_id, title_en, title_ar, body_en, body_ar)
        VALUES ({$userId}, 'Old notice', 'إشعار قديم', 'Body', 'نص')");

    $applicationId = insertRow($upgrade, "INSERT INTO admissions_applications
        (application_number, applicant_name, gender, date_of_birth, grade_id, academic_year_id,
         guardian_name, guardian_phone, status, assessment_date, assessment_score)
        VALUES ('UPG-APP-1', 'متقدم الترقية', 'm', DATE '2011-02-01', {$gradeId}, {$yearId},
                'ولي المتقدم', '01200000001', 'assessment', DATE '2098-09-20', 77.50)");

    $categoryId = (int) $upgrade->query("SELECT id FROM fee_categories WHERE code = 'TUITION' LIMIT 1")->fetchColumn();
    if ($categoryId === 0) {
        $categoryId = insertRow($upgrade, "INSERT INTO fee_categories (code, name_en, name_ar)
            VALUES ('UPG-TUITION', 'Tuition', 'رسوم دراسية')");
    }
    $feeStructureId = insertRow($upgrade, "INSERT INTO fee_structures
        (academic_year_id, grade_id, fee_category_id, name_en, name_ar, amount, due_date)
        VALUES ({$yearId}, {$gradeId}, {$categoryId}, 'Upgrade Tuition', 'رسوم الترقية', 1234.50, DATE '2098-10-01')");
    $invoiceId = insertRow($upgrade, "INSERT INTO student_invoices
        (invoice_number, student_id, academic_year_id, title, total_amount, discount_amount, paid_amount, status, due_date)
        VALUES ('UPG-INV-1', {$student1}, {$yearId}, 'رسوم الترقية', 1234.50, 100.00, 234.50, 'partial', DATE '2098-10-01')");

    $examId = insertRow($upgrade, "INSERT INTO exams (academic_year_id, name_en, name_ar, term)
        VALUES ({$yearId}, 'Upgrade Exam', 'اختبار الترقية', 1)");
    insertRow($upgrade, "INSERT INTO exam_scores (exam_id, student_id, subject_id, score, recorded_by)
        VALUES ({$examId}, {$student1}, {$subjectId}, 88.50, {$userId})");

    check((int) $upgrade->query('SELECT COUNT(*) FROM students')->fetchColumn() === 3, 'The 046 fixture holds three students');

    // The actual upgrade: the same real runner, the same real directory.
    $upgradeResult = $service->run($upgrade, $migrations);
    $upgradeFailure = $upgradeResult['failure'];
    check(
        $upgradeFailure === null,
        'The full migration set upgrades an 046 database without error',
        $upgradeFailure === null ? '' : $upgradeFailure['migration'] . ': ' . $upgradeFailure['error']
    );
    $expectedUpgradeCount = $migrationCount - 46;
    check(count($upgradeResult['applied']) === $expectedUpgradeCount,
        'The upgrade applies exactly migrations 047-' . substr($lastMigrationName, 0, 3),
        (string) count($upgradeResult['applied']));
    check(
        ($upgradeResult['applied'][0] ?? '') === '047_executive_office.sql'
        && ($upgradeResult['applied'][$expectedUpgradeCount - 1] ?? '') === $lastMigrationName,
        'The upgrade starts at 047 and ends at ' . substr($lastMigrationName, 0, 3),
        implode(', ', $upgradeResult['applied'])
    );
    check(
        (int) $upgrade->query('SELECT COUNT(*) FROM migrations')->fetchColumn() === $migrationCount,
        'The upgraded database records all ' . $migrationCount . ' migrations'
    );

    $upgradeTables = $upgrade->query(
        "SELECT c.relname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
         WHERE n.nspname = 'public' AND c.relkind = 'r' AND c.relname <> 'migrations' ORDER BY c.relname"
    )->fetchAll(PDO::FETCH_COLUMN);
    check($upgradeTables === $freshTables,
        'The upgraded database ends with the same table set as a fresh install',
        count($upgradeTables) . ' vs ' . count($freshTables));

    // ------------------------------------------------------- data preservation
    fwrite(STDOUT, "\nExisting school data after the upgrade\n");

    $studentNames = $upgrade->query(
        "SELECT student_code, full_name FROM students ORDER BY student_code"
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    check(count($studentNames) === 3, 'Every pre-upgrade student still exists', (string) count($studentNames));
    check(
        ($studentNames['UPG-002'] ?? '') === 'طالبة الترقية الثانية',
        'An Arabic student name survives the upgrade byte-for-byte'
    );
    $student3Row = $upgrade->query(
        "SELECT gender, date_of_birth FROM students WHERE student_code = 'UPG-003'"
    )->fetch();
    check(
        $student3Row !== false && $student3Row['gender'] === null && $student3Row['date_of_birth'] === null,
        'A student with unknown gender and date of birth stays unknown'
    );

    $invoice = $upgrade->query(
        "SELECT total_amount, discount_amount, paid_amount, status FROM student_invoices
         WHERE invoice_number = 'UPG-INV-1'"
    )->fetch();
    check(
        $invoice !== false
        && number_format((float) $invoice['total_amount'], 2, '.', '') === '1234.50'
        && number_format((float) $invoice['discount_amount'], 2, '.', '') === '100.00'
        && number_format((float) $invoice['paid_amount'], 2, '.', '') === '234.50'
        && $invoice['status'] === 'partial',
        'The partly paid invoice keeps its amounts and status'
    );

    $application = $upgrade->query(
        "SELECT status, assessment_score FROM admissions_applications WHERE application_number = 'UPG-APP-1'"
    )->fetch();
    check(
        $application !== false
        && $application['status'] === 'assessment'
        && number_format((float) $application['assessment_score'], 2, '.', '') === '77.50',
        'An in-progress admissions application keeps its stage and score'
    );

    $oldScore = $upgrade->query(
        "SELECT score FROM exam_scores WHERE student_id = {$student1} AND subject_id = {$subjectId}"
    )->fetchColumn();
    check(number_format((float) $oldScore, 2, '.', '') === '88.50', 'An existing exam score is unchanged');

    check(
        (int) $upgrade->query('SELECT COUNT(*) FROM timetables')->fetchColumn() === 3,
        'All three pre-upgrade timetable lessons remain'
    );
    $roomsAssigned = (int) $upgrade->query(
        'SELECT COUNT(*) FROM timetables WHERE room_id IS NOT NULL'
    )->fetchColumn();
    check($roomsAssigned === 0, 'Existing lessons start with no room, rather than a guessed one');

    $notification = $upgrade->query(
        "SELECT dedupe_key, resolved_at FROM notifications WHERE title_en = 'Old notice'"
    )->fetch();
    check(
        $notification !== false && $notification['dedupe_key'] === null && $notification['resolved_at'] === null,
        'An existing notification gains no invented dedupe key or resolution'
    );

    $oldStructure = $upgrade->query(
        "SELECT class_id, student_id FROM fee_structures WHERE id = {$feeStructureId}"
    )->fetch();
    check(
        $oldStructure !== false && $oldStructure['class_id'] === null && $oldStructure['student_id'] === null,
        'An existing fee structure keeps its original school-wide applicability'
    );

    // New module tables must arrive empty: an upgrade provisions capability,
    // never invented school records. executive_positions is the exception --
    // migration 047 seeds the three reference position titles, which are
    // platform vocabulary, not staff assignments.
    $emptyNewTables = ['executive_tasks', 'assessments', 'homework_assignments',
        'intervention_plans', 'rubric_templates', 'projects', 'calendar_events', 'rooms'];
    $nonEmpty = [];
    foreach ($emptyNewTables as $table) {
        if ((int) $upgrade->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn() !== 0) {
            $nonEmpty[] = $table;
        }
    }
    check($nonEmpty === [], 'The new modules arrive empty on an upgraded school database', implode(', ', $nonEmpty));

    // ---------------------------------------------------- new modules on old data
    fwrite(STDOUT, "\nNew modules referencing pre-upgrade rows\n");

    $positionId = insertRow($upgrade, "INSERT INTO executive_positions (code, name_en, name_ar, position_rank)
        VALUES ('UPG-POS', 'Upgrade Position', 'منصب الترقية', 10)");
    $departmentId = insertRow($upgrade, "INSERT INTO executive_departments (code, name_en, name_ar)
        VALUES ('UPG-DEPT', 'Upgrade Department', 'إدارة الترقية')");
    $membership1 = insertRow($upgrade, "INSERT INTO executive_memberships
        (user_id, position_id, department_id, starts_on, created_by)
        VALUES ({$userId}, {$positionId}, {$departmentId}, DATE '2098-09-01', {$userId})");
    $membership2 = insertRow($upgrade, "INSERT INTO executive_memberships
        (teacher_id, position_id, starts_on)
        VALUES ({$teacher1}, {$positionId}, DATE '2098-09-01')");
    check($membership1 > 0 && $membership2 > 0, 'Executive memberships can name an existing login and an existing teacher');

    $taskId = insertRow($upgrade, "INSERT INTO executive_tasks
        (reference, title, department_id, assignee_membership_id, created_by, status, progress)
        VALUES ('UPG-TASK-1', 'مهمة الترقية', {$departmentId}, {$membership1}, {$userId}, 'in_progress', 40)");
    insertRow($upgrade, "INSERT INTO executive_task_updates (task_id, user_id, kind, progress)
        VALUES ({$taskId}, {$userId}, 'progress', 60)");
    expectRejected($upgrade, "INSERT INTO executive_tasks
        (reference, title, progress) VALUES ('UPG-TASK-BAD', 'bad', 140)",
        'An Executive task cannot report more than 100% progress');

    $meetingId = insertRow($upgrade, "INSERT INTO executive_meetings
        (title, scheduled_at, organizer_id)
        VALUES ('اجتماع الترقية', TIMESTAMP '2098-09-15 10:00:00', {$userId})");
    insertRow($upgrade, "INSERT INTO executive_meeting_attendees (meeting_id, membership_id)
        VALUES ({$meetingId}, {$membership2})");
    insertRow($upgrade, "INSERT INTO executive_decisions
        (reference, subject, body, owner_membership_id, created_by)
        VALUES ('UPG-DEC-1', 'قرار الترقية', 'نص القرار', {$membership1}, {$userId})");
    insertRow($upgrade, "INSERT INTO executive_requests (reference, subject, requester_id)
        VALUES ('UPG-REQ-1', 'طلب الترقية', {$userId})");
    insertRow($upgrade, "INSERT INTO executive_correspondence (reference, subject, doc_date)
        VALUES ('UPG-COR-1', 'مراسلة الترقية', DATE '2098-09-18')");

    $documentId = insertRow($upgrade, "INSERT INTO executive_documents
        (reference, title, owner_membership_id, created_by)
        VALUES ('UPG-DOC-1', 'مستند الترقية', {$membership1}, {$userId})");
    insertRow($upgrade, "INSERT INTO executive_document_versions
        (document_id, version_no, original_name, stored_name, mime_type, size_bytes, checksum_sha256, uploaded_by)
        VALUES ({$documentId}, 1, 'upgrade.pdf', 'upgrade-test.pdf', 'application/pdf', 128,
                '" . str_repeat('c', 64) . "', {$userId})");
    check(
        (int) $upgrade->query("SELECT COUNT(*) FROM executive_document_versions WHERE document_id = {$documentId}")->fetchColumn() === 1,
        'An Executive document keeps its uploaded version'
    );

    $delegationId = insertRow($upgrade, "INSERT INTO executive_delegations
        (delegator_membership_id, delegate_membership_id, scope, starts_on, ends_on, status, created_by)
        VALUES ({$membership1}, {$membership2}, 'tasks', DATE '2098-09-01', DATE '2098-09-30', 'active', {$userId})");
    expectRejected($upgrade, "INSERT INTO executive_delegations
        (delegator_membership_id, delegate_membership_id, scope, starts_on, ends_on)
        VALUES ({$membership1}, {$membership1}, 'tasks', DATE '2098-09-01', DATE '2098-09-30')",
        'A membership cannot delegate to itself');
    check($delegationId > 0, 'A delegation can be recorded between two existing memberships');

    $assessmentId = insertRow($upgrade, "INSERT INTO assessments
        (academic_year_id, class_id, subject_id, assessment_type, assessment_date)
        VALUES ({$yearId}, {$classId}, {$subjectId}, 'weekly', DATE '2098-10-04')");
    insertRow($upgrade, "INSERT INTO assessment_scores (assessment_id, student_id, status, score)
        VALUES ({$assessmentId}, {$student2}, 'scored', 18.50)");
    insertRow($upgrade, "INSERT INTO assessment_scores (assessment_id, student_id, status, score)
        VALUES ({$assessmentId}, {$student3}, 'absent', NULL)");
    expectRejected($upgrade, "INSERT INTO assessment_scores (assessment_id, student_id, status, score)
        VALUES ({$assessmentId}, {$student2}, 'scored', 19.00)",
        'One student cannot hold two rows for the same weekly assessment');
    check(
        (int) $upgrade->query("SELECT COUNT(*) FROM assessment_scores WHERE assessment_id = {$assessmentId}")->fetchColumn() === 2,
        'A scored student and an absent student coexist on one assessment'
    );

    $homeworkId = insertRow($upgrade, "INSERT INTO homework_assignments
        (academic_year_id, class_id, subject_id, title, homework_type, assigned_on, due_on, status)
        VALUES ({$yearId}, {$classId}, {$subjectId}, 'واجب الترقية', 'written', DATE '2098-10-05', DATE '2098-10-08', 'published')");
    $submissionId = insertRow($upgrade, "INSERT INTO homework_submissions (assignment_id, student_id, status)
        VALUES ({$homeworkId}, {$student1}, 'submitted')");
    $checksum = str_repeat('a', 64);
    insertRow($upgrade, "INSERT INTO homework_attachments
        (assignment_id, student_id, original_name, stored_name, mime_type, size_bytes, checksum_sha256, uploaded_by)
        VALUES ({$homeworkId}, {$student1}, 'homework.pdf', 'homework-upgrade.pdf', 'application/pdf', 256, '{$checksum}', {$userId})");
    expectRejected($upgrade, "INSERT INTO homework_attachments
        (assignment_id, student_id, original_name, stored_name, mime_type, size_bytes, checksum_sha256)
        VALUES ({$homeworkId}, {$student1}, 'homework-copy.pdf', 'homework-copy.pdf', 'application/pdf', 256, '{$checksum}')",
        'The exact same homework file is rejected as a double upload');
    insertRow($upgrade, "INSERT INTO homework_attachments
        (assignment_id, student_id, original_name, stored_name, mime_type, size_bytes, checksum_sha256)
        VALUES ({$homeworkId}, NULL, 'pile-1.pdf', 'pile-1.pdf', 'application/pdf', 10, '{$checksum}')");
    insertRow($upgrade, "INSERT INTO homework_attachments
        (assignment_id, student_id, original_name, stored_name, mime_type, size_bytes, checksum_sha256)
        VALUES ({$homeworkId}, NULL, 'pile-2.pdf', 'pile-2.pdf', 'application/pdf', 10, '{$checksum}')");
    check(
        (int) $upgrade->query("SELECT COUNT(*) FROM homework_attachments WHERE assignment_id = {$homeworkId}")->fetchColumn() === 3,
        'Two unmatched paper piles may share the same bytes while a matched duplicate is rejected'
    );
    check($submissionId > 0, 'A homework submission references a pre-upgrade student');

    $planId = insertRow($upgrade, "INSERT INTO intervention_plans
        (academic_year_id, student_id, class_id, subject_id, reason, concern, target, owner_user_id, started_on)
        VALUES ({$yearId}, {$student3}, {$classId}, {$subjectId}, 'performance',
                'يحتاج دعماً في القراءة', 'الوصول إلى المستوى المتوقع', {$userId}, DATE '2098-10-06')");
    insertRow($upgrade, "INSERT INTO intervention_updates (intervention_id, note, progress, recorded_on, recorded_by)
        VALUES ({$planId}, 'تحسن أولي', 'improved', DATE '2098-10-20', {$userId})");
    check($planId > 0, 'An intervention plan and its first update reference existing rows');

    $rubricId = insertRow($upgrade, "INSERT INTO rubric_templates
        (academic_year_id, name_en, name_ar, subject_id, grade_id, created_by)
        VALUES ({$yearId}, 'Upgrade Rubric', 'سلم تقدير الترقية', {$subjectId}, {$gradeId}, {$userId})");
    $criterionId = insertRow($upgrade, "INSERT INTO rubric_criteria (rubric_id, sort_order, name_en, name_ar)
        VALUES ({$rubricId}, 1, 'Participation', 'المشاركة')");
    $levelId = insertRow($upgrade, "INSERT INTO rubric_levels (rubric_id, code, name_en, name_ar, score)
        VALUES ({$rubricId}, 'proficient', 'Proficient', 'متقن', 3)");
    $observationId = insertRow($upgrade, "INSERT INTO rubric_observations
        (academic_year_id, rubric_id, class_id, subject_id, teacher_id, observed_on, created_by)
        VALUES ({$yearId}, {$rubricId}, {$classId}, {$subjectId}, {$teacher2}, DATE '2098-10-21', {$userId})");
    insertRow($upgrade, "INSERT INTO rubric_observation_scores
        (observation_id, student_id, criterion_id, level_id, score)
        VALUES ({$observationId}, {$student1}, {$criterionId}, {$levelId}, 3)");
    expectRejected($upgrade, "INSERT INTO rubric_observation_scores
        (observation_id, student_id, criterion_id, level_id, score)
        VALUES ({$observationId}, {$student1}, {$criterionId}, {$levelId}, 3)",
        'A rubric criterion cannot be scored twice for one student in one observation');
    check($observationId > 0, 'A rubric observation references existing class, teacher and student rows');

    $projectId = insertRow($upgrade, "INSERT INTO projects
        (academic_year_id, class_id, title_en, title_ar, project_type, starts_on, due_on, status)
        VALUES ({$yearId}, {$classId}, 'Upgrade Project', 'مشروع الترقية', 'group',
                DATE '2098-10-01', DATE '2098-11-01', 'active')");
    $scoresBefore = (int) $upgrade->query('SELECT COUNT(*) FROM assessment_scores')->fetchColumn();
    insertRow($upgrade, "INSERT INTO project_evaluations (project_id, student_id, score, status, evaluated_on)
        VALUES ({$projectId}, {$student1}, 88.00, 'final', DATE '2098-11-02')");
    expectRejected($upgrade, "INSERT INTO project_evaluations (project_id, student_id, score, status, evaluated_on)
        VALUES ({$projectId}, {$student2}, 140.00, 'draft', DATE '2098-11-02')",
        'A project evaluation outside 0-100 is rejected');
    check(
        (int) $upgrade->query('SELECT COUNT(*) FROM assessment_scores')->fetchColumn() === $scoresBefore,
        'A project evaluation never writes a subject score'
    );

    insertRow($upgrade, "INSERT INTO calendar_events
        (academic_year_id, title_en, title_ar, event_type, starts_on, ends_on)
        VALUES ({$yearId}, 'Upgrade Holiday', 'عطلة الترقية', 'holiday', DATE '2098-09-10', DATE '2098-09-12')");
    expectRejected($upgrade, "INSERT INTO calendar_events
        (academic_year_id, title_en, title_ar, event_type, starts_on, ends_on)
        VALUES ({$yearId}, 'Backwards', 'معكوس', 'event', DATE '2098-09-12', DATE '2098-09-10')",
        'A calendar event cannot end before it starts');

    $roomId = insertRow($upgrade, "INSERT INTO rooms (code, name_en, name_ar, capacity)
        VALUES ('UPG-R1', 'Upgrade Room', 'قاعة الترقية', 30)");
    $upgrade->exec("UPDATE timetables SET room_id = {$roomId} WHERE id = {$timetable1}");
    check(
        (int) $upgrade->query("SELECT room_id FROM timetables WHERE id = {$timetable1}")->fetchColumn() === $roomId,
        'A pre-upgrade lesson can be assigned to a new room'
    );
    expectRejected($upgrade, "UPDATE timetables SET room_id = {$roomId} WHERE id = {$timetable3}",
        'A room cannot host two lessons in the same period');
    $upgrade->exec("UPDATE timetables SET room_id = NULL WHERE id = {$timetable1}");
    check(
        (int) $upgrade->query("SELECT COUNT(*) FROM timetables WHERE id = {$timetable1}")->fetchColumn() === 1,
        'Releasing a room keeps the original lesson in place'
    );

    insertRow($upgrade, "INSERT INTO admissions_documents (application_id, kind, is_received)
        VALUES ({$applicationId}, 'birth_certificate', 0)");
    expectRejected($upgrade, "INSERT INTO admissions_documents (application_id, kind, is_received)
        VALUES ({$applicationId}, 'birth_certificate', 1)",
        'A checklist line cannot be duplicated for an existing application');
    insertRow($upgrade, "INSERT INTO admissions_history (application_id, from_status, to_status, note)
        VALUES ({$applicationId}, NULL, 'assessment', 'upgraded')");
    check(
        (int) $upgrade->query("SELECT COUNT(*) FROM admissions_history WHERE application_id = {$applicationId}")->fetchColumn() === 1,
        'The admissions trail starts for a pre-upgrade application'
    );

    $upgrade->exec("UPDATE fee_structures SET class_id = {$classId}, student_id = {$student1}
        WHERE id = {$feeStructureId}");
    $scoped = $upgrade->query("SELECT class_id, student_id FROM fee_structures WHERE id = {$feeStructureId}")->fetch();
    check(
        $scoped !== false
        && (int) $scoped['class_id'] === $classId
        && (int) $scoped['student_id'] === $student1,
        'An existing fee structure can be narrowed to one class and student'
    );
    $linkedInvoice = insertRow($upgrade, "INSERT INTO student_invoices
        (invoice_number, student_id, academic_year_id, fee_structure_id, title, total_amount, due_date)
        VALUES ('UPG-INV-2', {$student1}, {$yearId}, {$feeStructureId}, 'رسوم الترقية', 1234.50, DATE '2098-10-01')");
    $upgrade->exec("DELETE FROM fee_structures WHERE id = {$feeStructureId}");
    $orphaned = $upgrade->query("SELECT fee_structure_id FROM student_invoices WHERE id = {$linkedInvoice}")->fetch();
    check(
        $orphaned !== false && $orphaned['fee_structure_id'] === null,
        'Deleting a fee structure clears the invoice link without deleting billed money'
    );
    check(
        (int) $upgrade->query("SELECT COUNT(*) FROM student_invoices WHERE invoice_number = 'UPG-INV-1'")->fetchColumn() === 1,
        'The original invoice survives every new-module operation'
    );

    $upgrade->exec("INSERT INTO notifications (user_id, title_en, title_ar, body_en, body_ar, dedupe_key)
        VALUES ({$userId}, 'A', 'أ', 'B', 'ب', 'upgrade:condition:1')");
    expectRejected($upgrade, "INSERT INTO notifications (user_id, title_en, title_ar, body_en, body_ar, dedupe_key)
        VALUES ({$userId}, 'A', 'أ', 'B', 'ب', 'upgrade:condition:1')",
        'The same standing condition cannot notify twice after the upgrade');
    check(
        (int) $upgrade->query("SELECT COUNT(*) FROM notifications WHERE dedupe_key IS NULL")->fetchColumn() === 1,
        'Per-event notifications without a key remain unlimited'
    );
} catch (Throwable $e) {
    check(false, 'exception: ' . $e->getMessage(), $e->getFile() . ':' . $e->getLine());
} finally {
    $fresh = null;
    $upgrade = null;
    foreach ([$freshDb, $upgradeDb] as $database) {
        try {
            $admin->exec('SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = ' . $admin->quote($database));
            $admin->exec('DROP DATABASE IF EXISTS ' . $database);
        } catch (Throwable) {
            // Best-effort cleanup; the database name is unique to this run.
        }
    }
    removeTree($partialDir);
    removeTree($baselineSeedsDir);
}

echo str_repeat('-', 60), "\n";
printf("PostgreSQL fresh install and upgrade: %d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
