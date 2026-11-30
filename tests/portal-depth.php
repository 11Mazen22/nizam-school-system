<?php

declare(strict_types=1);

/**
 * Portal depth (REQ-P.2 through P.8, P.10 and P.13).
 *
 * Everything runs inside one transaction that is always rolled back. The suite
 * drives the real services against real tables:
 *
 *   P.2  the learner's academic life (framework, subjects, attempts,
 *        eligibility) comes from the Baccalaureate readiness engine;
 *   P.3  a learner may hand in work for their own class only, cannot overwrite
 *        a teacher's decision or score, and a late hand-in is recorded late;
 *   P.4  a project row carries the learner's own team, role and contribution;
 *   P.5  attendance history and the development/support view are visible;
 *   P.6  announcements and notifications are reachable by permission;
 *   P.7  a guardian with several children gets one workspace per child;
 *   P.8  a guardian sees marks/homework/projects and only published exams;
 *   P.10 the guardian balance is invoices minus discount minus payments;
 *   P.13 the teacher assessment sheet is the same bulk editor staff use.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\GuardianRepository;
use App\Services\HomeworkService;
use App\Services\PortalService;

$passed = 0;
$failed = 0;

function check(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");

        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}\n");
}

/** @return string the thrown code, or '' when nothing was thrown */
function caught(callable $work): string
{
    try {
        $work();
    } catch (Throwable $e) {
        return $e->getMessage();
    }

    return '';
}

$db = Database::connection();
$portals = new PortalService();
$homework = new HomeworkService();
$suffix = strtolower(bin2hex(random_bytes(3)));

fwrite(STDOUT, "Schema\n");
foreach (['homework_submissions', 'attendance_records', 'student_invoices', 'student_guardians'] as $table) {
    try {
        $db->query('SELECT 1 FROM ' . $table . ' LIMIT 1');
        check(true, "Table {$table} is readable");
    } catch (Throwable) {
        check(false, "Table {$table} is readable");
    }
}

$db->beginTransaction();

