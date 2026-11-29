<?php

declare(strict_types=1);

/**
 * Unified school calendar: it reads dates the modules own instead of copying
 * them, and writes only the dates nobody owns. These tests prove both halves:
 * a corrected homework deadline moves in the calendar without a second row,
 * and a calendar entry never leaks into assessments or exam scores.
 *
 * Runs inside one transaction that is always rolled back.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\CalendarService;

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

/** @param list<array<string,mixed>> $items */
function datesFor(array $items, string $source, int $id): array
{
    $dates = [];
    foreach ($items as $item) {
        if ($item['source'] === $source && (int) $item['id'] === $id) {
            $dates[] = $item['date'];
        }
    }

    return $dates;
}

$db = Database::connection();
$db->beginTransaction();

try {
    fwrite(STDOUT, "Unified calendar tests\n" . str_repeat('=', 60) . "\n");

    $yearId = (int) $db->query('SELECT id FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($yearId <= 0) {
        $yearId = (int) $db->query('SELECT id FROM academic_years ORDER BY id LIMIT 1')->fetchColumn();
    }
    if ($yearId <= 0) {
        throw new RuntimeException('No academic year available for the test.');
    }

    $gradeId = (int) $db->query('SELECT id FROM grades ORDER BY sort_order, id LIMIT 1')->fetchColumn();
    if ($gradeId <= 0) {
        $db->exec("INSERT INTO grades (name_ar, name_en, sort_order) VALUES ('صف اختبار', 'QA Grade', 92)");
        $gradeId = (int) $db->lastInsertId();
    }

    $subjectId = (int) $db->query('SELECT id FROM subjects WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($subjectId <= 0) {
        $db->exec("INSERT INTO subjects (code, name_en, name_ar, is_active) VALUES ('QACL', 'QA Subject', 'مادة اختبار', 1)");
        $subjectId = (int) $db->lastInsertId();
    }

    $db->exec("DELETE FROM classes WHERE name = 'QA-CAL-CLASS'");
    $db->exec("INSERT INTO classes (grade_id, academic_year_id, name, is_active) VALUES ({$gradeId}, {$yearId}, 'QA-CAL-CLASS', 1)");
    $classId = (int) $db->lastInsertId();

    $assessmentsBefore = (int) $db->query('SELECT COUNT(*) FROM assessments')->fetchColumn();
    $scoresBefore = (int) $db->query('SELECT COUNT(*) FROM exam_scores')->fetchColumn();

    $service = new CalendarService();

    // ------------------------------------------------------------- windows
    // February 2026 starts on a Sunday, so the grid must open on Saturday
    // 31 January and close on Thursday 26 February: whole school weeks only.
    [$gridStart, $gridEnd] = $service->monthWindow('2026-02');
    check($gridStart === '2026-01-31', 'A month grid starts on the Saturday before the first (got ' . $gridStart . ')');
    check($gridEnd === '2026-03-06', 'A month grid closes on the Friday after the last (got ' . $gridEnd . ')');
    check((new DateTimeImmutable($gridStart))->format('l') === 'Saturday', 'The grid always opens on Saturday');
    check((new DateTimeImmutable($gridEnd))->format('l') === 'Friday', 'The grid always closes on Friday');
    check(((int) (new DateTimeImmutable($gridStart))->diff(new DateTimeImmutable($gridEnd))->days + 1) % 7 === 0, 'The padded grid is a whole number of weeks');

    [$springStart, $springEnd] = $service->monthWindow('2026-06');
    check($springStart <= '2026-06-01' && $springEnd >= '2026-06-30', 'The grid always contains the whole month');

    // ------------------------------------------------- term boundaries (read)
    $db->exec("DELETE FROM academic_terms WHERE academic_year_id = {$yearId} AND name_en = 'QA-TERM-CAL'");
    $db->exec("INSERT INTO academic_terms (academic_year_id, name_en, name_ar, term_number, start_date, end_date, is_active, created_at)
               VALUES ({$yearId}, 'QA-TERM-CAL', 'فصل اختبار', 3, '2026-03-01', '2026-05-31', 0, NOW())");
    $termId = (int) $db->lastInsertId();

    $march = $service->between($yearId, '2026-03-01', '2026-03-31');
    check(datesFor($march, 'term_start', $termId) === ['2026-03-01'], 'A term opens on its own start date, read from academic_terms');
    $may = $service->between($yearId, '2026-05-01', '2026-05-31');
    check(datesFor($may, 'term_end', $termId) === ['2026-05-31'], 'A term closes on its own end date');
    check((int) scalar("SELECT COUNT(*) FROM calendar_events WHERE title_en = 'QA-TERM-CAL'") === 0, 'Reading a term never copies it into calendar_events');

    // ------------------------------------------ assessments (read, no copy)
    $db->exec("INSERT INTO assessments (academic_year_id, class_id, subject_id, assessment_type, title, assessment_date, max_score)
               VALUES ({$yearId}, {$classId}, {$subjectId}, 'weekly', 'QA-CAL-WEEKLY', '2026-03-10', 20)");
    $assessmentId = (int) $db->lastInsertId();

    $march = $service->between($yearId, '2026-03-01', '2026-03-31');
    check(datesFor($march, 'assessment', $assessmentId) === ['2026-03-10'], 'An assessment appears on its own date');
    check((int) scalar("SELECT COUNT(*) FROM calendar_events WHERE title_en = 'QA-CAL-WEEKLY'") === 0, 'An assessment is never copied into calendar_events');

    $assessment = null;
    foreach ($march as $item) {
        if ($item['source'] === 'assessment' && (int) $item['id'] === $assessmentId) {
            $assessment = $item;
        }
    }
    check($assessment !== null && $assessment['href'] === '/assessments/weekly/' . $assessmentId, 'An assessment links to the screen that owns it');
    check($assessment !== null && ($assessment['meta']['class'] ?? null) === 'QA-CAL-CLASS', 'An assessment carries its class for context');

    // Moving the assessment in its own table moves it in the calendar: the
    // calendar holds no copy, so there is exactly one entry on the new date.
    $db->exec("UPDATE assessments SET assessment_date = '2026-03-11' WHERE id = {$assessmentId}");
    $march = $service->between($yearId, '2026-03-01', '2026-03-31');
    check(datesFor($march, 'assessment', $assessmentId) === ['2026-03-11'], 'Correcting an assessment date corrects the calendar on the next read');
    check(count(datesFor($march, 'assessment', $assessmentId)) === 1, 'One assessment yields exactly one calendar entry');

    // ------------------------------------------------ homework (published)
    $db->exec("INSERT INTO homework_assignments (academic_year_id, class_id, subject_id, title, homework_type, assigned_on, due_on, status)
               VALUES ({$yearId}, {$classId}, {$subjectId}, 'QA-CAL-HW', 'written', '2026-03-12', '2026-03-15', 'draft')");
    $homeworkId = (int) $db->lastInsertId();

    $march = $service->between($yearId, '2026-03-01', '2026-03-31');
    check(datesFor($march, 'homework', $homeworkId) === [], 'A draft homework is not the class workload and stays off the calendar');

    $db->exec("UPDATE homework_assignments SET status = 'published' WHERE id = {$homeworkId}");
    $march = $service->between($yearId, '2026-03-01', '2026-03-31');
    check(datesFor($march, 'homework', $homeworkId) === ['2026-03-15'], 'Publishing homework puts it on its due date');

    $db->exec("UPDATE homework_assignments SET due_on = '2026-03-16' WHERE id = {$homeworkId}");
    $march = $service->between($yearId, '2026-03-01', '2026-03-31');
    check(datesFor($march, 'homework', $homeworkId) === ['2026-03-16'], 'A corrected homework deadline moves in the calendar');

    // --------------------------------- project deadlines and milestones
    $db->exec("INSERT INTO projects (academic_year_id, title_en, title_ar, project_type, class_id, grade_id, subject_id, starts_on, due_on, status)
               VALUES ({$yearId}, 'QA-CAL-PROJECT', 'مشروع اختبار', 'group', {$classId}, {$gradeId}, {$subjectId}, '2026-03-01', '2026-04-20', 'active')");
    $projectId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO project_milestones (project_id, sort_order, title_en, title_ar, due_on, status)
               VALUES ({$projectId}, 1, 'QA-CAL-MILESTONE', 'مرحلة اختبار', '2026-04-05', 'pending')");
    $milestoneId = (int) $db->lastInsertId();

    $april = $service->between($yearId, '2026-04-01', '2026-04-30');
    check(datesFor($april, 'deadline', $projectId) === ['2026-04-20'], 'A project deadline comes from projects.due_on');
    check(datesFor($april, 'milestone', $milestoneId) === ['2026-04-05'], 'A milestone comes from project_milestones.due_on');

    // --------------------------------------------------- support reviews
    $db->exec("DELETE FROM students WHERE student_code = 'QA-CAL-STU'");
    $db->exec("INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status)
               VALUES ('QA-CAL-STU', 'QA Calendar Student', 'm', '2012-01-01', 'muslim', 'active')");
    $studentId = (int) $db->lastInsertId();
    $db->exec("INSERT INTO intervention_plans (academic_year_id, student_id, class_id, reason, concern, target, started_on, review_on, status)
               VALUES ({$yearId}, {$studentId}, {$classId}, 'performance', 'QA concern', 'QA target', '2026-03-02', '2026-04-09', 'open')");
    $planId = (int) $db->lastInsertId();

    $april = $service->between($yearId, '2026-04-01', '2026-04-30');
    check(datesFor($april, 'review', $planId) === ['2026-04-09'], 'A support-plan review comes from intervention_plans.review_on');

    // ------------------------------------------- source filter and counts
    $onlyHomework = $service->between($yearId, '2026-03-01', '2026-03-31', ['homework']);
    check($onlyHomework !== [] && array_unique(array_column($onlyHomework, 'source')) === ['homework'], 'Filtering to one source returns only that source');

    $counts = $service->countBySource($service->between($yearId, '2026-03-01', '2026-03-31'));
    check(($counts['assessment'] ?? 0) >= 1, 'Counts report at least the assessment recorded here');
    check(($counts['homework'] ?? 0) === 1, 'Counts report exactly one homework deadline in March');
    check(($counts['term'] ?? 0) === 1, 'A term that opens in the window counts once under terms');
    check(array_keys($counts) === CalendarService::SOURCES, 'Counts cover every source a caller can filter to');

    // ------------------------------------------------------- school entries
    $created = $service->createEvent($yearId, [
        'title_en' => 'QA Founders Day',
        'title_ar' => 'يوم المؤسسين',
        'event_type' => 'event',
        'starts_on' => '2026-03-18',
        'ends_on' => '',
        'audience' => 'all',
        'all_day' => '1',
        'class_id' => (string) $classId,
    ], null);
    check($created > 0, 'A school entry can be added');
    $stored = $service->findEventPublic($created);
    check($stored !== null && $stored['ends_on'] === null, 'A single-day entry stores no end date');
    check((int) scalar("SELECT COUNT(*) FROM calendar_events WHERE id = {$created}") === 1, 'A school entry is stored once');
    check((int) scalar("SELECT COUNT(*) FROM assessments") === $assessmentsBefore + 1, 'Adding a calendar entry writes no assessment');

    $march = $service->between($yearId, '2026-03-01', '2026-03-31');
    check(datesFor($march, 'event', $created) === ['2026-03-18'], 'A school entry appears on its own date');
    check((int) scalar("SELECT COUNT(*) FROM calendar_events WHERE id = {$created}") === 1, 'Reading the entry back does not duplicate it');

    $event = null;
    foreach ($march as $item) {
        if ($item['source'] === 'event' && (int) $item['id'] === $created) {
            $event = $item;
        }
    }
    check($event !== null && $event['meta']['span_days'] === 1, 'A single-day entry reports a one-day span');
    check($event !== null && $event['href'] === '/calendar/' . $created . '/edit', 'A school entry links to its own edit screen');

    // ------------------------------- validation on the school-owned dates
    expectCode(fn () => $service->createEvent($yearId, ['title_en' => '', 'title_ar' => 'x', 'starts_on' => '2026-03-18'], null), CalendarService::ERR_TITLE, 'An entry without an English title is refused');
    expectCode(fn () => $service->createEvent($yearId, ['title_en' => 'x', 'title_ar' => 'عنوان', 'starts_on' => '2026-03-18'], null), CalendarService::ERR_TITLE, 'A one-character title is refused');
    expectCode(fn () => $service->createEvent($yearId, ['title_en' => 'Valid', 'title_ar' => 'صالح', 'event_type' => 'party', 'starts_on' => '2026-03-18'], null), CalendarService::ERR_TYPE, 'An unknown entry type is refused');
    expectCode(fn () => $service->createEvent($yearId, ['title_en' => 'Valid', 'title_ar' => 'صالح', 'audience' => 'aliens', 'starts_on' => '2026-03-18'], null), CalendarService::ERR_AUDIENCE, 'An unknown audience is refused');
    expectCode(fn () => $service->createEvent($yearId, ['title_en' => 'Valid', 'title_ar' => 'صالح', 'starts_on' => '2026-02-30'], null), CalendarService::ERR_DATES, 'A date that does not exist is refused');
    expectCode(fn () => $service->createEvent($yearId, ['title_en' => 'Valid', 'title_ar' => 'صالح', 'starts_on' => '2026-03-18', 'ends_on' => '2026-03-17'], null), CalendarService::ERR_DATES, 'An end before the start is refused');
    expectCode(fn () => $service->createEvent($yearId, ['title_en' => 'Valid', 'title_ar' => 'صالح', 'starts_on' => '2026-03-18', 'class_id' => '999999'], null), CalendarService::ERR_CLASS, 'A class outside the year is refused');
    check((int) scalar("SELECT COUNT(*) FROM calendar_events WHERE academic_year_id = {$yearId} AND title_en = 'Valid'") === 0, 'Refused entries are never partially written');

    // -------------------------------------------------- multi-day entries
    $holiday = $service->createEvent($yearId, [
        'title_en' => 'QA Spring Break',
        'title_ar' => 'عطلة الربيع',
        'event_type' => 'holiday',
        'starts_on' => '2026-02-20',
        'ends_on' => '2026-03-04',
        'audience' => 'all',
    ], null);

    $march = $service->between($yearId, '2026-03-01', '2026-03-31');
    check(datesFor($march, 'event', $holiday) === ['2026-03-01'], 'A holiday that began earlier is pinned to the window start, not dropped');
    $ongoing = null;
    foreach ($march as $item) {
        if ($item['source'] === 'event' && (int) $item['id'] === $holiday) {
            $ongoing = $item;
        }
    }
    check($ongoing !== null && $ongoing['meta']['ongoing'] === true, 'An ongoing entry is flagged as continuing from before the window');
    check($ongoing !== null && $ongoing['meta']['span_days'] === 13, 'A span is counted inclusively, from the stored start date');
    $february = $service->between($yearId, '2026-02-01', '2026-02-28');
    check(datesFor($february, 'event', $holiday) === ['2026-02-20'], 'The same entry still reports its own start date inside its own window');
    check(count(datesFor($february, 'event', $holiday)) === 1, 'A multi-day entry is not repeated once per day');

    // ------------------------------------------------------ corrections
    $service->updateEvent($created, [
        'title_en' => 'QA Founders Day (moved)',
        'title_ar' => 'يوم المؤسسين',
        'event_type' => 'event',
        'starts_on' => '2026-03-19',
        'ends_on' => '',
        'audience' => 'staff',
    ], null);
    $march = $service->between($yearId, '2026-03-01', '2026-03-31');
    check(datesFor($march, 'event', $created) === ['2026-03-19'], 'Correcting the date moves the entry');
    check((string) scalar("SELECT audience FROM calendar_events WHERE id = {$created}") === 'staff', 'Correcting the audience is stored');
    check((int) scalar("SELECT COUNT(*) FROM calendar_events WHERE id = {$created}") === 1, 'An update never duplicates the row');

    expectCode(fn () => $service->updateEvent($created, ['title_en' => 'x', 'title_ar' => 'صالح', 'starts_on' => '2026-03-19'], null), CalendarService::ERR_TITLE, 'An update is validated like a create');
    expectCode(fn () => $service->updateEvent(99999999, ['title_en' => 'Valid', 'title_ar' => 'صالح', 'starts_on' => '2026-03-19'], null), CalendarService::ERR_NOT_FOUND, 'Updating a missing entry is refused');

    // ----------------------------------------------- grouping and ordering
    $april = $service->between($yearId, '2026-04-01', '2026-04-30');
    $byDay = $service->byDay($april);
    $flat = 0;
    foreach ($byDay as $dayItems) {
        $flat += count($dayItems);
    }
    check($flat === count($april), 'Grouping by day keeps every entry exactly once');
    $sorted = array_column($april, 'date');
    $expected = $sorted;
    sort($expected);
    check($sorted === $expected, 'Entries are returned in date order');

    // ------------------------------------------------------------- delete
    $service->deleteEvent($created, null);
    check($service->findEventPublic($created) === null, 'A deleted entry is gone');
    expectCode(fn () => $service->deleteEvent($created, null), CalendarService::ERR_NOT_FOUND, 'Deleting twice is refused');
    $march = $service->between($yearId, '2026-03-01', '2026-03-31');
    check(datesFor($march, 'event', $created) === [], 'A deleted entry leaves the calendar');
    check(datesFor($march, 'assessment', $assessmentId) !== [], 'Deleting a calendar entry does not touch module-owned dates');

    // ------------------------------------------------------- marks isolation
    check((int) scalar('SELECT COUNT(*) FROM assessments') === $assessmentsBefore + 1, 'The calendar wrote no assessment of its own');
    check((int) scalar('SELECT COUNT(*) FROM exam_scores') === $scoresBefore, 'No calendar action writes an exam score');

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
fwrite(STDOUT, "PASS: calendar reads module-owned dates, writes only its own, and never marks\n");
exit(0);
