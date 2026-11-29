<?php

declare(strict_types=1);

/**
 * Weekly assessment recording: validation, score sheet, statistics and
 * atomicity. Runs inside one transaction that is always rolled back, so the
 * real school database keeps nothing.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\AssessmentRepository;
use App\Services\ReportService;
use App\Services\WeeklyAssessmentService;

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

function expectCode(callable $fn, string $code, string $label): void
{
    try {
        $fn();
        check(false, $label . ' (expected ' . $code . ', nothing thrown)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $code, $label . ($e->getMessage() === $code ? '' : ' (got ' . $e->getMessage() . ')'));
    }
}

$db = Database::connection();
$db->beginTransaction();

try {
    fwrite(STDOUT, "Weekly assessment tests\n" . str_repeat('=', 60) . "\n");

    $yearId = (int) $db->query('SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($yearId <= 0) {
        $yearId = (int) $db->query('SELECT id FROM academic_years ORDER BY id LIMIT 1')->fetchColumn();
    }
    if ($yearId <= 0) {
        throw new RuntimeException('No academic year available for the test.');
    }

    $gradeId = (int) $db->query('SELECT id FROM grades ORDER BY sort_order, id LIMIT 1')->fetchColumn();
    if ($gradeId <= 0) {
        $db->exec("INSERT INTO grades (name_ar, name_en, sort_order) VALUES ('اختبار', 'QA Grade', 90)");
        $gradeId = (int) $db->lastInsertId();
    }

    $db->exec("DELETE FROM classes WHERE name = 'QA-WA-CLASS'");
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$gradeId}, {$yearId}, 'QA-WA-CLASS', 1)");
    $classId = (int) $db->lastInsertId();

    $db->exec("DELETE FROM classes WHERE name = 'QA-WA-OTHER'");
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$gradeId}, {$yearId}, 'QA-WA-OTHER', 1)");
    $otherClassId = (int) $db->lastInsertId();

    $subjectId = (int) $db->query('SELECT id FROM subjects WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($subjectId <= 0) {
        $db->exec("INSERT INTO subjects (code, name_en, name_ar, is_active) VALUES ('QAWA', 'QA Subject', 'مادة اختبار', 1)");
        $subjectId = (int) $db->lastInsertId();
    }

    $students = [];
    foreach ([1, 2, 3] as $index) {
        $code = 'QA-WA-000' . $index;
        $db->exec("DELETE e FROM student_enrollments e JOIN students s ON s.id = e.student_id WHERE s.student_code = '{$code}'");
        $db->exec("DELETE FROM students WHERE student_code = '{$code}'");
        $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
                   VALUES ('{$code}', 'QA Assessment Student {$index}', 'm', '2012-01-0{$index}', 'muslim', 'active')");
        $studentId = (int) $db->lastInsertId();
        $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
                   VALUES ({$studentId}, {$yearId}, {$gradeId}, {$classId}, '2026-09-01', 'active')");
        $students[] = $studentId;
    }

    $db->exec("DELETE s FROM student_enrollments s JOIN students st ON st.id = s.student_id WHERE st.student_code = 'QA-WA-OUT'");
    $db->exec("DELETE FROM students WHERE student_code = 'QA-WA-OUT'");
    $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
               VALUES ('QA-WA-OUT', 'QA Other Class Student', 'f', '2012-05-05', 'muslim', 'active')");
    $outsiderId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
               VALUES ({$outsiderId}, {$yearId}, {$gradeId}, {$otherClassId}, '2026-09-01', 'active')");

    $service = new WeeklyAssessmentService(new AssessmentRepository());
    $repo = new AssessmentRepository();

    $base = [
        'class_id'        => $classId,
        'subject_id'      => $subjectId,
        'assessment_type' => 'weekly',
        'assessment_date' => '2026-10-06',
        'max_score'       => '20',
        'title'           => 'QA weekly assessment',
        'learning_outcomes' => 'QA outcome',
        'notes'           => '',
    ];

    $assessmentId = $service->create($yearId, $base, null);
    check($assessmentId > 0, 'A valid weekly assessment is created');

    $stored = $repo->find($assessmentId);
    check($stored !== null && (int) $stored['class_id'] === $classId, 'The assessment is stored against the right class');
    check($stored !== null && (float) $stored['max_score'] === 20.0, 'The maximum score is stored');
    check($stored !== null && (string) $stored['assessment_type'] === 'weekly', 'The assessment type is stored');

    expectCode(fn () => $service->create($yearId, $base, null), WeeklyAssessmentService::ERR_DUPLICATE, 'A duplicate slot is refused');
    expectCode(
        fn () => $service->create($yearId, array_merge($base, ['assessment_date' => '2026-10-13', 'max_score' => '0']), null),
        WeeklyAssessmentService::ERR_MAX_SCORE,
        'A zero maximum score is refused'
    );
    expectCode(
        fn () => $service->create($yearId, array_merge($base, ['assessment_date' => '2026-02-31']), null),
        WeeklyAssessmentService::ERR_DATE,
        'An impossible date is refused'
    );
    expectCode(
        fn () => $service->create($yearId, array_merge($base, ['assessment_date' => '2026-10-20', 'class_id' => 0]), null),
        WeeklyAssessmentService::ERR_CLASS,
        'A class from no year is refused'
    );
    expectCode(
        fn () => $service->create($yearId, array_merge($base, ['assessment_date' => '2026-10-20', 'subject_id' => 0]), null),
        WeeklyAssessmentService::ERR_SUBJECT,
        'An unknown subject is refused'
    );
    expectCode(
        fn () => $service->create($yearId, array_merge($base, ['assessment_date' => '2026-10-20', 'assessment_type' => 'bogus']), null),
        WeeklyAssessmentService::ERR_TYPE,
        'An unknown assessment type is refused'
    );

    $sheet = $service->sheet($assessmentId);
    check(count($sheet['rows']) === 3, 'The sheet lists exactly the class students');
    check((int) $sheet['stats']['total'] === 3 && (int) $sheet['stats']['entered'] === 0, 'A fresh sheet reports nothing entered');
    check((int) $sheet['stats']['pending'] === 3, 'Every fresh row is pending');

    $saved = $service->saveScores(
        $assessmentId,
        [(string) $students[0] => 'scored', (string) $students[1] => 'absent', (string) $students[2] => 'missing'],
        [(string) $students[0] => '18'],
        [(string) $students[2] => 'Did not submit the worksheet']
    );
    check((int) $saved['stats']['entered'] === 3, 'Absence and non-submission count as entered decisions');
    check($saved['stats']['complete'] === true, 'The sheet is complete once every student is decided');
    check($saved['stats']['average'] === 18.0, 'The average uses scored rows only');
    check((int) $saved['stats']['absent'] === 1 && (int) $saved['stats']['missing'] === 1, 'Absence and non-submission are counted separately');
    check((int) $saved['stats']['scored'] === 1, 'Only one student is counted as scored');
    $feedback = (string) $saved['rows'][array_search($students[2], array_column($saved['rows'], 'student_id'), true)]['feedback'];
    check($feedback === 'Did not submit the worksheet', 'Feedback is stored');

    expectCode(
        fn () => $service->saveScores($assessmentId, [(string) $students[0] => 'scored'], [(string) $students[0] => '25'], []),
        WeeklyAssessmentService::ERR_SCORE_RANGE,
        'A score above the maximum is refused'
    );
    $unchanged = $service->sheet($assessmentId);
    $firstRow = $unchanged['rows'][array_search($students[0], array_column($unchanged['rows'], 'student_id'), true)];
    check($firstRow['score'] === 18.0, 'A refused save leaves the previous score untouched');

    expectCode(
        fn () => $service->saveScores($assessmentId, [(string) $outsiderId => 'scored'], [(string) $outsiderId => '10'], []),
        WeeklyAssessmentService::ERR_STUDENT,
        'A student from another class cannot be scored'
    );
    expectCode(
        fn () => $service->saveScores($assessmentId, [(string) $students[0] => 'bogus'], [], []),
        WeeklyAssessmentService::ERR_STATUS,
        'An unknown status is refused'
    );

    $cleared = $service->saveScores($assessmentId, [(string) $students[1] => ''], [], []);
    check((int) $cleared['stats']['entered'] === 2, 'Clearing a row returns the student to not entered');
    check((int) $cleared['stats']['absent'] === 0, 'A cleared absence is no longer counted');

    $exempt = $service->saveScores($assessmentId, [(string) $students[1] => 'exempt'], [], []);
    check((int) $exempt['stats']['exempt'] === 1, 'An exemption is recorded');
    check($exempt['stats']['average'] === 18.0, 'An exemption does not change the average');

    $belowHalf = $service->saveScores($assessmentId, [(string) $students[1] => 'scored'], [(string) $students[1] => '4'], []);
    check((int) $belowHalf['stats']['below_half'] === 1, 'A score below half the maximum is flagged');
    check($belowHalf['stats']['lowest'] === 4.0, 'The lowest score is reported');

    // Week derivation against a term that no existing term can overlap.
    $db->exec("INSERT INTO academic_terms (academic_year_id, name_en, name_ar, term_number, start_date, end_date, is_active, created_at)
               VALUES ({$yearId}, 'QA Term', 'فصل اختبار', 50, '2030-01-01', '2030-06-30', 0, NOW())");
    $futureId = $service->create($yearId, array_merge($base, ['assessment_date' => '2030-01-15']), null);
    $future = $repo->find($futureId);
    check($future !== null && (int) $future['week_number'] === 3, 'The school week is derived from the covering term');
    check($future !== null && (int) $future['term_id'] > 0, 'The covering term is linked to the assessment');

    $listed = $service->listForYear($yearId, $classId, $subjectId);
    $found = null;
    foreach ($listed as $row) {
        if ((int) $row['id'] === $assessmentId) {
            $found = $row;
            break;
        }
    }
    check($found !== null, 'The recorded assessment appears in the year list');
    check($found !== null && (int) $found['student_count'] === 3, 'The list reports the class size');
    check($found !== null && (int) $found['entered_count'] === 3, 'The list reports how many students are decided');

    $filtered = $service->listForYear($yearId, $otherClassId, null);
    $leaked = false;
    foreach ($filtered as $row) {
        if ((int) $row['id'] === $assessmentId) {
            $leaked = true;
            break;
        }
    }
    check(!$leaked, 'The class filter excludes other classes');

    // --- the same data as the profile and class overview read it ---------
    $db->exec("DELETE FROM teacher_assignments WHERE class_id = {$classId} AND academic_year_id = {$yearId}");
    $db->exec("DELETE FROM teachers WHERE teacher_code = 'QA-WA-T1'");
    $db->exec("INSERT INTO teachers (teacher_code, full_name, status) VALUES ('QA-WA-T1', 'QA Assessment Teacher', 'active')");
    $qaTeacherId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO teacher_assignments (teacher_id, subject_id, class_id, academic_year_id, weekly_periods, status)
               VALUES ({$qaTeacherId}, {$subjectId}, {$classId}, {$yearId}, 4, 'active')");

    $profile = $service->forStudent($students[0], $yearId);
    check((int) $profile['summary']['recorded'] === 1, 'The student profile reports one recorded result');
    check($profile['summary']['average_percent'] === 90.0, 'The student average is computed by the service, not the view');
    check((float) $profile['rows'][0]['score'] === 18.0, 'The profile row carries the recorded score');

    $missingProfile = $service->forStudent($students[2], $yearId);
    check((string) $missingProfile['rows'][0]['status'] === 'missing', 'A non-submission is reported as its own status');
    check($missingProfile['summary']['average_percent'] === null, 'A student with no scored result has no average');

    $classView = $service->forClass($classId, $yearId);
    check((int) $classView['summary']['assessments'] === 2, 'The class overview counts every recorded assessment');
    check((int) $classView['summary']['enrolled'] === 3, 'The class overview reports the real enrolment');
    check((int) $classView['summary']['expected'] === 6, 'Expected results are assessments multiplied by enrolment');
    check((int) $classView['summary']['entered'] === 3, 'The class overview counts the entered results');
    check((int) $classView['summary']['completion'] === 50, 'Completion is computed by the service');
    $coverage = $classView['coverage'][0] ?? [];
    check(($coverage['average_percent'] ?? null) === 55.0, 'The per-subject average uses each assessment maximum');
    check(in_array($assessmentId, array_map('intval', array_column($classView['recent'], 'id')), true), 'The class overview lists its recorded assessment');
    check(
        (int) $classView['summary']['assessments'] === count($service->listForYear($yearId, $classId)),
        'The coverage headline counts exactly the assessments the class lists'
    );

    // Archiving the staffing record must not erase recorded work from the
    // figures: the headline and the list both read the assessments table.
    $db->exec("UPDATE teacher_assignments SET status = 'archived' WHERE class_id = {$classId} AND subject_id = {$subjectId} AND academic_year_id = {$yearId}");
    $archived = $service->forClass($classId, $yearId);
    check($archived['coverage'] !== [], 'Coverage survives an archived teacher assignment');
    check((int) $archived['summary']['assessments'] > 0, 'A class with an archived assignment still reports its recorded assessments');
    check(
        (int) $archived['summary']['assessments'] === count($service->listForYear($yearId, $classId)),
        'An archived assignment cannot make the headline contradict the list'
    );
    $db->exec("UPDATE teacher_assignments SET status = 'active' WHERE class_id = {$classId} AND subject_id = {$subjectId} AND academic_year_id = {$yearId}");

    $profile = $service->forStudent($students[0], $yearId);
    $yearLabel = (string) $db->query("SELECT label FROM academic_years WHERE id = {$yearId}")->fetchColumn();
    check($profile['year_label'] === $yearLabel && $yearLabel !== '', 'The student assessment card carries the academic year it covers');

    // The report must be a second view of the same figures, not a second
    // calculation: every cell is compared against the class overview itself.
    $reports = new ReportService();
    $reportEn = $reports->build('weekly-assessments', ['year' => (string) $yearId, 'class' => (string) $classId], 'en');
    $reportAr = $reports->build('weekly-assessments', ['year' => (string) $yearId, 'class' => (string) $classId], 'ar');
    check($reportEn['title'] === 'Weekly Assessment Coverage', 'The report builds in English');
    check($reportAr['title'] === 'تغطية التقييمات الأسبوعية', 'The report builds in Arabic');
    check(count($reportEn['rows']) === count($classView['coverage']) && count($reportAr['rows']) === count($reportEn['rows']), 'Both locales describe the same subjects');
    check((int) $reportEn['rows'][0][1] === (int) $classView['coverage'][0]['assessment_count'], 'The report assessment count equals the class overview figure');
    check(
        $reportEn['rows'][0][4] === number_format((float) $classView['coverage'][0]['completion'], 1) . '%',
        'The report completion equals the class overview figure'
    );
    check($reportEn['rows'][0][0] !== $reportAr['rows'][0][0], 'Subject names are translated in the report');

    $schoolReport = $reports->build('weekly-assessments', ['year' => (string) $yearId], 'en');
    $schoolRow = null;
    foreach ($schoolReport['rows'] as $row) {
        if ($row[1] === 'QA-WA-CLASS') {
            $schoolRow = $row;
            break;
        }
    }
    check($schoolRow !== null, 'The school-wide report lists the class');
    check((int) $schoolRow[3] === (int) $classView['summary']['assessments'], 'The school-wide row carries the class page assessment count');
    check(
        $schoolRow[6] === number_format((float) $classView['summary']['completion'], 1) . '%',
        'The school-wide completion equals the class page figure'
    );

    // --- correction and audit trail ---------------------------------------
    $corrected = $service->update($assessmentId, [
        'max_score'         => '25',
        'title'             => 'Corrected weekly title',
        'learning_outcomes' => 'Corrected outcome',
        'notes'             => 'Fixed a typo',
    ]);
    check((float) $corrected['assessment']['max_score'] === 25.0, 'The maximum score can be corrected');
    check((string) $corrected['assessment']['title'] === 'Corrected weekly title', 'The title can be corrected');
    check((int) $corrected['stats']['scored'] > 0, 'Correction keeps the recorded results');

    expectCode(
        fn () => $service->update($assessmentId, ['max_score' => '10']),
        WeeklyAssessmentService::ERR_MAX_BELOW_SCORE,
        'The maximum cannot drop below a recorded score'
    );
    expectCode(
        fn () => $service->update($assessmentId, ['max_score' => '0']),
        WeeklyAssessmentService::ERR_MAX_SCORE,
        'A zero maximum is refused on correction'
    );

    $auditCount = static function (string $action, int $id) use ($db): int {
        $stmt = $db->prepare('SELECT COUNT(*) FROM activity_logs WHERE action = ? AND entity_id = ?');
        $stmt->execute([$action, $id]);
        return (int) $stmt->fetchColumn();
    };
    check($auditCount('assessment.create', $assessmentId) === 1, 'Creating an assessment writes one audit entry');
    check($auditCount('assessment.scores', $assessmentId) >= 1, 'Recording results writes an audit entry');
    check($auditCount('assessment.update', $assessmentId) === 1, 'A correction writes an audit entry');

    $scoreAudit = $db->prepare("SELECT metadata FROM activity_logs WHERE action = 'assessment.scores' AND entity_id = ? ORDER BY id DESC LIMIT 1");
    $scoreAudit->execute([$assessmentId]);
    $metadata = json_decode((string) $scoreAudit->fetchColumn(), true);
    check(is_array($metadata) && ($metadata['changes'] ?? []) !== [], 'The score audit entry carries the changed students');
    $firstChange = $metadata['changes'][0] ?? [];
    check(isset($firstChange['student'], $firstChange['from'], $firstChange['to']), 'Each change records the student and the before/after state');

    // Resubmitting identical values must not fabricate audit noise.
    $beforeNoop = $auditCount('assessment.scores', $assessmentId);
    $service->saveScores($assessmentId, [(string) $students[1] => 'scored'], [(string) $students[1] => '4'], []);
    check($auditCount('assessment.scores', $assessmentId) === $beforeNoop, 'An unchanged resubmission writes no audit entry');

    $service->cancel($assessmentId, 'Scheduled by mistake during QA', null);
    check($repo->find($assessmentId) !== null, 'A mistaken assessment is cancelled, not deleted');
    check((string) $repo->find($assessmentId)['status'] === 'cancelled', 'The assessment records its cancelled state');
    check((int) $db->query("SELECT COUNT(*) FROM assessment_scores WHERE assessment_id = {$assessmentId}")->fetchColumn() === 3, 'Cancelling keeps every recorded result');
    check($auditCount('assessment.cancel', $assessmentId) === 1, 'Cancellation writes an audit entry');
    $cancelAudit = $db->prepare("SELECT metadata FROM activity_logs WHERE action = 'assessment.cancel' AND entity_id = ?");
    $cancelAudit->execute([$assessmentId]);
    $snapshot = json_decode((string) $cancelAudit->fetchColumn(), true);
    check(is_array($snapshot) && ($snapshot['reason'] ?? '') === 'Scheduled by mistake during QA', 'The cancellation audit keeps the written reason');
} catch (Throwable $e) {
    check(false, 'Test run completed without an unexpected error: ' . $e->getMessage());
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n{$passed} passed, {$failed} failed.\n");
if ($failed > 0) {
    foreach ($failures as $failure) {
        fwrite(STDOUT, '  - ' . $failure . "\n");
    }
    exit(1);
}
fwrite(STDOUT, "PASS: weekly assessment validation, score sheet, statistics and atomicity\n");
exit(0);
