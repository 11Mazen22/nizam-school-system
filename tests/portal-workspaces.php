<?php

declare(strict_types=1);

/**
 * Portal workspaces.
 *
 * The portals are a projection, not a second source of truth. These assertions
 * check that the projection (a) composes the owning services rather than
 * re-deriving their numbers, (b) hides the internal parts of a support plan
 * from the learner, and (c) never returns another learner's rows.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\HomeworkService;
use App\Services\PortalService;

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

$db = Database::connection();
$db->beginTransaction();

try {
    fwrite(STDOUT, "Portal workspace tests\n" . str_repeat('=', 60) . "\n");

    $yearId = (int) $db->query('SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($yearId <= 0) {
        throw new RuntimeException('No active academic year.');
    }

    $row = $db->query(
        "SELECT e.student_id, e.class_id FROM student_enrollments e
         WHERE e.academic_year_id = {$yearId} AND e.status = 'active' AND e.class_id IS NOT NULL
         ORDER BY e.student_id LIMIT 1"
    )->fetch();
    if ($row === false) {
        throw new RuntimeException('No enrolled student to read.');
    }
    $studentId = (int) $row['student_id'];
    $classId = (int) $row['class_id'];

    $service = new PortalService();
    $workspace = $service->studentWorkspace($studentId, $yearId);

    // --- shape ------------------------------------------------------------
    foreach (['enrollment', 'attendance', 'homework', 'weekly', 'projects', 'rubrics', 'support_goals', 'summary'] as $key) {
        check(array_key_exists($key, $workspace), "The workspace exposes '{$key}'");
    }
    check(($workspace['enrollment']['class_id'] ?? null) === $classId, 'The workspace resolves the current class from enrollment');

    // --- attendance is composed, not recomputed ---------------------------
    $attendance = (new \App\Repositories\AttendanceRepository())->summaryForStudent($studentId, $yearId);
    if ($attendance !== null && (int) $attendance['total_records'] > 0) {
        $expected = round(((int) $attendance['present_count'] + (int) $attendance['late_count']) / (int) $attendance['total_records'] * 100, 1);
        check($workspace['attendance_rate'] === $expected, 'The attendance rate matches the attendance module exactly');
        check($workspace['summary']['attendance_rate'] === $expected, 'The summary repeats the same attendance figure');
    } else {
        check($workspace['attendance_rate'] === null, 'With no attendance records the rate is null, not zero');
        check($workspace['summary']['attendance_rate'] === null, 'The summary reports null too, not a fabricated 100%');
    }

    // --- homework figure is the owning service's figure ------------------
    $homework = (new HomeworkService())->forStudent($studentId, $yearId);
    check($workspace['summary']['homework_pending'] === (int) $homework['summary']['pending'], 'Pending homework matches HomeworkService');
    check($workspace['summary']['homework_completion'] === $homework['summary']['completion'], 'Homework completion matches HomeworkService');

    // --- support goals: learner projection only --------------------------
    $db->exec("DELETE FROM intervention_plans WHERE student_id = {$studentId} AND target = 'QA portal goal'");
    $db->exec(
        "INSERT INTO intervention_plans
            (academic_year_id, student_id, class_id, reason, concern, target, started_on, review_on, status, created_at)
         VALUES ({$yearId}, {$studentId}, {$classId}, 'performance',
                 'QA confidential concern text', 'QA portal goal', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 14 DAY), 'open', NOW())"
    );
    $withPlan = $service->studentWorkspace($studentId, $yearId);
    $goal = $withPlan['support_goals'][0] ?? null;
    check($goal !== null, 'An open support plan appears in the learner workspace');
    check($goal !== null && $goal['target'] === 'QA portal goal', 'The learner sees the goal they are working on');
    check($goal !== null && !array_key_exists('concern', $goal), 'The internal concern is not exposed to the learner');
    check($goal !== null && !array_key_exists('outcome', $goal), 'Internal outcome notes are not exposed to the learner');
    check($goal !== null && !array_key_exists('owner_user_id', $goal), 'The plan owner is not exposed to the learner');
    check($goal !== null && $goal['status'] === 'open', 'The plan status is exposed as a status, not as free text');

    // --- isolation --------------------------------------------------------
    // A learner placed in a class, chosen deliberately: the official package
    // also holds learners whose source section has no school class, and those
    // are correctly unassigned. Picking one at random tested the fixture's
    // luck, not the projection.
    $other = $db->query(
        "SELECT student_id FROM student_enrollments WHERE academic_year_id = {$yearId}
           AND status = 'active' AND class_id IS NOT NULL AND student_id <> {$studentId} LIMIT 1"
    )->fetchColumn();
    if ((int) $other > 0) {
        $otherWorkspace = $service->studentWorkspace((int) $other, $yearId);
        check(($otherWorkspace['support_goals'][0]['target'] ?? null) !== 'QA portal goal', 'Another learner does not receive this support goal');
        check(($otherWorkspace['enrollment']['class_id'] ?? null) !== null, 'The other learner resolves their own class');
    }

    // The unassigned case is a real, supported state (a learner awaiting a
    // school-confirmed class), not a hole to hide: the projection must say
    // "no class" rather than invent one.
    $unassigned = $db->query(
        "SELECT student_id FROM student_enrollments WHERE academic_year_id = {$yearId}
           AND status = 'active' AND class_id IS NULL LIMIT 1"
    )->fetchColumn();
    if ((int) $unassigned > 0) {
        $pendingWorkspace = $service->studentWorkspace((int) $unassigned, $yearId);
        check(
            array_key_exists('class_id', $pendingWorkspace['enrollment'])
                && $pendingWorkspace['enrollment']['class_id'] === null
                && $pendingWorkspace['enrollment']['class_name'] === null,
            'A learner awaiting a class resolves to no class, not a fabricated one'
        );
    }

    $unknown = $service->studentWorkspace(999999999, $yearId);
    check($unknown['enrollment'] === null, 'An unknown learner has no enrollment, not an exception');
    check($unknown['support_goals'] === [], 'An unknown learner has no support goals');
    check($unknown['attendance_rate'] === null, 'An unknown learner has no attendance rate');

    // --- children map -----------------------------------------------------
    $children = $service->childrenWorkspaces([$studentId], $yearId);
    check(array_keys($children) === [$studentId], 'The guardian map is keyed by the approved child ids only');
    check($children[$studentId]['summary'] === $service->studentWorkspace($studentId, $yearId)['summary'], 'The map reuses the same aggregation');

    // --- teacher scope ----------------------------------------------------
    $teacherId = (int) $db->query(
        "SELECT teacher_id FROM teacher_assignments WHERE academic_year_id = {$yearId}
           AND status = 'active' LIMIT 1"
    )->fetchColumn();
    if ($teacherId > 0) {
        $teacher = $service->teacherWorkspace($teacherId, $yearId);
        check(array_key_exists('class_ids', $teacher) && array_key_exists('review_queue', $teacher), 'The teacher workspace reports classes and its review queue');
        check(in_array($classId, $teacher['class_ids'], true) || $teacher['class_ids'] === [], 'Teacher class scope is derived from active assignments');
        foreach ($teacher['review_queue'] as $item) {
            if ((int) ($item['teacher_id'] ?? 0) !== $teacherId) {
                check(false, 'The review queue leaked another teacher\'s assignment');
                break;
            }
        }
        check(true, 'The review queue only contains the teacher\'s own assignments');

        // REQ-14.3: the teacher workspace is the whole working day, not a card
        // wall -- today's periods, the classes, the assessment schedule, the
        // homework awaiting review and the support plans for those classes.
        foreach (['today_timetable', 'assessments', 'homework', 'support_plans'] as $section) {
            check(array_key_exists($section, $teacher), 'The teacher workspace carries ' . $section);
        }
        check(is_array($teacher['today_timetable']), 'Today\'s timetable is a list, not free text');
        check(isset($teacher['summary']['classes']) && isset($teacher['summary']['reviews_pending']),
            'The workspace summarises classes and pending reviews');
        foreach ($teacher['support_plans'] as $plan) {
            if (!in_array((int) ($plan['class_id'] ?? 0), $teacher['class_ids'], true)) {
                check(false, 'A support plan leaked a class outside the teacher\'s scope');
                break;
            }
        }
        check(true, 'Support plans stay inside the teacher\'s own classes');
    }

    // --- family child profile --------------------------------------------
    $guardianUser = (int) $db->query('SELECT user_id FROM guardians WHERE user_id IS NOT NULL LIMIT 1')->fetchColumn();
    $profile = $service->childProfile($studentId, $yearId, $guardianUser > 0 ? $guardianUser : null);
    check(isset($profile['workspace'], $profile['invoices'], $profile['balance'], $profile['attendance_events'], $profile['calendar']), 'The child profile exposes the workspace, billing, attendance events and calendar');
    $expectedBalance = 0.0;
    foreach ($profile['invoices'] as $invoiceRow) {
        if ((string) $invoiceRow['status'] === 'cancelled') {
            continue;
        }
        $expectedBalance += (float) $invoiceRow['total_amount'] - (float) $invoiceRow['discount_amount'] - (float) $invoiceRow['paid_amount'];
    }
    check(abs((float) $profile['balance'] - round($expectedBalance, 2)) < 0.005, 'The outstanding balance is exactly the invoices the finance module issued');
    $profileGoal = $profile['workspace']['support_goals'][0] ?? null;
    check($profileGoal !== null && !array_key_exists('concern', $profileGoal), 'The guardian projection does not expose the staff concern');
    check($profileGoal !== null && !array_key_exists('outcome', $profileGoal), 'The guardian projection does not expose outcome notes');
    check($profileGoal !== null && ($profileGoal['student_name'] ?? null) !== null, 'A support plan names the learner it belongs to');
    check(array_key_exists('exams', $profile['workspace']) && array_key_exists('timetable', $profile['workspace']), 'The learner workspace carries published results and the class timetable');

    // --- publication control ---------------------------------------------
    $db->exec("DELETE FROM exams WHERE academic_year_id = {$yearId} AND name_en IN ('QA portal withheld', 'QA portal published')");
    $db->exec("INSERT INTO exams (academic_year_id, name_en, name_ar, term, max_score, weight, is_active, created_at) VALUES ({$yearId}, 'QA portal withheld', 'QA portal withheld AR', 1, 100, 100, 0, NOW())");
    $withheldExam = (int) $db->lastInsertId();
    $db->exec("INSERT INTO exams (academic_year_id, name_en, name_ar, term, max_score, weight, is_active, created_at) VALUES ({$yearId}, 'QA portal published', 'QA portal published AR', 1, 100, 100, 1, NOW())");
    $publishedExam = (int) $db->lastInsertId();
    $subjectId = (int) $db->query('SELECT id FROM subjects ORDER BY id LIMIT 1')->fetchColumn();
    if ($subjectId > 0) {
        $db->exec("INSERT INTO exam_scores (exam_id, student_id, subject_id, score) VALUES ({$withheldExam}, {$studentId}, {$subjectId}, 99)");
        $db->exec("INSERT INTO exam_scores (exam_id, student_id, subject_id, score) VALUES ({$publishedExam}, {$studentId}, {$subjectId}, 71)");
    }
    $exams = $service->studentWorkspace($studentId, $yearId)['exams'];
    $examNames = array_map(static fn (array $examRow): string => (string) $examRow['exam_name_en'], $exams);
    check(!in_array('QA portal withheld', $examNames, true), 'An exam that is not published is absent from the learner portal');
    check(in_array('QA portal published', $examNames, true), 'A published exam appears in the learner portal');

    // --- Student Affairs aggregation --------------------------------------
    $affairs = $service->studentAffairsWorkspace($yearId);
    check(isset($affairs['summary'], $affairs['classes'], $affairs['discipline'], $affairs['plans'], $affairs['attendance_bands']), 'The Student Affairs workspace exposes its summary and sections');
    $openPlans = count(array_filter($affairs['plans'], static fn (array $plan): bool => (bool) $plan['is_open']));
    check((int) $affairs['summary']['open_plans'] === $openPlans, 'Open support plans are counted from the office\'s own rows');
    foreach ($affairs['attendance_bands'] as $bandRow) {
        $absences = (int) $bandRow['absences'];
        $expectedBand = $absences >= 6 ? '6+' : ($absences >= 3 ? '3-5' : ($absences >= 1 ? '1-2' : '0'));
        check($bandRow['band'] === $expectedBand, 'Attendance band is descriptive and matches the recorded absences');
    }
    check($affairs['discipline'] === [] || isset($affairs['discipline'][0]['full_name']), 'Conduct rows carry the learner they belong to');

    // --- Examination Administration ---------------------------------------
    $examination = $service->examinationWorkspace($yearId);
    check(isset($examination['summary'], $examination['exams'], $examination['classes']), 'The Examination Administration workspace exposes its summary and rows');
    $examRowsById = [];
    foreach ($examination['exams'] as $examRow) {
        $examRowsById[(int) $examRow['id']] = $examRow;
        if ($examRow['expected'] > 0) {
            $expectedCoverage = round(((int) $examRow['entered'] / (int) $examRow['expected']) * 100, 1);
            check($examRow['coverage_percent'] === $expectedCoverage, 'Coverage is entered ÷ expected, computed once in the service');
        }
        check($examRow['is_published'] === ((int) $examRow['is_active'] === 1), 'Publication state is the exams flag, not a separate copy');
    }
    check(($examRowsById[$withheldExam]['is_published'] ?? null) === false, 'The withheld exam is reported as not published');
    check((int) $examination['summary']['exams'] === count($examination['exams']), 'The exam count is the number of rows the office can act on');

    // --- query budgets ----------------------------------------------------
    $selects = static function (PDO $pdo): int {
        $status = $pdo->query("SHOW SESSION STATUS LIKE 'Com_select'")->fetch();
        return (int) ($status['Value'] ?? 0);
    };
    $teacherForBudget = (int) $db->query("SELECT teacher_id FROM teacher_assignments WHERE academic_year_id = {$yearId} AND status = 'active' LIMIT 1")->fetchColumn();
    if ($teacherForBudget > 0) {
        $before = $selects($db);
        $service->teacherWorkspace($teacherForBudget, $yearId);
        $teacherQueries = $selects($db) - $before;
        check($teacherQueries <= 12, 'The teacher workspace stays within 12 SELECTs (measured ' . $teacherQueries . ')');
    }
    $before = $selects($db);
    $service->studentAffairsWorkspace($yearId);
    $affairsQueries = $selects($db) - $before;
    check($affairsQueries <= 18, 'The Student Affairs workspace stays within 18 SELECTs (measured ' . $affairsQueries . ')');

    $before = $selects($db);
    $service->examinationWorkspace($yearId);
    $examQueries = $selects($db) - $before;
    check($examQueries <= 12, 'Examination Administration stays within 12 SELECTs (measured ' . $examQueries . ')');

    // --- read-only --------------------------------------------------------
    $assessmentCount = (int) $db->query('SELECT COUNT(*) FROM assessments')->fetchColumn();
    $service->studentWorkspace($studentId, $yearId);
    check((int) $db->query('SELECT COUNT(*) FROM assessments')->fetchColumn() === $assessmentCount, 'Building a workspace writes no assessment row');
} catch (Throwable $e) {
    $failed++;
    $failures[] = 'Unexpected: ' . $e->getMessage();
    fwrite(STDOUT, '  FAIL  Unexpected: ' . $e->getMessage() . "\n");
} finally {
    $db->rollBack();
}

fwrite(STDOUT, "\n{$passed} passed, {$failed} failed.\n");
if ($failed > 0) {
    fwrite(STDOUT, "\nFailed assertions:\n");
    foreach ($failures as $failure) {
        fwrite(STDOUT, "  - {$failure}\n");
    }
    exit(1);
}
fwrite(STDOUT, "PASS: portal composition, learner-safe projection, isolation and read-only behaviour\n");
