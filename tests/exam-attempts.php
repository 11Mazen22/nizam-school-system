<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-5.5 -- examination attempts, retakes and the highest applicable score.
 *
 * Real database, rolled-back transaction:
 *  - the score sheet records the first sitting (base_score);
 *  - a retake appends a numbered attempt and never changes the first sitting;
 *  - a second retake never changes the earlier attempt;
 *  - the reported result follows the configured rule (highest/latest/first);
 *  - changing the rule recomputes from stored evidence;
 *  - an invalid score, an invalid rule and a learner outside the class are
 *    refused;
 *  - correcting the first sitting updates the base and is logged, while the
 *    retakes remain intact.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Middleware\AcademicYearContext;
use App\Repositories\ExamRepository;
use App\Services\ExamRetakeService;
use App\Services\ExamService;
use App\Services\SettingsService;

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

fwrite(STDOUT, "Examination attempts and retakes (REQ-5.5)\n");
fwrite(STDOUT, str_repeat('=', 60) . "\n");

// The selection rule is a pure function and is checked outside the database.
$s = ExamRetakeService::select(70.0, [90.0, 55.0], 'highest');
check($s === 90.0, 'Highest selects the best retake');
check(ExamRetakeService::select(70.0, [90.0, 55.0], 'latest') === 55.0, 'Latest selects the last sitting');
check(ExamRetakeService::select(70.0, [90.0, 55.0], 'first') === 70.0, 'First selects the first sitting');
check(ExamRetakeService::select(null, [90.0, 55.0], 'first') === 90.0, 'With no first sitting, first means the earliest retake');
check(ExamRetakeService::select(null, [], 'highest') === null, 'No sitting and no retake yields no result');

