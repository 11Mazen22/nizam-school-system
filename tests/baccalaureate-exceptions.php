<?php

declare(strict_types=1);

/**
 * Decision 150/2026, Article 10 -- exception cases, approval, second chance
 * and the year-not-counted rule. Everything rolls back.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\BaccalaureateExceptionService;

$passed = 0;
$failed = 0;

function a10(bool $condition, string $label): void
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

fwrite(STDOUT, "Baccalaureate Article 10 exceptions\n" . str_repeat('=', 60) . "\n");

$db = Database::connection();
$db->beginTransaction();

try {
    $yearId = (int) $db->query('SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    $grade3 = (int) $db->query('SELECT id FROM grades WHERE sort_order = 3 ORDER BY id LIMIT 1')->fetchColumn();

    $db->exec("DELETE ar FROM attendance_records ar JOIN students s ON s.id = ar.student_id WHERE s.student_code = 'QA-A10-1'");
    $db->exec("DELETE c FROM baccalaureate_exception_cases c JOIN students s ON s.id = c.student_id WHERE s.student_code = 'QA-A10-1'");
    $db->exec("DELETE e FROM student_enrollments e JOIN students s ON s.id = e.student_id WHERE s.student_code = 'QA-A10-1'");
    $db->exec("DELETE FROM students WHERE student_code = 'QA-A10-1'");
    $db->exec("DELETE FROM classes WHERE name = 'QA-A10-CLASS'");

    $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
               VALUES ('QA-A10-1', 'QA Article Ten', 'f', '2008-04-04', 'muslim', 'active')");
    $studentId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, pathway_ar, is_active)
               VALUES ({$grade3}, {$yearId}, 'QA-A10-CLASS', 'مسار الطب - أحياء', 1)");
    $classId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status, academic_track)
               VALUES ({$studentId}, {$yearId}, {$grade3}, {$classId}, '2026-09-01', 'active', 'BACCALAUREATE')");

    $service = new BaccalaureateExceptionService();

    $refused = false;
    try {
        $service->record($studentId, $yearId, 'unknown_type', '2026-10-01', null, 'REP-1', null, false, null, null);
    } catch (RuntimeException $e) {
        $refused = $e->getMessage() === BaccalaureateExceptionService::ERR_TYPE;
    }
    a10($refused, 'An unknown case type is refused');

    $refused = false;
    try {
        $service->record($studentId, $yearId, 'exceptional_absence', '2026-10-01', null, '   ', null, false, null, null);
    } catch (RuntimeException $e) {
        $refused = $e->getMessage() === BaccalaureateExceptionService::ERR_REPORT;
    }
    a10($refused, 'A case without a medical report reference is refused');

    $refused = false;
    try {
        $service->record($studentId, $yearId, 'exceptional_absence', '2026-10-05', '2026-10-01', 'REP-1', null, false, null, null);
    } catch (RuntimeException $e) {
        $refused = $e->getMessage() === BaccalaureateExceptionService::ERR_DATES;
    }
    a10($refused, 'An end date before the start date is refused');

    $caseId = $service->record($studentId, $yearId, 'exceptional_absence', '2026-10-01', '2026-10-04', 'REP-A10-1', 'Ministry hospital', false, 'Four days', null);
    $summary = $service->summary($studentId, $yearId);
    a10($summary['pending'] === 1 && $summary['approved'] === 0, 'A new case starts pending, with no effect');
    a10($summary['year_not_counted'] === false, 'A pending case does not make the year uncounted');

    $service->approve($caseId, null);
    $summary = $service->summary($studentId, $yearId);
    a10($summary['approved'] === 1 && $summary['pending'] === 0, 'Approval moves the case to approved');

    $refused = false;
    try {
        $service->approve($caseId, null);
    } catch (RuntimeException $e) {
        $refused = $e->getMessage() === BaccalaureateExceptionService::ERR_ALREADY_DECIDED;
    }
    a10($refused, 'An approved case is not silently re-decided');

    $refused = false;
    try {
        $service->reject($caseId, null, 'Late');
    } catch (RuntimeException $e) {
        $refused = $e->getMessage() === BaccalaureateExceptionService::ERR_ALREADY_DECIDED;
    }
    a10($refused, 'An approved case cannot be rejected afterwards');

    $refused = false;
    try {
        $service->useSecondOpportunity($caseId, '2026-11-01', null);
    } catch (RuntimeException $e) {
        $refused = $e->getMessage() === BaccalaureateExceptionService::ERR_SECOND_NOT_GRANTED;
    }
    a10($refused, 'A case without a granted second opportunity cannot use one');

    $secondCase = $service->record($studentId, $yearId, 'exam_illness', '2026-11-02', null, 'REP-A10-2', null, true, null, null);
    $service->approve($secondCase, null);
    $summary = $service->summary($studentId, $yearId);
    a10($summary['second_opportunity_available'] === true, 'An approved grant makes the second opportunity available');
    $service->useSecondOpportunity($secondCase, '2026-11-20', null);
    $summary = $service->summary($studentId, $yearId);
    a10($summary['second_opportunity_available'] === false && $summary['second_opportunity_used'] === true, 'Using it consumes the opportunity');

    $refused = false;
    try {
        $service->useSecondOpportunity($secondCase, '2026-11-21', null);
    } catch (RuntimeException $e) {
        $refused = $e->getMessage() === BaccalaureateExceptionService::ERR_SECOND_USED;
    }
    a10($refused, 'The second opportunity cannot be used twice');

    $yearCase = $service->record($studentId, $yearId, 'year_illness', '2026-12-01', null, 'REP-A10-3', null, false, null, null);
    $service->approve($yearCase, null);
    $summary = $service->summary($studentId, $yearId);
    a10($summary['year_not_counted'] === true, 'An approved year-illness case marks the year as not counted');

    $pendingCase = $service->record($studentId, $yearId, 'sudden_illness_exam', '2026-12-10', null, 'REP-A10-4', null, false, null, null);
    $refused = false;
    try {
        $service->reject($pendingCase, null, '  ');
    } catch (RuntimeException $e) {
        $refused = $e->getMessage() === BaccalaureateExceptionService::ERR_REJECT_REASON;
    }
    a10($refused, 'A rejection needs a reason');
    $service->reject($pendingCase, null, 'Report does not name the learner');
    a10($service->summary($studentId, $yearId)['rejected'] === 1, 'Rejection is recorded and counted');

    // An excused attendance row with no approved case is shown as a gap, not
    // as an authorised absence.
    $db->exec("INSERT INTO attendance_records (academic_year_id, class_id, student_id, record_date, status)
               VALUES ({$yearId}, {$classId}, {$studentId}, '2026-09-15', 'excused')");
    $db->exec("DELETE c FROM baccalaureate_exception_cases c WHERE c.student_id = {$studentId}");
    $summary = $service->summary($studentId, $yearId);
    a10($summary['excused_absences'] === 1, 'The excused absence is counted from attendance');
    a10($summary['unsupported_excused'] === 1, 'With no approved case, the excused absence is flagged as unsupported');

    $service->approve($service->record($studentId, $yearId, 'exceptional_absence', '2026-09-15', null, 'REP-A10-5', null, false, null, null), null);
    $summary = $service->summary($studentId, $yearId);
    a10($summary['unsupported_excused'] === 0, 'An approved case gives the excused absence its basis');

    $logs = (int) $db->query("SELECT COUNT(*) FROM activity_logs WHERE entity_type = 'students' AND entity_id = {$studentId}")->fetchColumn();
    a10($logs >= 3, 'Approvals, rejections and second-opportunity use are audited');
} catch (Throwable $e) {
    $failed++;
    fwrite(STDOUT, '  FAIL  ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    fwrite(STDOUT, $e->getTraceAsString() . "\n");
} finally {
    $db->rollBack();
}

fwrite(STDOUT, "\n{$passed} passed, {$failed} failed.\n");
if ($failed === 0) {
    fwrite(STDOUT, "PASS: Article 10 exceptional absence and second opportunity\n");
}
exit($failed === 0 ? 0 : 1);
