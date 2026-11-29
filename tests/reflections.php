<?php

declare(strict_types=1);

/**
 * Student reflection records.
 *
 * The test drives the real service inside a transaction that is always rolled
 * back.
 *
 * What it deliberately tries to break:
 *  - a reflection cannot be written for an unknown or archived student;
 *  - a reflection needs a real title and a real body;
 *  - sharing is off unless the learner asks for it;
 *  - the learner is resolved from the account, not from posted input;
 *  - an archived student cannot reach the page;
 *  - staff see only shared reflections.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\ReflectionRepository;
use App\Services\ReflectionService;

$passed = 0;
$failed = 0;

function check(bool $condition, string $label): void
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

function refuses(callable $action, string $expected, string $label): void
{
    try {
        $action();
        check(false, $label . ' (nothing was refused)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === $expected, $label . ' [' . $e->getMessage() . ']');
    }
}

$db = Database::connection();
$service = new ReflectionService();
$repo = new ReflectionRepository();
$studentRole = (int) ($db->query("SELECT id FROM roles WHERE code = 'student' LIMIT 1")->fetchColumn() ?: 0);
$actorId = (int) ($db->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);

$db->beginTransaction();
try {
    check($studentRole > 0, 'The student role exists');
    $code = 'QA-REF-' . bin2hex(random_bytes(4));
    $db->prepare(
        "INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status, created_at)
         VALUES (:code, 'QA Reflection Learner', 'f', '2012-04-01', 'other', 'active', NOW())"
    )->execute(['code' => $code]);
    $studentId = (int) $db->lastInsertId();

    $db->prepare(
        "INSERT INTO users (username, password_hash, full_name, role_id, is_active, created_at)
         VALUES (:username, :hash, 'QA Reflection Learner', :role, 1, NOW())"
    )->execute(['username' => $code, 'hash' => password_hash('QA-pass-1', PASSWORD_DEFAULT), 'role' => $studentRole]);
    $userId = (int) $db->lastInsertId();

    fwrite(STDOUT, "\nIdentity\n");
    $resolved = $service->resolveStudent($userId);
    check($resolved !== null && (int) $resolved['id'] === $studentId, 'The learner is resolved from the account username');
    check($service->resolveStudent($actorId) === null, 'A staff account resolves to no learner');
    check($service->resolveStudent(999999) === null, 'An unknown account resolves to no learner');

    fwrite(STDOUT, "\nWriting\n");
    refuses(fn () => $service->write(999999, 'A title', str_repeat('x', 20), false, $userId), 'unknown_student', 'A reflection for an unknown student is refused');
    refuses(fn () => $service->write($studentId, 'ab', str_repeat('x', 20), false, $userId), 'title_required', 'A title shorter than three characters is refused');
    refuses(fn () => $service->write($studentId, str_repeat('x', 191), str_repeat('y', 20), false, $userId), 'field_too_long', 'An over-long title is refused');
    refuses(fn () => $service->write($studentId, 'A title', 'too short', false, $userId), 'body_required', 'A body shorter than ten characters is refused');
    refuses(fn () => $service->write($studentId, 'A title', str_repeat('y', 20001), false, $userId), 'field_too_long', 'An over-long body is refused');

    $private = $service->write(
        $studentId,
        'The fractions test',
        'I lost marks because I did not check the last step. Next time I will re-read my answer before handing it in.',
        false,
        $userId
    );
    $privateRow = $repo->find($private['id']);
    check($privateRow !== null, 'The reflection is stored');
    check((int) $privateRow['student_id'] === $studentId, 'The reflection belongs to the learner');
    check((int) $privateRow['share_with_tutor'] === 0, 'A reflection is private unless the learner shares it');
    check((int) $privateRow['created_by'] === $userId, 'The author is recorded');

    $sharedCountBefore = $repo->summary()['shared'];
    $shared = $service->write(
        $studentId,
        'Group project',
        'I did the research and my partner built the model. We should split the writing more evenly next time.',
        true,
        $userId
    );
    check((int) $repo->find($shared['id'])['share_with_tutor'] === 1, 'An explicitly shared reflection is marked shared');
    check($repo->summary()['shared'] === $sharedCountBefore + 1, 'The shared count increases by one');

    $mine = $repo->forStudent($studentId);
    check(count($mine) === 2, 'The learner sees both of their reflections');
    check((int) $mine[0]['id'] === $shared['id'], 'The newest reflection is first');

    $sharedRows = $repo->shared();
    $ids = array_map(static fn (array $row): int => (int) $row['id'], $sharedRows);
    check(in_array($shared['id'], $ids, true), 'A shared reflection appears in the staff list');
    check(!in_array($private['id'], $ids, true), 'A private reflection never appears in the staff list');

    $summary = $repo->summary();
    check($summary['total'] >= 2, 'The summary counts every reflection');
    check($summary['students'] >= 1, 'The summary counts distinct learners');

    fwrite(STDOUT, "\nArchived learner\n");
    $db->prepare("UPDATE students SET status = 'archived' WHERE id = :id")->execute(['id' => $studentId]);
    check($service->resolveStudent($userId) === null, 'An archived learner no longer resolves from the account');
    refuses(
        fn () => $service->write($studentId, 'After archive', str_repeat('z', 20), false, $userId),
        'unknown_student',
        'An archived learner cannot write a new reflection'
    );

    check($db->inTransaction(), 'The test still owns its transaction at the end');
} catch (Throwable $e) {
    fwrite(STDERR, "\nFATAL: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    $failed++;
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
