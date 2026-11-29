<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-E.2 -- the disciplinary incident is a lifecycle, not a row.
 *
 * Proves against the real database, inside a transaction that is rolled back:
 *  - a new report starts at `reported` with its first history row;
 *  - only the next legal stage is accepted; skipping ahead is refused;
 *  - every stage needs a written note, and the note lands in history;
 *  - the final stage is terminal;
 *  - a mistake is voided (reported -> voided) with a reason, never deleted;
 *  - the history is append-only and ordered.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Middleware\AcademicYearContext;
use App\Services\WelfareService;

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

function expected(string $code, callable $fn, string $label): void
{
    try {
        $fn();
        check(false, $label, 'no exception');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $code, $label, $e->getMessage());
    }
}

fwrite(STDOUT, "Incident lifecycle (REQ-E.2)\n");
fwrite(STDOUT, str_repeat('=', 60) . "\n");

$pdo->beginTransaction();
try {
    $year = $pdo->query('SELECT id, is_closed FROM academic_years WHERE is_active = 1 LIMIT 1')->fetch();
    check($year !== false, 'An active academic year exists');
    AcademicYearContext::set([
        'id' => (int) $year['id'],
        'is_closed' => (bool) $year['is_closed'],
    ]);

    $studentId = (int) $pdo->query("SELECT id FROM students WHERE status = 'active' ORDER BY id LIMIT 1")->fetchColumn();
    if ($studentId <= 0) {
        $pdo->exec("INSERT INTO students (student_code, full_name, status) VALUES ('INC-LIFE', 'Incident Lifecycle Student', 'active')");
        $studentId = (int) $pdo->lastInsertId();
    }
    check($studentId > 0, 'An active student exists');

    $actorId = $pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
    $actorId = $actorId === false ? null : (int) $actorId;

    $service = new WelfareService();
    $id = $service->logDisciplinary(
        $studentId, date('Y-m-d'), 'infraction', 'medium',
        'Lifecycle probe', 'A probe incident for the lifecycle test.', null, $actorId
    );
    check($id > 0, 'A new incident is created');

    $record = $service->findDisciplinary($id);
    check($record !== null && $record['status'] === 'reported', 'A new incident starts at the reported stage');
    $history = $service->incidentHistory($id);
    check(count($history) === 1, 'The report itself is the first history row');
    check((string) $history[0]['to_status'] === 'reported', 'The first row records the reported stage');
    check(trim((string) $history[0]['note']) !== '', 'The first row carries a written note');

    // Skipping a stage is refused.
    expected('illegal_transition', fn () => $service->transitionDisciplinary($id, 'resolved', 'skip', $actorId),
        'Skipping from reported to resolved is refused');
    expected('illegal_transition', fn () => $service->transitionDisciplinary($id, 'bogus', 'x', $actorId),
        'An unknown stage is refused');
    check(count($service->incidentHistory($id)) === 1, 'Refused moves write no history');

    // Every move needs a note.
    expected('note_required', fn () => $service->transitionDisciplinary($id, 'assessed', "   \n ", $actorId),
        'A blank note is refused');

    $service->transitionDisciplinary($id, 'assessed', 'Safeguarding review completed; no immediate risk.', $actorId);
    $record = $service->findDisciplinary($id);
    check($record['status'] === 'assessed', 'The incident moves to assessed');
    check(!empty($record['assessed_at']), 'The assessment is timestamped');
    check($record['assessment_note'] === 'Safeguarding review completed; no immediate risk.',
        'The assessment note is stored on the record');

    $service->transitionDisciplinary($id, 'responded', 'Guardian contacted; support plan opened.', $actorId);
    check($service->findDisciplinary($id)['status'] === 'responded', 'The incident moves to responded');

    $service->transitionDisciplinary($id, 'resolved', 'Support plan completed and behaviour settled.', $actorId);
    check($service->findDisciplinary($id)['status'] === 'resolved', 'The incident moves to resolved');

    $service->transitionDisciplinary($id, 'reviewed', 'Reviewed after two weeks: no recurrence.', $actorId);
    $final = $service->findDisciplinary($id);
    check($final['status'] === 'reviewed', 'The incident reaches reviewed');
    check(!empty($final['reviewed_at']) && $final['review_outcome'] !== null, 'The review is stamped and written');

    expected('illegal_transition', fn () => $service->transitionDisciplinary($id, 'responded', 'again', $actorId),
        'The final stage is terminal');
    check($service->findDisciplinary($id)['status'] === 'reviewed', 'A refused terminal move changes nothing');

    $history = $service->incidentHistory($id);
    check(count($history) === 5, 'The full walk leaves exactly five history rows');
    check(
        array_map(static fn (array $row): string => (string) $row['to_status'], $history)
            === ['reported', 'assessed', 'responded', 'resolved', 'reviewed'],
        'History is ordered reported -> assessed -> responded -> resolved -> reviewed'
    );
    $notes = array_map(static fn (array $row): string => (string) $row['note'], $history);
    check(in_array('Guardian contacted; support plan opened.', $notes, true), 'Each note is retained verbatim');

    // A mistake is voided, not erased.
    $voidId = $service->logDisciplinary(
        $studentId, date('Y-m-d'), 'infraction', 'low',
        'Wrong student', 'Logged against the wrong learner.', null, $actorId
    );
    $service->transitionDisciplinary($voidId, 'voided', 'Wrong learner selected; corrected entry follows.', $actorId);
    $voided = $service->findDisciplinary($voidId);
    check($voided['status'] === 'voided', 'A mistake is voided');
    check($voided['void_reason'] === 'Wrong learner selected; corrected entry follows.', 'The void reason is recorded');
    check((int) $pdo->query('SELECT COUNT(*) FROM disciplinary_records WHERE id = ' . $voidId)->fetchColumn() === 1,
        'Voiding keeps the row instead of deleting it');
    check(count($service->incidentHistory($voidId)) === 2, 'Voiding appends a history row');
    expected('illegal_transition', fn () => $service->transitionDisciplinary($voidId, 'assessed', 'reopen', $actorId),
        'A voided incident cannot move forward again');

    expected('use_void', fn () => $service->deleteDisciplinary($voidId),
        'The legacy hard-delete path is closed');
} catch (Throwable $e) {
    check(false, 'Incident lifecycle ran to completion', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "Incident lifecycle: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
