<?php

declare(strict_types=1);

/**
 * Timetable rooms and coverage: a room can hold only one lesson at a time, a
 * room smaller than its class is reported, and the coverage report compares the
 * school's declared weekly load with the cells actually on the grid without
 * changing either.
 *
 * Runs inside one transaction that is always rolled back.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Middleware\AcademicYearContext;
use App\Services\TimetableCoverageService;
use App\Services\TimetableService;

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

function scalar(string $sql): mixed
{
    return Database::connection()->query($sql)->fetchColumn();
}

$db = Database::connection();
$db->beginTransaction();

try {
    fwrite(STDOUT, "Timetable rooms and coverage tests\n" . str_repeat('=', 60) . "\n");

    $year = $db->query('SELECT * FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetch();
    if ($year === false) {
        $year = $db->query('SELECT * FROM academic_years ORDER BY id LIMIT 1')->fetch();
    }
    if ($year === false) {
        throw new RuntimeException('No academic year available for the test.');
    }
    $yearId = (int) $year['id'];
    AcademicYearContext::set(['id' => $yearId, 'is_closed' => (bool) $year['is_closed'], 'label' => $year['label']]);

    $gradeId = (int) $db->query('SELECT id FROM grades ORDER BY sort_order, id LIMIT 1')->fetchColumn();
    if ($gradeId <= 0) {
        $db->exec("INSERT INTO grades (name_ar, name_en, sort_order) VALUES ('صف اختبار', 'QA Grade', 93)");
        $gradeId = (int) $db->lastInsertId();
    }
    $subjectId = (int) $db->query('SELECT id FROM subjects WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($subjectId <= 0) {
        $db->exec("INSERT INTO subjects (code, name_en, name_ar, is_active) VALUES ('QATT', 'QA Subject', 'مادة اختبار', 1)");
        $subjectId = (int) $db->lastInsertId();
    }

    $db->exec("DELETE FROM classes WHERE name = 'QA-TT-A'");
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$gradeId}, {$yearId}, 'QA-TT-A', 1)");
    $classA = (int) $db->lastInsertId();
    $db->exec("DELETE FROM classes WHERE name = 'QA-TT-B'");
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$gradeId}, {$yearId}, 'QA-TT-B', 1)");
    $classB = (int) $db->lastInsertId();

    $db->exec("DELETE FROM teachers WHERE full_name IN ('QA Timetable One', 'QA Timetable Two')");
    $db->exec("INSERT INTO teachers (teacher_code, full_name, status) VALUES ('QA-TT-1', 'QA Timetable One', 'active')");
    $teacherOne = (int) $db->lastInsertId();
    $db->exec("INSERT INTO teachers (teacher_code, full_name, status) VALUES ('QA-TT-2', 'QA Timetable Two', 'active')");
    $teacherTwo = (int) $db->lastInsertId();

    foreach ([[$teacherOne, $classA], [$teacherTwo, $classB]] as [$teacherId, $classId]) {
        $db->exec("INSERT INTO teacher_assignments (teacher_id, subject_id, class_id, academic_year_id, weekly_periods, weekly_periods_source, status)
                   VALUES ({$teacherId}, {$subjectId}, {$classId}, {$yearId}, 2, 'manual', 'active')");
    }

    $coverage = new TimetableCoverageService();
    $timetable = new TimetableService();

    // -------------------------------------------------------------- rooms
    $roomA = $coverage->createRoom([
        'code' => 'qa-r1', 'name_en' => 'QA Room One', 'name_ar' => 'قاعة اختبار ١',
        'capacity' => '20', 'kind' => 'classroom', 'building' => 'QA Building',
    ]);
    check($roomA > 0, 'A room can be added');
    check((string) scalar("SELECT code FROM rooms WHERE id = {$roomA}") === 'QA-R1', 'The room code is stored upper-case');
    check((int) scalar("SELECT capacity FROM rooms WHERE id = {$roomA}") === 20, 'The stated capacity is stored');

    expectCode(fn () => $coverage->createRoom(['code' => 'QA-R1', 'name_en' => 'Dup', 'name_ar' => 'مكرر']), TimetableCoverageService::ERR_DUPLICATE, 'A duplicate room code is refused');
    expectCode(fn () => $coverage->createRoom(['code' => '', 'name_en' => 'X', 'name_ar' => 'س']), TimetableCoverageService::ERR_CODE, 'A room without a code is refused');
    expectCode(fn () => $coverage->createRoom(['code' => 'QA R2', 'name_en' => 'Only English', 'name_ar' => '']), TimetableCoverageService::ERR_NAME, 'A room without an Arabic name is refused');
    expectCode(fn () => $coverage->createRoom(['code' => 'QA-R2', 'name_en' => 'Capacity', 'name_ar' => 'سعة', 'capacity' => '0']), TimetableCoverageService::ERR_CAPACITY, 'A zero capacity is refused');
    expectCode(fn () => $coverage->createRoom(['code' => 'QA-R2', 'name_en' => 'Capacity', 'name_ar' => 'سعة', 'capacity' => 'lots']), TimetableCoverageService::ERR_CAPACITY, 'A non-numeric capacity is refused');
    expectCode(fn () => $coverage->createRoom(['code' => 'QA-R2', 'name_en' => 'Kind', 'name_ar' => 'نوع', 'kind' => 'pool']), TimetableCoverageService::ERR_KIND, 'An unknown room type is refused');

    $roomB = $coverage->createRoom([
        'code' => 'QA-R2', 'name_en' => 'QA Room Two', 'name_ar' => 'قاعة اختبار ٢', 'kind' => 'lab',
    ]);
    check((int) scalar("SELECT capacity FROM rooms WHERE id = {$roomB}") === 0 || scalar("SELECT capacity FROM rooms WHERE id = {$roomB}") === null, 'A room with no stated capacity stores NULL');

    // ---------------------------------------------------- room conflicts
    // Both lessons claim the same day and period; only the room differs.
    $slotA = $timetable->addSlot($classA, 1, 1, $subjectId, $teacherOne, $roomA);
    check($slotA > 0, 'A lesson is scheduled');
    check((int) scalar("SELECT room_id FROM timetables WHERE id = {$slotA}") === $roomA, 'The room is stored on the lesson');

    $slotB = $timetable->addSlot($classB, 1, 1, $subjectId, $teacherTwo);
    check($slotB > 0, 'A second class can be scheduled');

    expectCode(
        fn () => $timetable->assignRoom($slotB, $roomA),
        'room_conflict',
        'A room already booked in the same period is refused'
    );
    check((int) scalar("SELECT room_id FROM timetables WHERE id = {$slotB}") === 0 || scalar("SELECT room_id FROM timetables WHERE id = {$slotB}") === null, 'A refused room assignment leaves the lesson unplaced');

    // The same room in a different period is a different booking.
    $slotC = $timetable->addSlot($classB, 2, 1, $subjectId, $teacherTwo, $roomA);
    check((int) scalar("SELECT room_id FROM timetables WHERE id = {$slotC}") === $roomA, 'A room booked at a different day/period is accepted');

    // Free teacher and free class, but the room is taken: still refused.
    expectCode(
        fn () => $timetable->addSlot($classA, 2, 1, $subjectId, $teacherOne, $roomA),
        'room_conflict',
        'Two lessons cannot hold one room unless one is in another period'
    );

    $timetable->assignRoom($slotA, null);
    check(scalar("SELECT room_id FROM timetables WHERE id = {$slotA}") === null, 'A lesson can be taken out of its room');
    check($coverage->freeRooms($yearId, 1, 1) !== [], 'A freed room is offered again');

    expectCode(fn () => $timetable->assignRoom($slotA, 999999), 'room_invalid', 'An unknown room is refused');

    // ------------------------------------------------- capacity warnings
    // Class A is enrolled above Room A's capacity of 20.
    $db->exec("DELETE FROM students WHERE student_code LIKE 'QA-TT-%'");
    for ($i = 1; $i <= 21; $i++) {
        $code = sprintf('QA-TT-%02d', $i);
        $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
                   VALUES ('{$code}', 'QA Timetable Student {$i}', 'm', '2012-01-01', 'muslim', 'active')");
        $studentId = (int) $db->lastInsertId();
        $db->exec("INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
                   VALUES ({$studentId}, {$yearId}, {$gradeId}, {$classA}, '2026-09-01', 'active')");
    }
    $timetable->assignRoom($slotA, $roomA);

    $report = $coverage->roomReport($yearId);
    $warned = array_values(array_filter(
        $report['capacity'],
        static fn (array $row): bool => (int) $row['room_id'] === $roomA && (int) $row['class_id'] === $classA
    ));
    check($warned !== [], 'A class larger than its room capacity is reported');
    check($warned !== [] && (int) $warned[0]['enrolled'] > (int) $warned[0]['capacity'], 'The warning compares live enrollment with the stated capacity');
    check(count(array_filter($report['capacity'], static fn (array $row): bool => (int) $row['room_id'] === $roomB)) === 0, 'A room with no stated capacity is never reported');
    check($report['unplaced'] >= 1, 'Lessons with no room are counted');

    // ------------------------------------------------------- coverage
    // Class A declares 2 periods and has 1 on the grid: a shortfall.
    $coverageRows = $coverage->coverage($yearId);
    $classARow = null;
    foreach ($coverageRows['rows'] as $row) {
        if ((int) $row['teacher_id'] === $teacherOne && (int) $row['class_id'] === $classA) {
            $classARow = $row;
        }
    }
    check($classARow !== null, 'A declared assignment appears in the coverage report');
    check($classARow !== null && (int) $classARow['expected'] === 2 && (int) $classARow['placed'] === 1, 'Coverage compares declared periods with grid cells');
    check($classARow !== null && $classARow['state'] === 'gap', 'A shortfall is reported as a gap');
    check($coverageRows['gaps'] >= 1, 'The report counts its gaps');

    // Add the second declared lesson: the row becomes complete.
    $timetable->addSlot($classA, 3, 1, $subjectId, $teacherOne);
    $coverageRows = $coverage->coverage($yearId);
    foreach ($coverageRows['rows'] as $row) {
        if ((int) $row['teacher_id'] === $teacherOne && (int) $row['class_id'] === $classA) {
            $classARow = $row;
        }
    }
    check($classARow !== null && $classARow['state'] === 'complete', 'Filling the declared load clears the gap');

    // An extra cell is a surplus: the grid claims work nobody declared.
    $timetable->addSlot($classA, 4, 1, $subjectId, $teacherOne);
    $coverageRows = $coverage->coverage($yearId);
    foreach ($coverageRows['rows'] as $row) {
        if ((int) $row['teacher_id'] === $teacherOne && (int) $row['class_id'] === $classA) {
            $classARow = $row;
        }
    }
    check($classARow !== null && $classARow['state'] === 'surplus', 'More cells than declared is reported as a surplus');

    $teacher = $coverage->coverageForTeacher($yearId, $teacherOne);
    check($teacher['totals']['placed'] === 3, 'A teacher sees their own placed periods');
    check($teacher['rows'] !== [], 'A teacher sees their own coverage rows');

    // Coverage is a report: it never rewrote the declaration or the grid.
    check((int) scalar("SELECT weekly_periods FROM teacher_assignments WHERE teacher_id = {$teacherOne} AND class_id = {$classA}") === 2, 'Reading coverage never changes the declared load');
    check((int) scalar("SELECT COUNT(*) FROM timetables WHERE teacher_id = {$teacherOne}") === 3, 'Reading coverage never adds or removes a lesson');

    // ------------------------------------------------- deactivation
    $coverage->deactivateRoom($roomB);
    check((int) scalar("SELECT is_active FROM rooms WHERE id = {$roomB}") === 0, 'Deactivating a room keeps the row');
    check((int) scalar("SELECT COUNT(*) FROM rooms WHERE id = {$roomB}") === 1, 'A deactivated room is not deleted');
    expectCode(fn () => $timetable->assignRoom($slotB, $roomB), 'room_invalid', 'An inactive room cannot be booked');
    check(count(array_filter($coverage->rooms(true), static fn (array $r): bool => (int) $r['id'] === $roomB)) === 0, 'An inactive room is hidden from the active list');
    check(count(array_filter($coverage->rooms(false), static fn (array $r): bool => (int) $r['id'] === $roomB)) === 1, 'An inactive room still appears in the full list');
    expectCode(fn () => $coverage->deactivateRoom(999999), TimetableCoverageService::ERR_NOT_FOUND, 'Deactivating a missing room is refused');

    $coverage->updateRoom($roomA, [
        'code' => 'QA-R1', 'name_en' => 'QA Room One (renamed)', 'name_ar' => 'قاعة اختبار ١',
        'capacity' => '40', 'kind' => 'classroom',
    ]);
    check((int) scalar("SELECT capacity FROM rooms WHERE id = {$roomA}") === 40, 'A room can be corrected');
    $report = $coverage->roomReport($yearId);
    check(count(array_filter($report['capacity'], static fn (array $row): bool => (int) $row['room_id'] === $roomA)) === 0, 'Enlarging the room clears its capacity warning');
    check((int) scalar("SELECT COUNT(*) FROM timetables WHERE room_id = {$roomB}") === 0, 'Deactivating a room does not silently unplace its lessons');

    $db->rollBack();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, "\nERROR: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    $failed++;
}

fwrite(STDOUT, "\n" . str_repeat('-', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
if ($failed > 0) {
    foreach ($failures as $failure) {
        fwrite(STDOUT, "  - {$failure}\n");
    }
    fwrite(STDOUT, "FAIL\n");
    exit(1);
}
fwrite(STDOUT, "PASS: rooms are exclusive, capacity is checked, coverage compares load with the grid\n");
exit(0);
