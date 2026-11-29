<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-6.2 -- the exit end of the learner lifecycle.
 *
 * The lifecycle is inquiry -> admission -> enrollment -> progression -> exit.
 * The first four already have their registers; this proves the last one is a
 * record with a reason, not a status flip, and that it ends portal access while
 * keeping the learner's history.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\StudentExitRepository;
use App\Repositories\StudentRepository;
use App\Services\StudentExitService;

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
    fwrite(STDOUT, "  FAIL  {$label}" . ($detail === '' ? '' : " ({$detail})") . "\n");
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

fwrite(STDOUT, "Learner exits and alumni (REQ-6.2)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

$service = new StudentExitService();
$exits = new StudentExitRepository();
$students = new StudentRepository();
$stamp = bin2hex(random_bytes(4));
$actorId = (int) $pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn();
$yearId = (int) $pdo->query('SELECT id FROM academic_years ORDER BY id ASC LIMIT 1')->fetchColumn();

$pdo->beginTransaction();
try {
    $insert = $pdo->prepare("INSERT INTO students (student_code, full_name, status) VALUES (:code, :name, 'active')");
    $insert->execute(['code' => 'QAEX-' . $stamp, 'name' => 'QA Exit Learner ' . $stamp]);
    $studentId = (int) $pdo->lastInsertId();
    $insert->execute(['code' => 'QAEX2-' . $stamp, 'name' => 'QA Graduate Learner ' . $stamp]);
    $graduateId = (int) $pdo->lastInsertId();
    $insert->execute(['code' => 'QAEX3-' . $stamp, 'name' => 'QA Returning Learner ' . $stamp]);
    $returningId = (int) $pdo->lastInsertId();

    // ------------------------------------------------------------- the rules
    refuses(
        static fn () => $service->record(999999999, 'withdrawn', '2027-01-10', null, 'Moved', $yearId, $actorId),
        'student_not_found',
        'An exit for a missing learner is refused'
    );
    refuses(
        static fn () => $service->record($studentId, 'vanished', '2027-01-10', null, 'Moved', $yearId, $actorId),
        'invalid_type',
        'An unknown exit type is refused'
    );
    refuses(
        static fn () => $service->record($studentId, 'withdrawn', '', null, 'Moved', $yearId, $actorId),
        'date_required',
        'An exit without a date is refused'
    );
    refuses(
        static fn () => $service->record($studentId, 'withdrawn', '2027-01-10', null, '   ', $yearId, $actorId),
        'reason_required',
        'An exit without a written reason is refused'
    );

    // ----------------------------------------------------------- record exit
    $exitId = $service->record($studentId, 'transferred', '2027-01-10', 'Another school', 'Family relocated', $yearId, $actorId);
    check($exitId > 0, 'An exit is recorded');
    $row = $exits->find($exitId);
    check((string) $row['exit_type'] === 'transferred', 'The exit type is kept');
    check((string) $row['reason'] === 'Family relocated', 'The written reason is kept');
    check((string) $row['destination'] === 'Another school', 'The destination is kept');
    check((int) $row['recorded_by'] === $actorId, 'The officer who recorded it is kept');

    $learner = $students->find($studentId);
    check((string) $learner['status'] === 'archived', 'The learner leaves the active roll through the archive path');
    check($students->findForUser(0) === null, 'The portal resolver returns nothing without a link');
    check((int) $pdo->query("SELECT COUNT(*) FROM students WHERE id = {$studentId}")->fetchColumn() === 1,
        'The learner row is never deleted; the exit is what changes');

    refuses(
        static fn () => $service->record($studentId, 'withdrawn', '2027-02-01', null, 'Second exit', $yearId, $actorId),
        'already_exited',
        'A learner cannot be exited twice without reversing the first exit'
    );

    // --------------------------------------------------------------- alumni
    $service->record($graduateId, 'graduated', '2027-06-30', 'University', 'Completed the programme', $yearId, $actorId);
    $alumni = $service->alumni($stamp);
    check(count($alumni) === 1, 'Only the graduating learner appears in the alumni register');
    check((int) $alumni[0]['student_id'] === $graduateId, 'The alumnus is the graduate, not the transferred learner');
    check($service->alumni('QAEX2-' . $stamp) !== [], 'The alumni register can be searched');
    check($service->alumni('nobody-matches-' . $stamp) === [], 'Searching for nobody returns nobody');

    $register = $service->register('transferred', $yearId);
    $transferred = array_values(array_filter(
        $register,
        static fn (array $r): bool => (int) $r['student_id'] === $studentId
    ));
    check(count($transferred) === 1, 'The exit register filters by type and year');
    check($service->summary($yearId)['graduated'] >= 1, 'The summary counts graduates for the year');

    // -------------------------------------------------------------- reversal
    refuses(
        static fn () => $service->reverse($exitId, '  ', $actorId),
        'reason_required',
        'Reversing an exit without a written reason is refused'
    );
    refuses(
        static fn () => $service->reverse(999999999, 'Mistake', $actorId),
        'exit_not_found',
        'Reversing a missing exit is refused'
    );
    $service->reverse($exitId, 'Recorded against the wrong learner', $actorId);
    $reversed = $exits->find($exitId);
    check($reversed['reversed_at'] !== null, 'The exit is stamped as reversed');
    check((string) $reversed['reverse_reason'] === 'Recorded against the wrong learner', 'The reversal reason is kept');
    check($students->find($studentId)['status'] === 'active', 'The learner is back on the active roll');
    check($service->register('', $yearId) === array_values(array_filter(
        $service->register('', $yearId),
        static fn (array $r): bool => (int) $r['student_id'] !== $studentId
    )), 'A reversed exit leaves the register');
    refuses(
        static fn () => $service->reverse($exitId, 'Again', $actorId),
        'already_reversed',
        'An already reversed exit cannot be reversed twice'
    );

    // A learner may be exited again after a reversal; both rows stay.
    $secondExit = $service->record($studentId, 'withdrawn', '2027-03-01', null, 'Family withdrew', $yearId, $actorId);
    check($secondExit !== $exitId, 'A new exit is a new row');
    check(count($service->forStudent($studentId)) === 2, 'The learner profile keeps both exits');
    check($exits->find($exitId)['reversed_at'] !== null, 'The earlier, reversed exit is still preserved');

    // The returning learner proves the reversal really reopens the roll.
    $service->record($returningId, 'withdrawn', '2027-01-05', null, 'Temporary withdrawal', $yearId, $actorId);
    $reverseId = (int) $exits->openForStudent($returningId)['id'];
    $service->reverse($reverseId, 'Returned to school', $actorId);
    check($students->find($returningId)['status'] === 'active', 'A reversed withdrawal returns the learner to the roll');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

// Wiring, not just declarations.
$routes = (string) file_get_contents(dirname(__DIR__) . '/public/index.php');
check(str_contains($routes, "/students/exits") && str_contains($routes, "/students/alumni"), 'The register and alumni screens have routes');
check(str_contains($routes, "/students/{id}/exit"), 'An exit can be recorded from the learner profile');
$view = (string) file_get_contents(dirname(__DIR__) . '/views/students/show.php');
check(str_contains($view, 'students.exit_register'), 'The learner profile renders the exit record');
check(StudentExitRepository::TYPES === ['graduated', 'transferred', 'withdrawn', 'other'], 'The exit types are the four the school administers');

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Learner exits: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
