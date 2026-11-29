<?php

declare(strict_types=1);

/**
 * Baccalaureate track change (Decision 150/2026, Articles 6 and 9).
 *
 * Runs inside one transaction that always rolls back. Fixtures are prefixed
 * QA-TC-* so the real school database keeps nothing.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\TrackChangeService;

$passed = 0;
$failed = 0;

function tcCheck(bool $condition, string $label): void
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

fwrite(STDOUT, "Baccalaureate track change\n" . str_repeat('=', 60) . "\n");

$db = Database::connection();
$db->beginTransaction();

try {
    $yearId = (int) $db->query('SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($yearId <= 0) {
        throw new RuntimeException('No academic year available.');
    }

    $grade3 = (int) $db->query('SELECT id FROM grades WHERE sort_order = 3 ORDER BY id LIMIT 1')->fetchColumn();
    if ($grade3 <= 0) {
        $db->exec("INSERT INTO grades (name_ar, name_en, sort_order, is_active) VALUES ('QA ثالث', 'QA Third', 3, 1)");
        $grade3 = (int) $db->lastInsertId();
    }
    $grade2 = (int) $db->query('SELECT id FROM grades WHERE sort_order = 2 ORDER BY id LIMIT 1')->fetchColumn();
    if ($grade2 <= 0) {
        $db->exec("INSERT INTO grades (name_ar, name_en, sort_order, is_active) VALUES ('QA ثاني', 'QA Second', 2, 1)");
        $grade2 = (int) $db->lastInsertId();
    }

    $codes = ['QA-TC-1', 'QA-TC-2', 'QA-TC-3'];
    foreach ($codes as $code) {
        $db->exec("DELETE e FROM student_enrollments e JOIN students s ON s.id = e.student_id WHERE s.student_code = '{$code}'");
        $db->exec("DELETE t FROM student_track_changes t JOIN students s ON s.id = t.student_id WHERE s.student_code = '{$code}'");
        $db->exec("DELETE FROM students WHERE student_code = '{$code}'");
    }
    $classNames = ['QA-TC-MED', 'QA-TC-ENG', 'QA-TC-ARTS', 'QA-TC-BUS', 'QA-TC-G2', 'QA-TC-GEN'];
    $in = "'" . implode("','", $classNames) . "'";
    $db->exec("DELETE FROM classes WHERE name IN ({$in})");

    $makeClass = static function (int $grade, string $name, string $pathway) use ($db, $yearId): int {
        $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, pathway_ar, is_active)
                   VALUES ({$grade}, {$yearId}, '{$name}', '{$pathway}', 1)");
        return (int) $db->lastInsertId();
    };

    $medClass = $makeClass($grade3, 'QA-TC-MED', 'مسار الطب - أحياء');
    $engClass = $makeClass($grade3, 'QA-TC-ENG', 'مسار الهندسة - رياضيات');
    $artsClass = $makeClass($grade3, 'QA-TC-ARTS', 'مسار الآداب - جغرافيا');
    $busClass = $makeClass($grade3, 'QA-TC-BUS', 'مسار الأعمال - اقتصاد');
    $g2Class = $makeClass($grade2, 'QA-TC-G2', 'مسار الطب - أحياء');
    $genClass = $makeClass($grade3, 'QA-TC-GEN', 'ألماني');

    $makeStudent = static function (string $code, string $name) use ($db): int {
        $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
                   VALUES ('{$code}', '{$name}', 'm', '2008-02-02', 'muslim', 'active')");
        return (int) $db->lastInsertId();
    };
    $enroll = static function (int $student, int $class, int $grade) use ($db, $yearId): void {
        $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status, academic_track)
                   VALUES ({$student}, {$yearId}, {$grade}, {$class}, '2026-09-01', 'active', 'BACCALAUREATE')");
    };

    $s1 = $makeStudent('QA-TC-1', 'QA Track One');
    $enroll($s1, $medClass, $grade3);
    $s2 = $makeStudent('QA-TC-2', 'QA Track Blind');
    $enroll($s2, $medClass, $grade3);
    $s3 = $makeStudent('QA-TC-3', 'QA Track Second Year');
    $enroll($s3, $g2Class, $grade2);

    $service = new TrackChangeService();

    $view = $service->view($s1, $yearId);
    tcCheck($view['can_change'] === true, 'A third-year Baccalaureate learner can change track');
    tcCheck(count($view['targets']) === 3, 'The three other pathways are offered');
    $codesOffered = array_column($view['targets'], 'pathway_code');
    tcCheck(!in_array('MED_LIFE_ADV', $codesOffered, true), 'The current pathway is not a target');
    tcCheck(in_array('ENG_CS_ADV', $codesOffered, true), 'Engineering is offered');

    $refused = false;
    try {
        $service->change($s1, $yearId, $engClass, '', 'Register 2026/88', 'Olive branch', '2026-10-01', null);
    } catch (RuntimeException $e) {
        $refused = $e->getMessage() === TrackChangeService::ERR_PREREQ;
    }
    tcCheck($refused, 'A track change without the prerequisite statement is refused');

    $refused = false;
    try {
        $service->change($s1, $yearId, $engClass, 'Maths 2nd year + Advanced Maths + Physics', '', 'Reason here', '2026-10-01', null);
    } catch (RuntimeException $e) {
        $refused = $e->getMessage() === TrackChangeService::ERR_EVIDENCE;
    }
    tcCheck($refused, 'A track change without an evidence reference is refused');

    $refused = false;
    try {
        $service->change($s1, $yearId, $genClass, 'Maths', 'Register 2026/88', 'Reason here', '2026-10-01', null);
    } catch (RuntimeException $e) {
        $refused = $e->getMessage() === TrackChangeService::ERR_TARGET;
    }
    tcCheck($refused, 'A class outside the Baccalaureate pathways is not a target');

    // Article 9: blind learners are limited to Arts/Humanities and Business.
    $service->setInclusion($s2, 'blind', null);
    $blindView = $service->view($s2, $yearId);
    $blindCodes = array_column($blindView['targets'], 'pathway_code');
    sort($blindCodes);
    tcCheck($blindCodes === ['ARTS_HUM_ADV', 'BUSINESS_ADV'], 'A blind learner is offered only Arts and Business');
    $refused = false;
    try {
        $service->change($s2, $yearId, $engClass, 'Maths 2nd + Adv Maths + Physics', 'Register 2026/90', 'Reason here', '2026-10-01', null);
    } catch (RuntimeException $e) {
        $refused = $e->getMessage() === TrackChangeService::ERR_TARGET;
    }
    tcCheck($refused, 'A blind learner cannot be moved to Engineering');
    tcCheck($service->inclusionAllows('blind', 'BUSINESS_ADV') === true, 'Business remains open to a blind learner');
    tcCheck($service->inclusionAllows('other', 'MED_LIFE_ADV') === true, 'Other inclusion categories choose freely');

    $changeId = $service->change(
        $s1,
        $yearId,
        $engClass,
        'Maths 2nd year + Advanced Mathematics + Advanced Physics',
        'Register 2026/88 page 4',
        'Learner chose engineering',
        '2026-10-02',
        null
    );
    tcCheck($changeId > 0, 'A complete track change is recorded');

    $classNow = (int) $db->query("SELECT class_id FROM student_enrollments WHERE student_id = {$s1} AND academic_year_id = {$yearId}")->fetchColumn();
    tcCheck($classNow === $engClass, 'The active enrolment moved to the new class');

    $rows = $service->view($s1, $yearId)['history'];
    tcCheck(count($rows) === 1, 'The change appears in the history');
    tcCheck((string) $rows[0]['from_pathway_code'] === 'MED_LIFE_ADV' && (string) $rows[0]['to_pathway_code'] === 'ENG_CS_ADV', 'The history names both pathways');
    tcCheck((string) $rows[0]['prerequisite_evidence'] === 'Register 2026/88 page 4', 'The evidence reference is stored');

    $afterView = $service->view($s1, $yearId);
    $afterCodes = array_column($afterView['targets'], 'pathway_code');
    tcCheck(!in_array('ENG_CS_ADV', $afterCodes, true), 'The new pathway is no longer offered as a target');
    tcCheck(in_array('MED_LIFE_ADV', $afterCodes, true), 'The old pathway is now a valid target');

    $secondYear = $service->view($s3, $yearId);
    tcCheck($secondYear['blocked_reason'] === TrackChangeService::ERR_GRADE, 'Article 6 does not apply to the second year');

    $grade2Blocked = false;
    try {
        $service->change($s3, $yearId, $medClass, 'Anything here', 'Evidence here', 'Reason here', '2026-10-01', null);
    } catch (RuntimeException $e) {
        $grade2Blocked = $e->getMessage() === TrackChangeService::ERR_GRADE;
    }
    tcCheck($grade2Blocked, 'A second-year track change is refused with a named reason');

    $refusedInclusion = false;
    try {
        $service->setInclusion($s1, 'unknown', null);
    } catch (RuntimeException $e) {
        $refusedInclusion = $e->getMessage() === TrackChangeService::ERR_INCLUSION;
    }
    tcCheck($refusedInclusion, 'An unknown inclusion category is refused');
} catch (Throwable $e) {
    $failed++;
    fwrite(STDOUT, '  FAIL  ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    fwrite(STDOUT, $e->getTraceAsString() . "\n");
} finally {
    $db->rollBack();
}

fwrite(STDOUT, "\n{$passed} passed, {$failed} failed.\n");
if ($failed === 0) {
    fwrite(STDOUT, "PASS: Article 6 track change and Article 9 inclusion rules\n");
}
exit($failed === 0 ? 0 : 1);
