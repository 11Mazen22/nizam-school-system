<?php

declare(strict_types=1);

/**
 * In-app help and feedback.
 *
 * Runs against the real schema in a transaction that is always rolled back.
 *
 * What it deliberately tries to break:
 *  - submission with an unknown type, a short subject or message, or a page
 *    path that points outside the system;
 *  - a queue decision without help.manage;
 *  - skipping a state (new → closed) or repeating one;
 *  - closing without a written response.
 */

use App\Database;
use App\Repositories\HelpRepository;
use App\Services\HelpService;

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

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
$repo = new HelpRepository();
$service = new HelpService();

$db->beginTransaction();
try {
    $_SESSION['permissions'] = ['help.manage'];

    $codes = $db->query("SELECT code FROM permissions WHERE module = 'help'")->fetchAll();
    check(array_map(static fn (array $r): string => (string) $r['code'], $codes) === ['help.manage'], 'The help.manage permission is registered');
    $grants = (int) $db->query(
        "SELECT COUNT(*) FROM role_permissions rp
         JOIN roles r ON r.id = rp.role_id
         JOIN permissions p ON p.id = rp.permission_id
         WHERE r.code = 'admin' AND p.code = 'help.manage'"
    )->fetchColumn();
    check($grants === 1, 'The school leader role receives help.manage');

    $userId = (int) ($db->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    check($userId > 0, 'A real account exists to submit feedback');

    fwrite(STDOUT, "\nSubmission rules\n");
    $before = (int) $db->query('SELECT COUNT(*) FROM feedback_entries')->fetchColumn();
    refuses(fn () => $service->submit('complaint', 'A valid subject', str_repeat('m', 30), null, $userId), 'invalid_category', 'An unknown feedback type is refused');
    refuses(fn () => $service->submit('bug', 'No', str_repeat('m', 30), null, $userId), 'subject_required', 'A too-short subject is refused');
    refuses(fn () => $service->submit('bug', str_repeat('s', 151), str_repeat('m', 30), null, $userId), 'subject_required', 'An over-long subject is refused');
    refuses(fn () => $service->submit('bug', 'A valid subject', 'Too short', null, $userId), 'message_required', 'A too-short message is refused');
    refuses(fn () => $service->submit('bug', 'A valid subject', str_repeat('m', 2001), null, $userId), 'message_required', 'An over-long message is refused');
    refuses(fn () => $service->submit('bug', 'A valid subject', str_repeat('m', 30), 'finance/invoices', $userId), 'invalid_page', 'A page path without a leading slash is refused');
    refuses(fn () => $service->submit('bug', 'A valid subject', str_repeat('m', 30), 'https://example.com/x', $userId), 'invalid_page', 'An external URL is refused as the page');
    refuses(fn () => $service->submit('bug', 'A valid subject', str_repeat('m', 30), '/' . str_repeat('p', 260), $userId), 'invalid_page', 'An over-long page path is refused');
    refuses(fn () => $service->submit('bug', 'A valid subject', str_repeat('m', 30), null, null), 'actor_required', 'Submitting needs a signed-in person');
    check($before === (int) $db->query('SELECT COUNT(*) FROM feedback_entries')->fetchColumn(), 'No refused submission created a row');

    $id = $service->submit(
        'bug',
        '  Invoice total is wrong after a waiver  ',
        '  The invoice page shows the full amount after an approved waiver was applied yesterday.  ',
        '/finance/invoices/12',
        $userId
    );
    $entry = $repo->find($id);
    check($entry !== null, 'The feedback entry is stored');
    check((string) $entry['status'] === 'new', 'A new entry is in the new state');
    check((int) $entry['submitted_by'] === $userId, 'The submitter is recorded');
    check((string) $entry['subject'] === 'Invoice total is wrong after a waiver', 'The subject is trimmed and stored');
    check((string) $entry['page_path'] === '/finance/invoices/12', 'The page path is kept for context');
    check((string) $entry['category'] === 'bug', 'The category is kept');
    $mine = $repo->mine($userId);
    check($mine !== [] && (int) $mine[0]['id'] === $id, 'The submitter sees their own feedback');
    $queue = $repo->queue();
    check($queue !== [] && (int) $queue[0]['id'] === $id, 'A new entry appears at the top of the queue');

    fwrite(STDOUT, "\nQueue decisions\n");
    $_SESSION['permissions'] = [];
    refuses(fn () => $service->review($entry, null, $userId), 'forbidden', 'Reviewing needs help.manage');
    refuses(fn () => $service->close($entry, 'A written response.', $userId), 'forbidden', 'Closing needs help.manage');
    check((string) $repo->find($id)['status'] === 'new', 'The refused decisions left the entry new');

    $_SESSION['permissions'] = ['help.manage'];
    refuses(fn () => $service->close($entry, 'Closing without review.', $userId), 'invalid_transition', 'New feedback cannot jump straight to closed');
    $service->review($entry, 'Reproduced on the invoice screen.', $userId);
    $reviewed = $repo->find($id);
    check((string) $reviewed['status'] === 'reviewed', 'The entry is reviewed');
    check((int) $reviewed['handled_by'] === $userId, 'The reviewing officer is recorded');
    check($reviewed['handled_at'] !== null, 'The review time is recorded');
    check((string) $reviewed['response_note'] === 'Reproduced on the invoice screen.', 'The review note is kept');
    refuses(fn () => $service->review($reviewed, null, $userId), 'invalid_transition', 'A reviewed entry cannot be reviewed twice');

    refuses(fn () => $service->close($reviewed, '', $userId), 'response_required', 'Closing without a written response is refused');
    refuses(fn () => $service->close($reviewed, 'No', $userId), 'note_required', 'A too-short response is refused');
    check((string) $repo->find($id)['status'] === 'reviewed', 'The refused closures left the entry reviewed');
    $service->close($reviewed, 'The waiver total was corrected; the invoice now shows the net amount.', $userId);
    $closed = $repo->find($id);
    check((string) $closed['status'] === 'closed', 'The entry is closed');
    check((string) $closed['response_note'] === 'The waiver total was corrected; the invoice now shows the net amount.', 'The closing response is kept');
    refuses(fn () => $service->close($closed, 'Close it again with a response.', $userId), 'invalid_transition', 'A closed entry cannot be closed twice');

    fwrite(STDOUT, "\nQueue order and scope\n");
    $second = $service->submit('access', 'Need access to the library index', 'Please grant my account the library view so I can check the catalogue.', '/library', $userId);
    $queue = $repo->queue();
    check((int) $queue[0]['id'] === $second, 'A new entry sorts before closed entries');
    check((string) $queue[0]['status'] === 'new', 'The newest entry is new');
    check($repo->find($second)['submitted_at'] !== null, 'The submission time is recorded');
    check((int) $db->query('SELECT COUNT(*) FROM feedback_entries')->fetchColumn() === $before + 2, 'Exactly the accepted submissions were stored');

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
