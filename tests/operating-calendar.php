<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-A.3 -- the operating calendar, from one day to the whole year.
 *
 * The school's operating pattern is configuration, not a constant: which
 * weekdays it operates, which processes repeat every week, and what that adds up
 * to across the year. Every figure here is counted from dates that exist, so the
 * test drives a real year window and a real closure rather than trusting a
 * formula.
 *
 * Everything runs inside a transaction that is rolled back.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\OperatingCalendarRepository;
use App\Services\CalendarService;
use App\Services\OperatingCalendarService;

$pdo = Database::connection();
$passed = 0;
$failed = 0;

function check(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        fwrite(STDOUT, "  ok    {$label}\n");

        return;
    }
    $failed++;
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . ")\n");
}

/** @param callable():mixed $work */
function refuses(callable $work, string $expected, string $label): void
{
    try {
        $work();
        check(false, $label . ' (nothing was refused)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $expected, $label . ' [' . $e->getMessage() . ']');
    }
}

fwrite(STDOUT, "Operating calendar (REQ-A.3)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

$service = new OperatingCalendarService();
$repo = new OperatingCalendarRepository();
$actorId = (int) $pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn();
$stamp = bin2hex(random_bytes(4));

$pdo->beginTransaction();
try {
    // A clean, fully controlled year window: 2027-01-01 .. 2027-01-14 (14 days),
    // starting on a Friday so weekday arithmetic is easy to verify by hand.
    $pdo->prepare(
        "INSERT INTO academic_years (label, start_date, end_date, is_active, is_closed, created_at)
         VALUES (:label, '2027-01-01', '2027-01-14', 0, 0, NOW())"
    )->execute(['label' => 'QA-' . $stamp]);
    $yearId = (int) $pdo->lastInsertId();

    // --------------------------------------------------------- default pattern
    $weekdays = $service->weekdays($yearId);
    check(count($weekdays) === 7, 'Seven weekdays are always described');
    check($service->isConfigured($yearId) === false, 'An untouched year reports no configuration');
    $defaultWeek = $service->operatingWeekdays($yearId);
    sort($defaultWeek);
    $expectedDefault = OperatingCalendarService::DEFAULT_OPERATING;
    sort($expectedDefault);
    check($defaultWeek === $expectedDefault,
        'The documented default school week applies when nothing is configured');
    $operatingLabels = array_column(array_filter($weekdays, static fn (array $d): bool => !$d['configured']), 'weekday');
    check(count($operatingLabels) === 7, 'Every default row is marked as not configured');

    // ------------------------------------------------------ save the real week
    refuses(
        static fn () => $service->saveWeekdays($yearId, [], $actorId),
        'no_operating_day',
        'A week with no operating day is refused'
    );
    // Saturday..Thursday, Friday off (ISO 6..4).
    $service->saveWeekdays($yearId, [1 => true, 2 => true, 3 => true, 4 => true, 5 => false, 6 => true, 7 => true], $actorId);
    check($service->isConfigured($yearId) === true, 'Saving the week marks the year as configured');
    check($service->operatingWeekdays($yearId) === [1, 2, 3, 4, 6, 7], 'The saved pattern is what is read back');
    check($repo->configuredWeekdays($yearId)[5] === false, 'Friday is stored as a non-operating day');
    check(count($repo->configuredWeekdays($yearId)) === 7, 'All seven rows are written, not only the changed one');

    // Re-saving is idempotent, not a duplicate row.
    $service->saveWeekdays($yearId, [1 => true, 2 => true, 3 => true, 4 => true, 5 => false, 6 => true, 7 => true], $actorId);
    check(count($repo->configuredWeekdays($yearId)) === 7, 'Re-saving the week does not duplicate rows');

    // --------------------------------------------------------- annual summary
    $summary = $service->summary($yearId);
    check($summary['total_days'] === 14, 'The year window is 14 calendar days');
    // 2027-01-01 is a Friday. In two weeks: Fri 1, Sat 2, Sun 3, Mon 4, Tue 5,
    // Wed 6, Thu 7, Fri 8, Sat 9, Sun 10, Mon 11, Tue 12, Wed 13, Thu 14.
    // Operating = everything but Friday 1 and Friday 8 → 12 days.
    check($summary['operating_days'] === 12, 'Operating days are counted from the configured week', (string) $summary['operating_days']);
    check($summary['teaching_days'] === 12, 'With no closure, teaching days equal operating days');
    check($summary['closure_days'] === 0, 'No closure is counted before one exists');
    check($summary['configured'] === true, 'The summary reports that the year was configured');

    // ------------------------------------------------------------ a closure
    $pdo->prepare(
        "INSERT INTO calendar_events
            (academic_year_id, title_en, title_ar, event_type, starts_on, ends_on, all_day, audience, created_at, updated_at)
         VALUES (:year, 'QA closure', 'QA closure', 'closure', '2027-01-04', '2027-01-05', 1, 'all', NOW(), NOW())"
    )->execute(['year' => $yearId]);

    $summary = $service->summary($yearId);
    check($summary['closure_days'] === 2, 'A two-day closure is counted on the operating days it covers');
    check($summary['teaching_days'] === 10, 'Teaching days drop by the closure', (string) $summary['teaching_days']);
    check($summary['operating_days'] === 12, 'The operating pattern itself is unchanged by a closure');

    // A closure that lands on a non-operating day must not reduce teaching days.
    $pdo->prepare(
        "INSERT INTO calendar_events
            (academic_year_id, title_en, title_ar, event_type, starts_on, ends_on, all_day, audience, created_at, updated_at)
         VALUES (:year, 'QA friday closure', 'QA friday closure', 'closure', '2027-01-08', NULL, 1, 'all', NOW(), NOW())"
    )->execute(['year' => $yearId]);
    $summary = $service->summary($yearId);
    check($summary['closure_days'] === 2, 'A closure on a non-operating day is not counted as lost teaching');
    check($summary['teaching_days'] === 10, 'Teaching days ignore a closure on a day the school is shut anyway');

    // A class-level event is not a whole-school closure.
    $classId = (int) $pdo->query('SELECT id FROM classes ORDER BY id ASC LIMIT 1')->fetchColumn();
    if ($classId > 0) {
        $pdo->prepare(
            "INSERT INTO calendar_events
                (academic_year_id, title_en, title_ar, event_type, starts_on, ends_on, all_day, audience, class_id, created_at, updated_at)
             VALUES (:year, 'QA class trip', 'QA class trip', 'closure', '2027-01-11', NULL, 1, 'students', :class, NOW(), NOW())"
        )->execute(['year' => $yearId, 'class' => $classId]);
        $summary = $service->summary($yearId);
        check($summary['closure_days'] === 2, 'A class-level entry is not a whole-school closure');
    }

    // --------------------------------------------------------------- routines
    refuses(
        static fn () => $service->createRoutine($yearId, '', 'x', 1, 'event', 'all', null, $actorId),
        'title_required',
        'A routine without both titles is refused'
    );
    refuses(
        static fn () => $service->createRoutine($yearId, 'x', 'x', 9, 'event', 'all', null, $actorId),
        'weekday_invalid',
        'A routine on an impossible weekday is refused'
    );
    refuses(
        static fn () => $service->createRoutine($yearId, 'Friday duty', 'Friday duty', 5, 'event', 'all', null, $actorId),
        'weekday_not_operating',
        'A routine on a non-operating weekday is refused'
    );
    refuses(
        static fn () => $service->createRoutine($yearId, 'x', 'x', 1, 'nonsense', 'all', null, $actorId),
        'invalid_type',
        'A routine with an unknown entry type is refused'
    );
    refuses(
        static fn () => $service->createRoutine($yearId, 'x', 'x', 1, 'event', 'nobody', null, $actorId),
        'invalid_audience',
        'A routine with an unknown audience is refused'
    );

    // Sunday (ISO 7) assembly — happens on 3 and 10 January.
    $assemblyId = $service->createRoutine($yearId, 'Morning assembly', 'طابور الصباح', 7, 'event', 'all', null, $actorId);
    check($assemblyId > 0, 'A weekly routine is created');
    check(count($service->routines($yearId)) === 1, 'The routine is listed');
    check($service->summary($yearId)['routines'] === 1, 'The summary counts the active routine');

    $occurrences = $service->occurrences($yearId, '2027-01-01', '2027-01-14');
    check(count($occurrences) === 2, 'The routine expands to each operating Sunday in the window', (string) count($occurrences));
    check(array_column($occurrences, 'date') === ['2027-01-03', '2027-01-10'], 'The dates are the Sundays of the window');
    check($occurrences[0]['title_en'] === 'Morning assembly', 'The occurrence carries the English title');
    check($occurrences[0]['title_ar'] === 'طابور الصباح', 'The occurrence carries the Arabic title');

    // A closure removes the occurrence on that day.
    $pdo->prepare(
        "INSERT INTO calendar_events
            (academic_year_id, title_en, title_ar, event_type, starts_on, ends_on, all_day, audience, created_at, updated_at)
         VALUES (:year, 'QA sunday closure', 'QA sunday closure', 'holiday', '2027-01-10', NULL, 1, 'all', NOW(), NOW())"
    )->execute(['year' => $yearId]);
    $occurrences = $service->occurrences($yearId, '2027-01-01', '2027-01-14');
    check(count($occurrences) === 1 && $occurrences[0]['date'] === '2027-01-03',
        'A routine is skipped on a holiday');

    // The calendar read model offers routines as its own filterable source.
    check(in_array('routine', CalendarService::SOURCES, true), 'The calendar exposes routines as a source');
    $items = (new CalendarService())->between($yearId, '2027-01-01', '2027-01-14', ['routine']);
    check(count($items) === 1 && $items[0]['source'] === 'routine', 'The calendar merges the routines into its read model');
    check($items[0]['href'] === '/calendar/operating', 'A routine entry points at the screen that owns it');
    $counts = (new CalendarService())->countBySource($items);
    check(array_keys($counts) === CalendarService::SOURCES, 'The source counts cover the new source');

    // ------------------------------------------------- deactivate, never delete
    $service->toggleRoutine($assemblyId, false);
    check(count($service->routines($yearId)) === 1, 'A deactivated routine is still listed');
    check(count($service->routines($yearId, true)) === 0, 'A deactivated routine is excluded from the active list');
    check($service->occurrences($yearId, '2027-01-01', '2027-01-14') === [], 'A deactivated routine produces no occurrences');
    check($repo->findRoutine($assemblyId) !== null, 'The routine row is kept, not deleted');
    refuses(
        static fn () => $service->toggleRoutine(999999999, true),
        'routine_not_found',
        'Toggling a missing routine is refused'
    );
    $service->toggleRoutine($assemblyId, true);
    check($service->summary($yearId)['routines'] === 1, 'Reactivating restores the routine to the year');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

// Wiring, not just declarations.
$routes = (string) file_get_contents(dirname(__DIR__) . '/public/index.php');
check(str_contains($routes, "/calendar/operating") && str_contains($routes, "/calendar/routines"), 'The operating calendar has its routes');
$view = (string) file_get_contents(dirname(__DIR__) . '/views/calendar/operating.php');
check(str_contains($view, 'data-operating-figure'), 'The screen renders the annual figures');
check(str_contains($view, '/calendar/operating/weekdays'), 'The screen saves the school week');

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Operating calendar: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