$pdo->beginTransaction();
try {
    $year = $pdo->query('SELECT * FROM academic_years WHERE is_active = 1 LIMIT 1')->fetch();
    check($year !== false, 'An active academic year exists');
    AcademicYearContext::set($year);
    $yearId = (int) $year['id'];

    $repo = new ExamRepository();
    $service = new ExamService($repo);
    $retakes = new ExamRetakeService($repo);

    // Find a class that has an assigned subject and at least one learner.
    $classId = 0;
    $subjectId = 0;
    $studentId = 0;
    foreach ((new App\Repositories\ClassRepository())->allForYear($yearId) as $class) {
        $subjects = $repo->subjectsForClass((int) $class['id'], $yearId);
        $roster = $repo->rosterForClass((int) $class['id'], $yearId);
        if ($subjects !== [] && $roster !== []) {
            $classId = (int) $class['id'];
            $subjectId = (int) $subjects[0]['id'];
            $studentId = (int) $roster[0]['student_id'];
            break;
        }
    }
    check($classId > 0 && $subjectId > 0 && $studentId > 0, 'A class with an assigned subject and a learner exists');
    if ($classId === 0) {
        throw new RuntimeException('no usable class');
    }

    $examId = $service->createExam('Retake Test Exam', 'اختبار الإعادة', 1, 100.0, 100.0);
    check($examId > 0, 'A test exam is created');
    $actorId = (int) $pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();

    // A retake is the second sitting: without the first one, accepting it
    // would make the ledger start at #2 and the `first` rule would report the
    // retake as the first result.
    $emptyExamId = $service->createExam('Retake Test Exam (no sitting)', 'اختبار بلا جلوس', 1, 100.0, 100.0);
    expected('first_sitting_required', fn () => $retakes->record($emptyExamId, $studentId, $subjectId, 50.0, null, $actorId),
        'A retake before any first sitting is refused');

    // First sitting through the ordinary score sheet.
    $service->saveScores($examId, $classId, [
        $studentId => ['subject_id' => $subjectId, 'score' => 70, 'notes' => 'First sitting'],
    ], $actorId);

    $row = $pdo->query(
        "SELECT score, base_score FROM exam_scores
          WHERE exam_id = {$examId} AND student_id = {$studentId} AND subject_id = {$subjectId}"
    )->fetch();
    check($row !== false && (float) $row['score'] === 70.0, 'The score sheet stores the first result');
    check($row !== false && (float) $row['base_score'] === 70.0, 'The first result is recorded as the first sitting');
    check($repo->maxAttemptNumber($examId, $studentId, $subjectId) === 1, 'No retake attempt exists yet');

    // Retake 2, higher.
    $number = $retakes->record($examId, $studentId, $subjectId, 90.0, 'Second sitting', $actorId);
    check($number === 2, 'The first retake is attempt 2');
    $attempts = $retakes->attempts($examId, $studentId, $subjectId);
    check(count($attempts) === 1 && (float) $attempts[0]['score'] === 90.0, 'The retake is stored as its own attempt');
    $row = $pdo->query(
        "SELECT score, base_score FROM exam_scores
          WHERE exam_id = {$examId} AND student_id = {$studentId} AND subject_id = {$subjectId}"
    )->fetch();
    check((float) $row['base_score'] === 70.0, 'The retake does not overwrite the first sitting');
    check((float) $row['score'] === 90.0, 'The reported result follows the default highest rule');

    // Retake 3, lower. The earlier attempts must be untouched.
    $number = $retakes->record($examId, $studentId, $subjectId, 55.0, 'Third sitting', $actorId);
    check($number === 3, 'The second retake is attempt 3');
    $attempts = $retakes->attempts($examId, $studentId, $subjectId);
    check(count($attempts) === 2, 'Both retakes are kept');
    check((float) $attempts[0]['score'] === 90.0 && (float) $attempts[1]['score'] === 55.0,
        'An earlier attempt is never changed by a later one');
    check($retakes->effective($examId, $studentId, $subjectId) === 90.0, 'Highest keeps the best result');

    // The rule is configurable and recomputes from the stored evidence. The
    // change is atomic and leaves one correction row per changed mark.
    $correctedBeforeRule = count($repo->correctionsFor($examId, $studentId));
    $recomputed = $retakes->changeRule('latest', $yearId, $actorId);
    check($retakes->rule() === 'latest', 'The school can choose the latest-sitting rule');
    check($recomputed >= 1, 'The rule change reports the results it recomputed', (string) $recomputed);
    check($retakes->effective($examId, $studentId, $subjectId) === 55.0, 'Latest reports the most recent sitting');
    check((float) $pdo->query("SELECT score FROM exam_scores WHERE exam_id = {$examId} AND student_id = {$studentId} AND subject_id = {$subjectId}")->fetchColumn() === 55.0,
        'The reported result row follows the chosen rule');
    $ruleCorrections = array_values(array_filter(
        $repo->correctionsFor($examId, $studentId),
        static fn (array $row): bool => str_contains((string) $row['reason'], 'Retake rule changed')
    ));
    check(count($ruleCorrections) > $correctedBeforeRule,
        'Changing the rule logs each changed mark, not only an aggregate row');
    check(str_contains((string) $ruleCorrections[0]['reason'], 'latest'),
        'The correction names the rule that produced the new mark');

    $retakes->changeRule('first', $yearId, $actorId);
    check($retakes->effective($examId, $studentId, $subjectId) === 70.0, 'First reports the first sitting even after retakes');

    expected('invalid_rule', fn () => $retakes->changeRule('best_of_five', $yearId, $actorId), 'An unknown rule is refused');

    // Refusals.
    $retakes->changeRule('highest', $yearId, $actorId);
    expected('invalid_score', fn () => $retakes->record($examId, $studentId, $subjectId, 101.0, null, $actorId),
        'A retake above the exam maximum is refused');
    expected('invalid_score', fn () => $retakes->record($examId, $studentId, $subjectId, -1.0, null, $actorId),
        'A negative retake is refused');
    expected('student_not_enrolled', fn () => $retakes->record($examId, 999999, $subjectId, 50.0, null, $actorId),
        'A learner outside the class is refused');
    check($repo->maxAttemptNumber($examId, $studentId, $subjectId) === 3, 'Refused retakes create no attempt row');

    // Correcting the first sitting updates the base and is logged; retakes stay.
    $service->saveScores($examId, $classId, [
        $studentId => ['subject_id' => $subjectId, 'score' => 75, 'notes' => 'Corrected first sitting'],
    ], $actorId, 'Corrected the first sitting mark');
    $row = $pdo->query(
        "SELECT score, base_score FROM exam_scores
          WHERE exam_id = {$examId} AND student_id = {$studentId} AND subject_id = {$subjectId}"
    )->fetch();
    check((float) $row['base_score'] === 75.0, 'Correcting the sheet updates the first sitting');
    check((float) $row['score'] === 90.0, 'The highest retake still wins after a base correction');
    check($repo->maxAttemptNumber($examId, $studentId, $subjectId) === 3, 'A correction is not a new attempt');
    $corrections = $repo->correctionsFor($examId, $studentId);
    check(count($corrections) >= 1 && (float) $corrections[0]['old_score'] === 70.0 && (float) $corrections[0]['new_score'] === 75.0,
        'The correction is recorded with the old and new first-sitting mark');

    // The rule survives as a setting inside this transaction; restore it for
    // the rest of the suite.
    SettingsService::set(ExamRetakeService::SETTING_KEY, 'highest', 'string');
    check((new ExamRetakeService($repo))->rule() === 'highest', 'The default rule can be restored');
} catch (Throwable $e) {
    check(false, 'Examination attempts ran to completion', $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "Examination attempts: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
