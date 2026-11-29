<?php

declare(strict_types=1);

/**
 * Teacher collaboration: shared department planning spaces.
 *
 * The test drives the real services inside a transaction that is always
 * rolled back.
 *
 * What it deliberately tries to break:
 *  - a space code is normalised, must be valid and cannot be reused;
 *  - both names are mandatory, in both languages;
 *  - a subject link must point at a real active subject;
 *  - an archived space stays readable but accepts no note and no reply;
 *  - a note needs a real title and body, and a reply needs real text;
 *  - a reply cannot cross into another space;
 *  - pinning is a manager act and is reversible.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\CollaborationRepository;
use App\Services\CollaborationService;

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
$service = new CollaborationService();
$repo = new CollaborationRepository();
$actorId = (int) ($db->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
$subject = $repo->subjects()[0] ?? null;
$subjectId = $subject === null ? null : (int) $subject['id'];

$db->beginTransaction();
try {
    check($actorId > 0, 'An active user exists to author the work');

    fwrite(STDOUT, "\nSpaces\n");
    refuses(fn () => $service->createSpace('X', 'Mathematics', 'الرياضيات', null, null, $actorId), 'invalid_code', 'A one-character code is refused');
    refuses(fn () => $service->createSpace('bad code', 'Mathematics', 'الرياضيات', null, null, $actorId), 'invalid_code', 'A code with a space is refused');
    refuses(fn () => $service->createSpace('QA-MATH', 'Ma', 'ري', null, null, $actorId), 'name_required', 'A name shorter than three characters is refused');
    refuses(fn () => $service->createSpace('QA-MATH', 'Mathematics', 'الرياضيات', 999999, null, $actorId), 'unknown_subject', 'An unknown subject is refused');
    refuses(fn () => $service->createSpace('QA-MATH', 'Mathematics', 'الرياضيات', null, str_repeat('x', 501), $actorId), 'field_too_long', 'An over-long description is refused');

    $created = $service->createSpace('qa-math', 'Mathematics department', 'قسم الرياضيات', $subjectId, 'Schemes of work and moderation.', $actorId);
    $space = $repo->findSpace($created['id']);
    check($space !== null, 'The space is stored');
    check((string) $space['code'] === 'QA-MATH', 'The code is upper-cased [' . $space['code'] . ']');
    check((string) $space['name_en'] === 'Mathematics department', 'The English name is stored');
    check((string) $space['name_ar'] === 'قسم الرياضيات', 'The Arabic name is stored');
    check((int) $space['is_active'] === 1, 'A new space is active');
    check((int) $space['created_by'] === $actorId, 'The creator is recorded');
    refuses(fn () => $service->createSpace('QA-MATH', 'Another space', 'مساحة أخرى', null, null, $actorId), 'duplicate_code', 'A duplicate code is refused');

    fwrite(STDOUT, "\nNotes\n");
    refuses(fn () => $service->addNote($space, 'ok', 'This is a full note body.', $actorId), 'title_required', 'A note title shorter than three characters is refused');
    refuses(fn () => $service->addNote($space, 'QA note', 'no', $actorId), 'body_required', 'A note body shorter than five characters is refused');
    refuses(fn () => $service->addNote($space, 'QA note', str_repeat('x', CollaborationService::MAX_NOTE + 1), $actorId), 'field_too_long', 'An over-long note body is refused');

    $noteId = $service->addNote($space, 'Long-term plan for Grade 7', 'Term one covers fractions and proportional reasoning.', $actorId);
    $notes = $repo->notes((int) $space['id']);
    check(count($notes) === 1, 'The note is stored');
    check((int) $notes[0]['id'] === $noteId, 'The stored note is the one just posted');
    check((string) $notes[0]['author_name'] !== '', 'The note names its author');
    check((int) $notes[0]['reply_count'] === 0, 'A fresh note has no replies');

    fwrite(STDOUT, "\nReplies\n");
    refuses(fn () => $service->addReply($space, $notes[0], 'a', $actorId), 'reply_required', 'A one-character reply is refused');
    refuses(fn () => $service->addReply($space, $notes[0], str_repeat('x', CollaborationService::MAX_REPLY + 1), $actorId), 'field_too_long', 'An over-long reply is refused');

    $service->addReply($space, $notes[0], 'Agreed; I will add the moderation samples.', $actorId);
    $replies = $repo->repliesForSpace((int) $space['id']);
    check(count($replies) === 1, 'The reply is stored');
    check(str_contains((string) $replies[0]['body'], 'moderation'), 'The reply text is kept');
    check((string) $replies[0]['author_name'] !== '', 'The reply names its author');

    $other = $service->createSpace('QA-SCI', 'Science department', 'قسم العلوم', null, null, $actorId);
    $otherSpace = $repo->findSpace($other['id']);
    refuses(
        fn () => $service->addReply($otherSpace, $notes[0], 'Wrong space reply.', $actorId),
        'unknown_note',
        'A reply cannot cross into another space'
    );

    fwrite(STDOUT, "\nPinning\n");
    $service->pin($space, $notes[0], true, $actorId);
    $note = $repo->findNote($noteId);
    check((int) $note['is_pinned'] === 1, 'The note is pinned');
    $notes = $repo->notes((int) $space['id']);
    check((int) $notes[0]['is_pinned'] === 1, 'The pinned note leads the list');
    $service->pin($space, $notes[0], false, $actorId);
    check((int) $repo->findNote($noteId)['is_pinned'] === 0, 'The pin is reversible');

    fwrite(STDOUT, "\nArchiving\n");
    $service->setActive($space, false, $actorId);
    $space = $repo->findSpace($created['id']);
    check((int) $space['is_active'] === 0, 'The space is archived');
    check(count($repo->notes((int) $space['id'])) === 1, 'An archived space still shows its notes');
    refuses(fn () => $service->addNote($space, 'A late note', 'Archived spaces refuse new work.', $actorId), 'space_inactive', 'An archived space accepts no note');
    refuses(fn () => $service->addReply($space, $notes[0], 'A late reply.', $actorId), 'space_inactive', 'An archived space accepts no reply');

    $service->setActive($space, true, $actorId);
    $space = $repo->findSpace($created['id']);
    check((int) $space['is_active'] === 1, 'The space can be reopened');
    $service->addNote($space, 'Reopened note', 'Work resumes this term.', $actorId);
    check(count($repo->notes((int) $space['id'])) === 2, 'A reopened space accepts notes again');

    fwrite(STDOUT, "\nSummary\n");
    $summary = $repo->summary();
    check($summary['spaces'] >= 2, 'The summary counts both spaces');
    check($summary['notes'] >= 2, 'The summary counts the notes');
    check($summary['replies'] >= 1, 'The summary counts the replies');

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