try {
    $yearId = (int) ($db->query('SELECT id FROM academic_years ORDER BY is_active DESC, id DESC LIMIT 1')->fetchColumn() ?: 0);
    $classId = (int) ($db->query(
        "SELECT class_id FROM student_enrollments
          WHERE academic_year_id = {$yearId} AND class_id IS NOT NULL AND status IN ('active','repeated')
          GROUP BY class_id ORDER BY COUNT(*) DESC LIMIT 1"
    )->fetchColumn() ?: 0);
    $studentId = (int) ($db->query(
        "SELECT student_id FROM student_enrollments
          WHERE class_id = {$classId} AND academic_year_id = {$yearId} AND status IN ('active','repeated')
          ORDER BY student_id LIMIT 1"
    )->fetchColumn() ?: 0);
    $subjectId = (int) ($db->query('SELECT id FROM subjects ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    $adminId = (int) ($db->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    $outsiderId = (int) ($db->query(
        "SELECT s.id FROM students s
          WHERE s.status = 'active'
            AND s.id NOT IN (SELECT student_id FROM student_enrollments
                              WHERE class_id = {$classId} AND academic_year_id = {$yearId})
          ORDER BY s.id LIMIT 1"
    )->fetchColumn() ?: 0);
    check($yearId > 0 && $classId > 0 && $studentId > 0 && $subjectId > 0 && $adminId > 0 && $outsiderId > 0,
        'The fixture year, class, learner, subject, officer and outsider exist');

    // ── P.2 academic life ────────────────────────────────────────────────
    fwrite(STDOUT, "\nP.2 Academic life\n");
    $life = $portals->studentAcademicLife($studentId, $yearId);
    check(is_array($life), 'An enrolled learner has an academic-life record');
    foreach (['class_name', 'track', 'pathway_en', 'rules', 'components', 'eligibility', 'subjects', 'assessments'] as $key) {
        check(array_key_exists($key, (array) $life), "The record carries '{$key}'");
    }
    check(in_array((string) $life['eligibility'], ['eligible', 'not_eligible', 'pending', 'not_applicable'], true),
        'Eligibility is one of the engine statuses');
    check((new \App\Services\BaccalaureateReadinessService())->student($studentId, $yearId)['eligibility'] === $life['eligibility'],
        'The portal uses the readiness engine, not a second calculation');

    $noEnrollment = $db->prepare(
        "INSERT INTO students (student_code, full_name, status, created_at, updated_at)
         VALUES (:code, :name, 'active', NOW(), NOW())"
    );
    $noEnrollment->execute(['code' => 'PDZERO-' . $suffix, 'name' => 'Portal Probe Zero ' . $suffix]);
    $noEnrollmentId = (int) $db->lastInsertId();
    check($portals->studentAcademicLife($noEnrollmentId, $yearId) === null,
        'A learner with no enrollment has no academic-life record, not an invented one');

    // ── P.3 homework submission ───────────────────────────────────────────
    fwrite(STDOUT, "\nP.3 Homework submission\n");
    $insertHomework = $db->prepare(
        "INSERT INTO homework_assignments
            (academic_year_id, class_id, subject_id, title, instructions, homework_type,
             assigned_on, due_on, status, max_score, created_by, created_at, updated_at)
         VALUES (:year, :class, :subject, :title, 'Probe', 'written',
             :assigned, :due, :status, 10, :created, NOW(), NOW())"
    );
    $makeHomework = static function (string $label, string $due, string $status) use ($insertHomework, $db, $yearId, $classId, $subjectId, $adminId, $suffix): int {
        $insertHomework->execute([
            'year' => $yearId,
            'class' => $classId,
            'subject' => $subjectId,
            'title' => 'Portal probe ' . $label . ' ' . $suffix,
            'assigned' => date('Y-m-d', strtotime('-7 days')),
            'due' => $due,
            'status' => $status,
            'created' => $adminId,
        ]);

        return (int) $db->lastInsertId();
    };

    $openId = $makeHomework('open', date('Y-m-d'), 'published');
    $lateId = $makeHomework('late', date('Y-m-d', strtotime('-3 days')), 'published');
    $draftId = $makeHomework('draft', date('Y-m-d'), 'draft');

    check(caught(fn () => $homework->submitByStudent($openId, $studentId, null, '   ', $adminId)) === HomeworkService::ERR_SUBMISSION_EMPTY,
        'An empty hand-in is refused');
    check(caught(fn () => $homework->submitByStudent($openId, $outsiderId, null, 'My work', $adminId)) === HomeworkService::ERR_STUDENT,
        'A learner outside the class cannot submit');
    check(caught(fn () => $homework->submitByStudent($draftId, $studentId, null, 'My work', $adminId)) === HomeworkService::ERR_SUBMISSION_CLOSED,
        'A draft assignment accepts no submission');

    $stored = [
        'stored_name' => 'homework_student/' . bin2hex(random_bytes(8)) . '.pdf',
        'original_name' => 'probe.pdf',
        'mime_type' => 'application/pdf',
        'size_bytes' => 1234,
        'checksum_sha256' => hash('sha256', $suffix . 'open'),
    ];
    $first = $homework->submitByStudent($openId, $studentId, $stored, 'Here is my work', $adminId);
    check($first['status'] === 'submitted' && $first['late'] === false, 'An on-time hand-in is recorded as submitted');
    check($first['attachment'] === true, 'The hand-in reports its attachment');
    check(count($homework->attachmentsFor($openId, $studentId)) === 1, 'The learner attachment is stored against their own record');

    $row = $db->query("SELECT * FROM homework_submissions WHERE assignment_id = {$openId} AND student_id = {$studentId}")->fetch();
    check((string) $row['status'] === 'submitted', 'The submission row holds the submitted status');
    check((string) $row['submitted_on'] === date('Y-m-d'), 'The submission date is the day it was handed in');
    check($row['score'] === null && $row['feedback'] === null, 'A learner hand-in writes no score and no feedback');

    // Teacher records an outcome; a later learner hand-in must not erase it.
    $db->exec("UPDATE homework_submissions SET status = 'submitted', score = 8.00, feedback = 'Good work'
                WHERE assignment_id = {$openId} AND student_id = {$studentId}");
    $homework->submitByStudent($openId, $studentId, null, 'Resubmitted note', $adminId);
    $row = $db->query("SELECT * FROM homework_submissions WHERE assignment_id = {$openId} AND student_id = {$studentId}")->fetch();
    check((float) $row['score'] === 8.0, 'A resubmission preserves the teacher score');
    check((string) $row['feedback'] === 'Good work', 'A resubmission preserves the teacher feedback');

    $db->exec("UPDATE homework_submissions SET status = 'missing' WHERE assignment_id = {$openId} AND student_id = {$studentId}");
    check(caught(fn () => $homework->submitByStudent($openId, $studentId, null, 'Too late?', $adminId)) === HomeworkService::ERR_SUBMISSION_LOCKED,
        'A teacher decision of missing is not overwritten by the learner');

    $late = $homework->submitByStudent($lateId, $studentId, null, 'Late but done', $adminId);
    check($late['status'] === 'late' && $late['late'] === true, 'A hand-in after the due date is recorded as late');

    check(caught(fn () => $homework->submitByStudent(99999999, $studentId, null, 'Ghost', $adminId)) === HomeworkService::ERR_NOT_FOUND,
        'A missing assignment is refused');

    // ── P.4 project contribution ──────────────────────────────────────────
    fwrite(STDOUT, "\nP.4 Project contribution\n");
    $insertProject = $db->prepare(
        "INSERT INTO projects (academic_year_id, title_en, title_ar, project_type, class_id,
             starts_on, due_on, status, created_by, created_at, updated_at)
         VALUES (:year, :en, :ar, 'group', :class, :starts, :due, 'active', :created, NOW(), NOW())"
    );
    $insertProject->execute([
        'year' => $yearId,
        'en' => 'Portal Probe Project ' . $suffix,
        'ar' => 'مشروع بوابة ' . $suffix,
        'class' => $classId,
        'starts' => date('Y-m-d', strtotime('-7 days')),
        'due' => date('Y-m-d', strtotime('+7 days')),
        'created' => $adminId,
    ]);
    $projectId = (int) $db->lastInsertId();
    $db->prepare('INSERT INTO project_teams (project_id, name, created_at) VALUES (:project, :name, NOW())')
        ->execute(['project' => $projectId, 'name' => 'Team ' . $suffix]);
    $teamId = (int) $db->lastInsertId();
    $db->prepare(
        'INSERT INTO project_members (project_id, team_id, student_id, role, contribution, joined_at)
         VALUES (:project, :team, :student, :role, :contribution, NOW())'
    )->execute([
        'project' => $projectId,
        'team' => $teamId,
        'student' => $studentId,
        'role' => 'Researcher',
        'contribution' => 'Collected the primary sources',
    ]);

    $workspace = $portals->studentWorkspace($studentId, $yearId);
    $projectRow = null;
    foreach ($workspace['projects']['rows'] as $candidate) {
        if ((int) $candidate['id'] === $projectId) {
            $projectRow = $candidate;
        }
    }
    check($projectRow !== null, 'The project appears in the learner workspace');
    check($projectRow !== null && (string) $projectRow['team_name'] === 'Team ' . $suffix, 'The project row carries the team');
    check($projectRow !== null && (string) $projectRow['role'] === 'Researcher', 'The project row carries the learner role');
    check($projectRow !== null && (string) $projectRow['contribution'] === 'Collected the primary sources',
        'The project row carries the learner contribution');

    // ── P.5 attendance history ────────────────────────────────────────────
    fwrite(STDOUT, "\nP.5 Attendance history\n");
    $db->prepare(
        "INSERT INTO attendance_records (academic_year_id, class_id, student_id, record_date, status, notes, created_at, updated_at)
         VALUES (:year, :class, :student, :date, 'late', 'Probe', NOW(), NOW())"
    )->execute([
        'year' => $yearId,
        'class' => $classId,
        'student' => $studentId,
        'date' => '2026-01-05',
    ]);
    $workspace = $portals->studentWorkspace($studentId, $yearId);
    check($workspace['attendance'] !== null, 'The attendance summary exists');
    check(($workspace['attendance']['late_count'] ?? 0) >= 1, 'The late record is counted');
    $foundEvent = false;
    foreach ($workspace['attendance_events'] as $event) {
        if ((string) $event['record_date'] === '2026-01-05' && (string) $event['status'] === 'late') {
            $foundEvent = true;
        }
    }
    check($foundEvent, 'The learner attendance history lists the late event');
    check(array_key_exists('support_goals', $workspace), 'The development view exposes support goals');

    // ── P.6 announcements and notifications ───────────────────────────────
    fwrite(STDOUT, "\nP.6 Communication reachability\n");
    $nav = [];
    foreach (navItems() as $item) {
        $nav[(string) $item['key']] = $item;
    }
    check(isset($nav['notifications']) && $nav['notifications']['permission'] === null,
        'Notifications are open to every signed-in account, with no permission gate');
    check(isset($nav['announcements']) && $nav['announcements']['permission'] === 'announcements.view',
        'Announcements are gated by announcements.view');
    $rolePermissions = static function (int $roleId) use ($db): array {
        $stmt = $db->prepare(
            'SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = :role'
        );
        $stmt->execute(['role' => $roleId]);

        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    };
    $studentRoleId = (int) ($db->query("SELECT id FROM roles WHERE code = 'student'")->fetchColumn() ?: 0);
    $parentRoleId = (int) ($db->query("SELECT id FROM roles WHERE code = 'parent'")->fetchColumn() ?: 0);
    $studentPermissions = $rolePermissions($studentRoleId);
    $parentPermissions = $rolePermissions($parentRoleId);
    check(in_array('announcements.view', $studentPermissions, true), 'The learner role holds announcements.view');
    check(in_array('announcements.view', $parentPermissions, true), 'The guardian role holds announcements.view');
    check(!in_array('announcements.manage', $studentPermissions, true), 'The learner role cannot publish announcements');
    check(!in_array('announcements.manage', $parentPermissions, true), 'The guardian role cannot publish announcements');

    // ── P.8 published-only results ────────────────────────────────────────
    fwrite(STDOUT, "\nP.8 Published results only\n");
    $insertExam = $db->prepare(
        "INSERT INTO exams (academic_year_id, name_en, name_ar, term, max_score, weight, is_active, created_at)
         VALUES (:year, :en, :ar, 1, 100, 1, :active, NOW())"
    );
    $insertExam->execute(['year' => $yearId, 'en' => 'Published probe ' . $suffix, 'ar' => 'منشور ' . $suffix, 'active' => 1]);
    $publishedExamId = (int) $db->lastInsertId();
    $insertExam->execute(['year' => $yearId, 'en' => 'Withheld probe ' . $suffix, 'ar' => 'محجوب ' . $suffix, 'active' => 0]);
    $withheldExamId = (int) $db->lastInsertId();
    $insertScore = $db->prepare(
        'INSERT INTO exam_scores (exam_id, student_id, subject_id, score, recorded_by, created_at, updated_at)
         VALUES (:exam, :student, :subject, 80, :recorded, NOW(), NOW())'
    );
    $insertScore->execute(['exam' => $publishedExamId, 'student' => $studentId, 'subject' => $subjectId, 'recorded' => $adminId]);
    $insertScore->execute(['exam' => $withheldExamId, 'student' => $studentId, 'subject' => $subjectId, 'recorded' => $adminId]);

    $workspace = $portals->studentWorkspace($studentId, $yearId);
    $publishedSeen = false;
    foreach ($workspace['exams'] as $score) {
        if ((int) $score['exam_id'] === $publishedExamId) {
            $publishedSeen = true;
        }
        check((int) $score['exam_id'] !== $withheldExamId, 'A withheld exam score is absent from the workspace');
    }
    check($publishedSeen, 'A published exam score is present in the workspace');

    // ── P.7/P.10 guardian projection ──────────────────────────────────────
    fwrite(STDOUT, "\nP.7/P.10 Guardian projection\n");
    $secondChildId = (int) ($db->query(
        "SELECT student_id FROM student_enrollments
          WHERE class_id = {$classId} AND academic_year_id = {$yearId}
            AND status IN ('active','repeated') AND student_id <> {$studentId}
          ORDER BY student_id LIMIT 1"
    )->fetchColumn() ?: 0);
    check($secondChildId > 0, 'A second child exists in the fixture class');

    $parentRoleId = (int) ($db->query("SELECT id FROM roles WHERE code = 'parent'")->fetchColumn() ?: 0);
    check($parentRoleId > 0, 'The guardian role exists on this installation');

    $db->prepare(
        "INSERT INTO users (username, password_hash, full_name, role_id, is_active, failed_attempts, session_epoch, must_change_password, created_at, updated_at)
         VALUES (:username, 'probe', :name, :role, 1, 0, 0, 0, NOW(), NOW())"
    )->execute(['username' => 'pdparent-' . $suffix, 'name' => 'Portal Parent ' . $suffix, 'role' => $parentRoleId]);
    $guardianUserId = (int) $db->lastInsertId();
    $db->prepare(
        "INSERT INTO guardians (full_name, phone, relationship_type, user_id, created_at, updated_at)
         VALUES (:name, '01000000000', 'father', :user, NOW(), NOW())"
    )->execute(['name' => 'Portal Parent ' . $suffix, 'user' => $guardianUserId]);
    $guardianId = (int) $db->lastInsertId();

    $link = $db->prepare(
        "INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, is_emergency, can_pickup, receives_reports,
             verified_at, verified_by, verification_reference, created_at)
         VALUES (:student, :guardian, 'father', 1, 1, 1, 1, NOW(), :verified_by, :reference, NOW())"
    );
    $link->execute(['student' => $studentId, 'guardian' => $guardianId, 'verified_by' => $adminId, 'reference' => 'REF-' . $suffix]);
    $link->execute(['student' => $secondChildId, 'guardian' => $guardianId, 'verified_by' => $adminId, 'reference' => 'REF2-' . $suffix]);

    $guardianRepo = new GuardianRepository();
    $guardians = $guardianRepo->forUser($guardianUserId);
    $guardian = $guardians[0] ?? null;
    check($guardian !== null && (int) $guardian['id'] === $guardianId, 'The guardian account resolves to its verified relationship');
    $children = $guardianRepo->getStudentsForGuardian($guardianId, true);
    check(count($children) === 2, 'The guardian has both children');

    $workspaces = $portals->childrenWorkspaces(array_map(static fn (array $c): int => (int) $c['id'], $children), $yearId);
    check(count($workspaces) === 2 && isset($workspaces[$studentId], $workspaces[$secondChildId]),
        'One workspace is produced per child');

    $db->prepare(
        "INSERT INTO student_invoices (invoice_number, student_id, academic_year_id, title, total_amount, discount_amount, paid_amount, status, due_date, created_at, updated_at)
         VALUES (:number, :student, :year, 'Term fee', 1000.00, 100.00, 250.00, 'partial', :due, NOW(), NOW())"
    )->execute([
        'number' => 'INV-' . $suffix,
        'student' => $studentId,
        'year' => $yearId,
        'due' => date('Y-m-d', strtotime('+14 days')),
    ]);
    $db->prepare(
        "INSERT INTO student_invoices (invoice_number, student_id, academic_year_id, title, total_amount, discount_amount, paid_amount, status, due_date, created_at, updated_at)
         VALUES (:number, :student, :year, 'Cancelled fee', 500.00, 0.00, 0.00, 'cancelled', :due, NOW(), NOW())"
    )->execute([
        'number' => 'INVX-' . $suffix,
        'student' => $studentId,
        'year' => $yearId,
        'due' => date('Y-m-d', strtotime('+14 days')),
    ]);

    $profile = $portals->childProfile($studentId, $yearId, $guardianUserId);
    check(count($profile['invoices']) === 2, 'Both invoices are visible to the guardian');
    check((float) $profile['balance'] === 650.0, 'The balance is total minus discount minus paid, excluding cancelled');
    check(array_key_exists('messages', $profile), 'The guardian projection carries school messages');
    check(array_key_exists('attendance_events', $profile), 'The guardian projection carries attendance history');
    check(array_key_exists('calendar', $profile), 'The guardian projection carries school dates');
    check(array_key_exists('workspace', $profile) && isset($profile['workspace']['homework']), 'The child record carries homework');
    check(isset($profile['workspace']['projects']['rows']), 'The child record carries projects');

    // Revocation takes access away immediately.
    $db->exec("UPDATE student_guardians SET revoked_at = NOW(), revoked_by = {$adminId}, revocation_reason = 'Probe'
                WHERE guardian_id = {$guardianId} AND student_id = {$secondChildId}");
    $afterRevoke = $guardianRepo->getStudentsForGuardian($guardianId, true);
    check(count($afterRevoke) === 1 && (int) $afterRevoke[0]['id'] === $studentId,
        'A revoked link removes that child from the portal immediately');

    // ── P.13 teacher bulk assessment ──────────────────────────────────────
    fwrite(STDOUT, "\nP.13 Teacher assessment workspace\n");
    $teacherId = (int) ($db->query(
        "SELECT teacher_id FROM teacher_assignments
          WHERE class_id = {$classId} AND academic_year_id = {$yearId} AND status = 'active'
          ORDER BY id LIMIT 1"
    )->fetchColumn() ?: 0);
    if ($teacherId > 0) {
        $teacherWorkspace = $portals->teacherWorkspace($teacherId, $yearId);
        // These are the keys views/portal/teacher.php reads, not an older
        // working set: the workspace was renamed when the portal was rebuilt.
        $keys = [
            'assignments', 'class_ids', 'learners_by_class', 'today_timetable',
            'review_queue', 'assessments', 'projects', 'homework', 'support_plans', 'summary',
        ];
        foreach ($keys as $key) {
            check(array_key_exists($key, $teacherWorkspace), "The teacher workspace carries '{$key}'");
        }
        $summary = $teacherWorkspace['summary'] ?? [];
        check(
            is_array($summary)
            && (int) ($summary['classes'] ?? -1) === count($teacherWorkspace['assignments']),
            'The teacher summary counts the assignments it carries'
        );
    } else {
        check(true, 'No active teacher assignment in the fixture class (bulk sheet covered by tests/weekly-assessments.php)');
    }
} catch (Throwable $e) {
    check(false, 'The portal-depth suite ran to completion (' . $e->getMessage() . ')');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
