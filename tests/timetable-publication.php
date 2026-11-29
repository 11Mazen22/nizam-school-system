<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-11.3 -- substitutions and a controlled publication state.
 *
 * Real database, rolled-back transaction:
 *  - a year that has never been published says so;
 *  - publishing needs an actor and at least one slot, stamps a version, an
 *    actor and a fingerprint of the exact issued slots;
 *  - editing any slot afterwards makes the publication visibly stale;
 *  - republishing clears the stale flag and increments the version;
 *  - withdrawing needs a written reason and is recorded;
 *  - an already withdrawn publication cannot be withdrawn twice;
 *  - the event log keeps every publish/withdraw.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Services\TimetablePublicationService;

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

function expected(string $code, callable $fn, string $label): void
{
    try {
        $fn();
        check(false, $label, 'no exception');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $code, $label, $e->getMessage());
    }
}

fwrite(STDOUT, "Timetable publication (REQ-11.3)\n");
fwrite(STDOUT, str_repeat('=', 60) . "\n");

$pdo->beginTransaction();
try {
    $yearId = (int) $pdo->query('SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1')->fetchColumn();
    check($yearId > 0, 'An active academic year exists');
    $actorId = (int) $pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
    check($actorId > 0, 'A signed-in officer exists');

    $service = new TimetablePublicationService();
    $initial = $service->state($yearId);
    check($initial['state'] === 'never_published', 'A year with no publication says so');
    check($initial['version'] === 0, 'The starting version is zero');

    // Ensure at least one slot exists in this year for the fingerprint.
    $slotId = (int) $pdo->query(
        'SELECT id FROM timetables WHERE academic_year_id = ' . $yearId . ' ORDER BY id LIMIT 1'
    )->fetchColumn();
    if ($slotId <= 0) {
        $classId = (int) $pdo->query(
            'SELECT id FROM classes WHERE academic_year_id = ' . $yearId . ' ORDER BY id LIMIT 1'
        )->fetchColumn();
        $subjectId = (int) $pdo->query('SELECT id FROM subjects ORDER BY id LIMIT 1')->fetchColumn();
        $teacherId = (int) $pdo->query('SELECT id FROM teachers ORDER BY id LIMIT 1')->fetchColumn();
        $pdo->exec(
            'INSERT INTO timetables (academic_year_id, class_id, day_of_week, period_number, subject_id, teacher_id)
             VALUES (' . $yearId . ', ' . $classId . ', 0, 1, ' . $subjectId . ', ' . $teacherId . ')'
        );
        $slotId = (int) $pdo->lastInsertId();
    }
    check($slotId > 0, 'There is a timetable slot to publish');

    expected('actor_required', fn () => $service->publish($yearId, null, 'no actor'),
        'Publishing without a signed-in actor is refused');

    $fingerprint = $service->fingerprint($yearId);
    check($fingerprint['slots'] > 0, 'The fingerprint counts the issued slots');
    check(strlen($fingerprint['hash']) === 64, 'The fingerprint is a SHA-256 digest');

    $version = $service->publish($yearId, $actorId, 'Start of term issue');
    check($version === 1, 'The first publication is version 1');
    $state = $service->state($yearId);
    check($state['state'] === 'published', 'The timetable now reads as published');
    check($state['slots'] === $fingerprint['slots'], 'The published slot count is the issued count');
    check($state['hash'] === $fingerprint['hash'], 'The published fingerprint is the issued fingerprint');
    check($state['stale'] === false, 'A freshly published timetable is not stale');
    check($state['publisher'] !== null && $state['published_at'] !== null, 'The publisher and time are recorded');

    // A later edit makes the issued version stale. Change the subject so the
    // fingerprint differs without touching a unique key (class/day/period).
    $otherSubject = (int) $pdo->query(
        'SELECT id FROM subjects WHERE id <> (SELECT subject_id FROM timetables WHERE id = ' . $slotId . ')
          ORDER BY id LIMIT 1'
    )->fetchColumn();
    if ($otherSubject > 0) {
        $pdo->exec('UPDATE timetables SET subject_id = ' . $otherSubject . ' WHERE id = ' . $slotId);
    } else {
        $pdo->exec("UPDATE timetables SET day_of_week = (day_of_week + 1) % 7 WHERE id = " . $slotId);
    }
    $stale = $service->state($yearId);
    check($stale['stale'] === true, 'Editing a slot makes the publication stale');
    check($stale['hash'] !== $service->fingerprint($yearId)['hash'], 'The stale state is a real fingerprint difference');

    // Republishing issues a new version and clears the flag.
    $version2 = $service->publish($yearId, $actorId, 'Correction issue');
    check($version2 === 2, 'Republishing increments the version');
    check($service->state($yearId)['stale'] === false, 'Republishing clears the stale flag');

    // Withdrawal needs a reason and is recorded.
    expected('note_required', fn () => $service->withdraw($yearId, $actorId, '   '),
        'Withdrawal without a reason is refused');
    $service->withdraw($yearId, $actorId, 'Superseded by the new staffing plan');
    $withdrawn = $service->state($yearId);
    check($withdrawn['state'] === 'withdrawn', 'The timetable reads as withdrawn');
    check($withdrawn['withdrawer'] !== null && $withdrawn['withdrawn_at'] !== null, 'The withdrawer and time are recorded');
    expected('already_withdrawn', fn () => $service->withdraw($yearId, $actorId, 'again'),
        'A withdrawn publication cannot be withdrawn twice');

    // Publishing again is a new controlled version.
    $version3 = $service->publish($yearId, $actorId, 'Reissued');
    check($version3 === 3, 'Publishing after withdrawal issues the next version');
    check($service->state($yearId)['state'] === 'published', 'The reissued timetable is published again');

    $events = $service->history($yearId);
    $actions = array_map(static fn (array $e): string => (string) $e['action'], $events);
    check(count($events) === 4, 'Every publish/withdraw is in the event log');
    check($actions === ['published', 'withdrawn', 'published', 'published'],
        'The event log is newest first and complete');
} catch (Throwable $e) {
    check(false, 'Timetable publication ran to completion', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "Timetable publication: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
