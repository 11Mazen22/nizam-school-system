<?php

declare(strict_types=1);

/**
 * Homework lifecycle: validation, draft/published/closed transitions, the
 * class review, its totals and atomicity.
 *
 * Runs inside one transaction that is always rolled back, so the real school
 * database keeps nothing. No homework is fabricated for any real class.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\HomeworkService;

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
    fwrite(STDOUT, "Homework tests\n" . str_repeat('=', 60) . "\n");

    $yearId = (int) $db->query('SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($yearId <= 0) {
        $yearId = (int) $db->query('SELECT id FROM academic_years ORDER BY id LIMIT 1')->fetchColumn();
    }
    if ($yearId <= 0) {
        throw new RuntimeException('No academic year available for the test.');
    }

    $otherYearId = (int) $db->query("SELECT id FROM academic_years WHERE id <> {$yearId} ORDER BY id LIMIT 1")->fetchColumn();

    $gradeId = (int) $db->query('SELECT id FROM grades ORDER BY sort_order, id LIMIT 1')->fetchColumn();
    if ($gradeId <= 0) {
        $db->exec("INSERT INTO grades (name_ar, name_en, sort_order) VALUES ('اختبار', 'QA Grade', 90)");
        $gradeId = (int) $db->lastInsertId();
    }

    $subjectId = (int) $db->query('SELECT id FROM subjects WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($subjectId <= 0) {
        $db->exec("INSERT INTO subjects (code, name_en, name_ar, is_active) VALUES ('QAHW', 'QA Subject', 'مادة اختبار', 1)");
        $subjectId = (int) $db->lastInsertId();
    }

    $db->exec("DELETE FROM classes WHERE name IN ('QA-HW-CLASS', 'QA-HW-OTHER')");
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$gradeId}, {$yearId}, 'QA-HW-CLASS', 1)");
    $classId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$gradeId}, {$yearId}, 'QA-HW-OTHER', 1)");
    $otherClassId = (int) $db->lastInsertId();

    $students = [];
    foreach ([1, 2, 3] as $index) {
        $code = 'QA-HW-' . $index;
        $db->exec("DELETE FROM students WHERE student_code = '{$code}'");
        $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
                   VALUES ('{$code}', 'QA Homework {$index}', 'm', '2012-01-01', 'muslim', 'active')");
        $studentId = (int) $db->lastInsertId();
        $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
                   VALUES ({$studentId}, {$yearId}, {$gradeId}, {$classId}, '2026-09-01', 'active')");
        $students[] = $studentId;
    }

    // A student in another class, to prove the roster is enforced.
    $db->exec("DELETE FROM students WHERE student_code = 'QA-HW-OUT'");
    $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
               VALUES ('QA-HW-OUT', 'QA Homework Outsider', 'm', '2012-01-01', 'muslim', 'active')");
    $outsiderId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
               VALUES ({$outsiderId}, {$yearId}, {$gradeId}, {$otherClassId}, '2026-09-01', 'active')");

    $db->exec("DELETE FROM teachers WHERE teacher_code = 'QA-HW-T'");
    $db->exec("INSERT INTO teachers (teacher_code, full_name, status) VALUES ('QA-HW-T', 'QA Homework Teacher', 'active')");
    $teacherId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO teacher_assignments (teacher_id, subject_id, class_id, academic_year_id, weekly_periods, status)
               VALUES ({$teacherId}, {$subjectId}, {$classId}, {$yearId}, 4, 'active')");

    $service = new HomeworkService();

    $valid = [
        'class_id' => (string) $classId,
        'subject_id' => (string) $subjectId,
        'title' => 'QA Homework Reading',
        'homework_type' => 'reading',
        'assigned_on' => '2026-10-06',
        'due_on' => '2026-10-13',
        'max_score' => '10',
        'instructions' => 'Read pages 12-18.',
        'learning_outcomes' => 'Identify the main idea.',
    ];

    // --- validation -------------------------------------------------------
    expectCode(fn () => $service->create($yearId, array_merge($valid, ['class_id' => '0']), null), HomeworkService::ERR_CLASS, 'A homework without a class is refused');
    if ($otherYearId > 0) {
        expectCode(fn () => $service->create($otherYearId, $valid, null), HomeworkService::ERR_CLASS, 'A class from another academic year is refused');
    }
    expectCode(fn () => $service->create($yearId, ['subject_id' => '999999'] + $valid, null), HomeworkService::ERR_SUBJECT, 'An unknown subject is refused');
    expectCode(fn () => $service->create($yearId, ['title' => 'x'] + $valid, null), HomeworkService::ERR_TITLE, 'A too-short title is refused');
    expectCode(fn () => $service->create($yearId, ['homework_type' => 'essay'] + $valid, null), HomeworkService::ERR_TYPE, 'An unknown homework type is refused');
    expectCode(fn () => $service->create($yearId, ['assigned_on' => '2026-02-30'] + $valid, null), HomeworkService::ERR_DATE, 'An impossible date is refused');
    expectCode(fn () => $service->create($yearId, ['due_on' => '2026-10-01'] + $valid, null), HomeworkService::ERR_ORDER, 'A due date before the assigned date is refused');
    expectCode(fn () => $service->create($yearId, ['max_score' => '0'] + $valid, null), HomeworkService::ERR_MAX_SCORE, 'A zero maximum score is refused');
    expectCode(fn () => $service->create($yearId, ['max_score' => 'lots'] + $valid, null), HomeworkService::ERR_MAX_SCORE, 'A non-numeric maximum score is refused');

    $homeworkId = $service->create($yearId, $valid, null);
    check($homeworkId > 0, 'A valid homework is created');

    $created = $service->find($homeworkId);
    check($created !== null && $created['status'] === 'draft', 'A new homework starts as a draft');
    check($created !== null && (int) $created['teacher_id'] === $teacherId, 'The assigned subject teacher is linked automatically');
    check($created !== null && (string) $created['title'] === 'QA Homework Reading', 'The title is stored as entered');

    expectCode(fn () => $service->create($yearId, $valid, null), HomeworkService::ERR_DUPLICATE, 'The same homework cannot be set twice');

    $noMark = $service->create($yearId, array_merge($valid, ['title' => 'QA Homework Practice', 'max_score' => '', 'due_on' => '2026-10-14']), null);
    check($noMark > 0, 'A homework can be set for completion only');
    check($service->find($noMark)['max_score'] === null, 'Completion-only homework stores no maximum score');

    // --- draft rules ------------------------------------------------------
    $draftSheet = $service->sheet($homeworkId);
    check($draftSheet['recording'] === false, 'A draft homework records no review');
    check(count($draftSheet['rows']) === 3, 'The draft sheet lists the three enrolled students');
    check($draftSheet['summary']['reviewed'] === 0, 'Nothing is reviewed on a new homework');

    expectCode(fn () => $service->saveReview($homeworkId, [(string) $students[0] => 'submitted'], [], []), HomeworkService::ERR_STATE, 'Review cannot be recorded before publishing');

    $service->publish($homeworkId);
    check($service->find($homeworkId)['status'] === 'published', 'Publishing moves the homework to published');
    expectCode(fn () => $service->publish($homeworkId), HomeworkService::ERR_STATE, 'Publishing twice is refused');

    // --- review -----------------------------------------------------------
    $sheet = $service->saveReview($homeworkId, [
        (string) $students[0] => 'submitted',
        (string) $students[1] => 'late',
        (string) $students[2] => 'missing',
    ], [
        (string) $students[0] => '8',
        (string) $students[1] => '6',
    ], [
        (string) $students[0] => 'Well done',
    ]);

    check($sheet['summary']['submitted'] === 1, 'The submitted student is counted');
    check($sheet['summary']['late'] === 1, 'The late student is counted');
    check($sheet['summary']['missing'] === 1, 'The missing student is counted');
    check($sheet['summary']['reviewed'] === 3 && $sheet['summary']['completion'] === 100, 'Completion counts reviewed students, not days');
    check($sheet['summary']['average_percent'] === 70.0, 'The average uses each score against its own maximum');
    check($sheet['rows'][0]['percent'] === 80.0 || $sheet['rows'][1]['percent'] === 80.0, 'A score is expressed as a percentage of the maximum');

    expectCode(fn () => $service->saveReview($homeworkId, [(string) $students[0] => 'submitted'], [(string) $students[0] => '11'], []), HomeworkService::ERR_SCORE_RANGE, 'A score above the maximum is refused');
    expectCode(fn () => $service->saveReview($homeworkId, [(string) $students[0] => 'submitted'], [(string) $students[0] => 'eight'], []), HomeworkService::ERR_SCORE_RANGE, 'A non-numeric score is refused');
    expectCode(fn () => $service->saveReview($homeworkId, [(string) $outsiderId => 'submitted'], [], []), HomeworkService::ERR_STUDENT, 'A student from another class is refused');
    expectCode(fn () => $service->saveReview($homeworkId, [(string) $students[0] => 'done'], [], []), HomeworkService::ERR_STATUS, 'An unknown submission state is refused');

    // A cleared row returns to "not reviewed".
    $cleared = $service->saveReview($homeworkId, [(string) $students[2] => ''], [], []);
    check($cleared['summary']['missing'] === 0 && $cleared['summary']['reviewed'] === 2, 'Clearing a review returns the student to not reviewed');

    // Completion-only homework refuses to store a mark.
    $service->publish($noMark);
    $practice = $service->saveReview($noMark, [(string) $students[0] => 'submitted'], [(string) $students[0] => '5'], []);
    check($practice['rows'][0]['score'] === null, 'A completion-only homework keeps no score');
    check($practice['summary']['average_percent'] === null, 'A completion-only homework reports no average');
    check($practice['summary']['completion'] === 33, 'Completion is rounded from the real roster');

    // --- closing ----------------------------------------------------------
    $service->close($homeworkId);
    check($service->find($homeworkId)['status'] === 'closed', 'Closing moves the homework to closed');
    expectCode(fn () => $service->close($homeworkId), HomeworkService::ERR_STATE, 'Closing twice is refused');

    $closedSheet = $service->saveReview($homeworkId, [(string) $students[2] => 'excused'], [], []);
    check($closedSheet['summary']['excused'] === 1, 'A closed homework still accepts a correction');
    check($closedSheet['summary']['reviewed'] === 3, 'The correction is reflected in the totals');

    // --- attention --------------------------------------------------------
    $attention = $service->attention($yearId);
    $attentionIds = array_map(static fn (array $row): int => (int) $row['id'], $attention);
    check(in_array($noMark, $attentionIds, true), 'A past-due homework with unrecorded students is flagged');
    $flagged = null;
    foreach ($attention as $row) {
        if ((int) $row['id'] === $noMark) {
            $flagged = $row;
            break;
        }
    }
    check($flagged !== null && (int) $flagged['unreviewed'] === 2, 'The alert counts the students still unrecorded');
    check($flagged !== null && (int) $flagged['days_overdue'] > 0, 'The alert reports how long the homework is overdue');
    check(!in_array($homeworkId, $attentionIds, true), 'A closed homework is not an alert');

    $service->saveReview($noMark, [(string) $students[1] => 'submitted', (string) $students[2] => 'submitted'], [], []);
    check(
        !in_array($noMark, array_map(static fn (array $row): int => (int) $row['id'], $service->attention($yearId)), true),
        'A fully reviewed homework stops being an alert'
    );

    // --- the student view -------------------------------------------------
    $studentView = $service->forStudent($students[0], $yearId);
    check($studentView['summary']['assigned'] === 2, 'The student view lists both published homework records');
    check($studentView['summary']['submitted'] === 2, 'The student view counts every submitted homework');
    check($studentView['summary']['completion'] === 100, 'The student view computes completion from the real records');

    $draftOnly = $service->create($yearId, array_merge($valid, ['title' => 'QA Homework Draft Only', 'due_on' => '2026-10-20']), null);
    check($service->forStudent($students[0], $yearId)['summary']['assigned'] === 2, 'A draft homework is invisible to the student view');
    $service->publish($draftOnly);
    check($service->forStudent($students[0], $yearId)['summary']['assigned'] === 3, 'Publishing makes the homework visible to the student');
    check($service->forStudent($outsiderId, $yearId)['summary']['assigned'] === 0, 'Another class sees none of this homework');

    expectCode(fn () => $service->sheet(999999), HomeworkService::ERR_NOT_FOUND, 'An unknown homework is reported as missing');
    expectCode(fn () => $service->publish(999999), HomeworkService::ERR_NOT_FOUND, 'Publishing an unknown homework is refused');

    // --- lists and audit --------------------------------------------------
    $list = $service->listForYear($yearId, $classId);
    check(count($list) === 3, 'The class list returns every homework record, drafts included');
    check((int) $list[0]['expected_count'] === 3, 'The list counts the real enrolled roster');

    $filtered = $service->listForYear($yearId, $classId, null, 'closed');
    check(count($filtered) === 1 && (int) $filtered[0]['id'] === $homeworkId, 'The status filter is applied in the query');

    $audit = static fn (string $action): int => (int) $db->query(
        "SELECT COUNT(*) FROM activity_logs WHERE action = '{$action}' AND entity_id = {$homeworkId}"
    )->fetchColumn();
    check($audit('homework.create') === 1, 'Creating a homework writes one audit entry');
    check($audit('homework.publish') === 1, 'Publishing writes one audit entry');
    check($audit('homework.close') === 1, 'Closing writes one audit entry');
    check($audit('homework.review') >= 1, 'Recording a review writes an audit entry');

    $auditDetail = json_decode((string) $db->query(
        "SELECT metadata FROM activity_logs WHERE action = 'homework.review' AND entity_id = {$homeworkId} ORDER BY id DESC LIMIT 1"
    )->fetchColumn(), true);
    check(isset($auditDetail['changes'][0]['student_id']), 'The review audit entry names the student changed');

    // --- evidence files ---------------------------------------------------
    // The work itself, kept with the homework it was set for. Upload metadata
    // is what UploadService returns, so these tests pass the same shape.
    check($draftSheet['attachments'] === [], 'A new homework has no evidence files');

    $fileMeta = static fn (string $bytes, string $name, string $mime): array => [
        'original_name' => $name,
        'stored_name' => 'qa/homework/' . bin2hex(random_bytes(6)) . '.pdf',
        'mime_type' => $mime,
        'size_bytes' => strlen($bytes),
        'checksum_sha256' => hash('sha256', $bytes),
    ];

    $worksheet = $fileMeta('%PDF-1.4 qa worksheet', 'worksheet.pdf', 'application/pdf');
    check($service->attach($homeworkId, $worksheet, $students[0], 'Page 2 was missing', null) === true, 'A file is attached to a homework for one student');

    $attachments = $service->sheet($homeworkId)['attachments'];
    check(count($attachments) === 1, 'The homework sheet lists the attached file');
    check((int) $attachments[0]['student_id'] === $students[0], 'The attachment remembers which student handed it in');
    check((string) $attachments[0]['note'] === 'Page 2 was missing', 'The attachment keeps its note');

    check(
        $service->attach($homeworkId, $worksheet, $students[0], null, null) === false,
        'Uploading identical bytes again is a no-op, not a second copy'
    );
    check(count($service->sheet($homeworkId)['attachments']) === 1, 'The duplicate upload left exactly one row');

    $unmatched = $fileMeta('%PDF-1.4 front desk pile', 'pile.pdf', 'application/pdf');
    check($service->attach($homeworkId, $unmatched, null, null, null) === true, 'A file can be filed before it is matched to a student');
    $withUnmatched = $service->sheet($homeworkId)['attachments'];
    check(count($withUnmatched) === 2, 'The unmatched file appears alongside the matched one');
    $unmatchedRow = array_values(array_filter($withUnmatched, static fn (array $a): bool => $a['student_id'] === null));
    check($unmatchedRow !== [], 'The unmatched file is listed without inventing a student');

    expectCode(
        fn () => $service->attach($homeworkId, $fileMeta('x', 'other.pdf', 'application/pdf'), $outsiderId, null, null),
        HomeworkService::ERR_STUDENT,
        'A file cannot be filed against a student outside the class'
    );
    check(count($service->sheet($homeworkId)['attachments']) === 2, 'The refused upload stored nothing');
    check(
        (int) $db->query("SELECT COUNT(*) FROM homework_attachments WHERE assignment_id = {$homeworkId}")->fetchColumn() === 2,
        'The attachment table holds exactly the two accepted files'
    );

    $attachmentId = (int) $attachments[0]['id'];
    check($service->findAttachment($attachmentId) !== null, 'A stored attachment can be found by id');
    check($service->findAttachment(999999) === null, 'An unknown attachment id returns nothing');

    $service->removeAttachment($attachmentId, null);
    check($service->findAttachment($attachmentId) === null, 'Removing evidence deletes its row');
    check(count($service->sheet($homeworkId)['attachments']) === 1, 'The other file survives the removal');
    $service->removeAttachment(999999, null);
    check(true, 'Removing an attachment that no longer exists is harmless');

    check(
        (int) $db->query("SELECT COUNT(*) FROM activity_logs WHERE action = 'homework.attachment' AND entity_id = {$homeworkId}")->fetchColumn() >= 1,
        'Attaching evidence is written to the audit log'
    );

    // Deletion of the homework takes its recorded review with it, never the
    // students themselves.
    $db->exec("DELETE FROM homework_assignments WHERE id = {$homeworkId}");
    check((int) $db->query("SELECT COUNT(*) FROM homework_submissions WHERE assignment_id = {$homeworkId}")->fetchColumn() === 0, 'Deleting a homework removes its review rows');
    check((int) $db->query("SELECT COUNT(*) FROM homework_attachments WHERE assignment_id = {$homeworkId}")->fetchColumn() === 0, 'Deleting a homework removes its evidence rows');
    check((int) $db->query("SELECT COUNT(*) FROM students WHERE id = {$students[0]}")->fetchColumn() === 1, 'Deleting a homework keeps the student record');
    // --- workload ---------------------------------------------------------
    $dueDay = date('Y-m-d', strtotime('-2 days'));
    $assignedOn = date('Y-m-d', strtotime('-6 days'));
    for ($i = 1; $i <= 5; $i++) {
        $workloadId = $service->create($yearId, array_merge($valid, [
            'title' => 'QA Workload ' . $i,
            'homework_type' => 'practice',
            'assigned_on' => $assignedOn,
            'due_on' => $dueDay,
        ]), null);
        $service->publish($workloadId);
    }
    $service->create($yearId, array_merge($valid, [
        'title' => 'QA Workload Draft',
        'assigned_on' => $assignedOn,
        'due_on' => date('Y-m-d', strtotime('-1 day')),
    ]), null);

    $workload = $service->workload($yearId);
    $classRow = null;
    foreach ($workload as $candidate) {
        if ((int) $candidate['class_id'] === $classId) {
            $classRow = $candidate;
            break;
        }
    }
    check($classRow !== null, 'The workload analysis covers the class');

    $windowFrom = date('Y-m-d', strtotime('-6 weeks'));
    $expectedTotal = (int) $db->query(
        "SELECT COUNT(*) FROM homework_assignments
         WHERE class_id = {$classId} AND academic_year_id = {$yearId} AND status <> 'draft'
           AND due_on BETWEEN '{$windowFrom}' AND '" . date('Y-m-d') . "'"
    )->fetchColumn();
    check($classRow !== null && (int) $classRow['total'] === $expectedTotal, 'The workload counts exactly the published homework in the window');
    check($classRow !== null && in_array('collision', $classRow['flags'], true), 'Five pieces due on one day is a collision');
    check($classRow !== null && $classRow['worst_day'] === $dueDay, 'The collision names the heaviest day');
    check($classRow !== null && (int) $classRow['worst_day_count'] === 5, 'The collision reports how many pieces fall on that day');
    check($classRow !== null && in_array('heavy_week', $classRow['flags'], true), 'Five pieces in one week is a heavy week');
    check($classRow !== null && $classRow['per_week'] > 0, 'The analysis reports a per-week rate');
    check($classRow !== null && $classRow['needs_attention'] === true, 'A class over both thresholds needs attention');

    $concerns = $service->workloadConcerns($yearId);
    check(array_filter($concerns, static fn (array $c): bool => (int) $c['class_id'] === $classId) !== [], 'The class appears in the workload attention list');
    check(array_filter($concerns, static fn (array $c): bool => (int) $c['class_id'] === $otherClassId) === [], 'A class with no homework is not flagged');

} catch (Throwable $e) {
    $failed++;
    $failures[] = 'Unexpected: ' . $e->getMessage();
    fwrite(STDOUT, "  FAIL  Unexpected: {$e->getMessage()}\n");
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
fwrite(STDOUT, "PASS: homework validation, lifecycle, review totals and atomicity\n");
