<?php

declare(strict_types=1);

/**
 * Correspondence dispatch and acknowledgment.
 *
 * The test drives the real service and repository inside a transaction that is
 * always rolled back.
 *
 * What it deliberately tries to break:
 *  - dispatch cannot precede the letter's own date or be future-dated;
 *  - dispatch is a one-time fact;
 *  - acknowledgment cannot be recorded before dispatch;
 *  - acknowledgment cannot precede dispatch or be future-dated;
 *  - both facts are reasoned/documented and name the signed-in officer;
 *  - a dispatched but unacknowledged letter is reported as outstanding.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\ExecutiveCorrespondenceRepository;
use App\Services\ExecutiveCorrespondenceService;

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
$service = new ExecutiveCorrespondenceService();
$repo = new ExecutiveCorrespondenceRepository();
$actorId = (int) ($db->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
$actorName = (string) ($db->query("SELECT full_name FROM users WHERE id = {$actorId}")->fetchColumn() ?: '');

$db->beginTransaction();
try {
    check($actorId > 0, 'An active officer exists to record dispatch and acknowledgment');
    $permissions = array_map(
        static fn (array $row): string => (string) $row['code'],
        $db->query("SELECT code FROM permissions WHERE module = 'executive' ORDER BY code")->fetchAll()
    );
    $_SESSION['user_id'] = $actorId;
    $_SESSION['permissions'] = $permissions;

    $docDate = date('Y-m-d', strtotime('-10 days'));
    $letterId = $service->create([
        'direction' => 'outgoing',
        'subject' => 'QA dispatch and acknowledgment letter',
        'sender' => 'Nizam School',
        'recipient' => 'Directorate of Education',
        'doc_date' => $docDate,
        'confidentiality' => 'normal',
        'body' => 'A letter used to prove dispatch and acknowledgment records.',
    ]);
    $letter = $repo->find($letterId);
    check($letter !== null, 'The letter is stored');
    check((bool) preg_match('/^EXE-C-\d{4}-\d{4}$/', (string) $letter['reference']), 'The reference follows EXE-C-YYYY-NNNN [' . $letter['reference'] . ']');
    check($letter['dispatched_on'] === null, 'A new letter has no dispatch date');
    check($letter['acknowledged_on'] === null, 'A new letter has no acknowledgment date');

    fwrite(STDOUT, "\nDispatch\n");
    refuses(fn () => $service->dispatch($letter, '2026-02-30', null, $actorId), 'invalid_date', 'An impossible dispatch date is refused');
    refuses(fn () => $service->dispatch($letter, date('Y-m-d', strtotime('+1 day')), null, $actorId), 'future_date', 'A future dispatch date is refused');
    refuses(fn () => $service->dispatch($letter, date('Y-m-d', strtotime('-20 days')), null, $actorId), 'date_before_letter', 'A dispatch before the letter date is refused');
    refuses(fn () => $service->dispatch($letter, date('Y-m-d'), str_repeat('x', 501), $actorId), 'validation', 'An over-long dispatch note is refused');
    refuses(fn () => $service->dispatch($letter, date('Y-m-d'), null, null), 'actor_required', 'A dispatch without a named officer is refused');

    $dispatchDate = date('Y-m-d', strtotime('-5 days'));
    $service->dispatch($letter, $dispatchDate, 'Handed to the directorate courier.', $actorId);
    $letter = $repo->find($letterId);
    check((string) $letter['dispatched_on'] === $dispatchDate, 'The dispatch date is recorded');
    check((int) $letter['dispatched_by'] === $actorId, 'The dispatching officer is recorded');
    check($letter['dispatcher_name'] === $actorName, 'The dispatching officer resolves to a name');
    check(str_contains((string) $letter['dispatch_note'], 'courier'), 'The dispatch note is kept');
    refuses(fn () => $service->dispatch($letter, date('Y-m-d'), 'Second dispatch.', $actorId), 'already_dispatched', 'Dispatch cannot be recorded twice');

    fwrite(STDOUT, "\nAcknowledgment\n");
    $secondDate = date('Y-m-d', strtotime('-4 days'));
    refuses(fn () => $service->acknowledge($letter, date('Y-m-d', strtotime('-6 days')), null, null, $actorId), 'date_before_dispatch', 'An acknowledgment before dispatch is refused');
    refuses(fn () => $service->acknowledge($letter, date('Y-m-d', strtotime('+1 day')), null, null, $actorId), 'future_date', 'A future acknowledgment date is refused');
    refuses(fn () => $service->acknowledge($letter, date('Y-m-d'), str_repeat('R', 61), null, $actorId), 'validation', 'An over-long receipt reference is refused');

    $service->acknowledge($letter, $secondDate, 'DIR-2026-771', 'Stamped receipt returned by the directorate.', $actorId);
    $letter = $repo->find($letterId);
    check((string) $letter['acknowledged_on'] === $secondDate, 'The acknowledgment date is recorded');
    check((int) $letter['acknowledged_by'] === $actorId, 'The acknowledging officer is recorded');
    check($letter['acknowledger_name'] === $actorName, 'The acknowledging officer resolves to a name');
    check((string) $letter['acknowledgment_reference'] === 'DIR-2026-771', 'The receipt reference is kept');
    check(str_contains((string) $letter['acknowledgment_note'], 'Stamped'), 'The acknowledgment note is kept');
    refuses(fn () => $service->acknowledge($letter, date('Y-m-d'), null, null, $actorId), 'already_acknowledged', 'Acknowledgment cannot be recorded twice');

    fwrite(STDOUT, "\nOrdering\n");
    $freshId = $service->create([
        'direction' => 'outgoing',
        'subject' => 'QA outstanding acknowledgment letter',
        'sender' => 'Nizam School',
        'recipient' => 'Health Directorate',
        'doc_date' => $docDate,
        'confidentiality' => 'normal',
        'body' => 'Used to prove the outstanding-acknowledgment list.',
    ]);
    $fresh = $repo->find($freshId);
    refuses(fn () => $service->acknowledge($fresh, date('Y-m-d'), null, null, $actorId), 'dispatch_required', 'Acknowledgment is refused before dispatch');

    $awaitingIds = array_map(static fn (array $row): int => (int) $row['id'], $repo->awaitingAcknowledgment(100));
    check(!in_array($freshId, $awaitingIds, true), 'An undispatched letter is not listed as awaiting acknowledgment');
    $service->dispatch($fresh, $dispatchDate, null, $actorId);
    $awaitingIds = array_map(static fn (array $row): int => (int) $row['id'], $repo->awaitingAcknowledgment(100));
    check(in_array($freshId, $awaitingIds, true), 'A dispatched, unacknowledged letter is listed as outstanding');

    $fresh = $repo->find($freshId);
    $service->acknowledge($fresh, $secondDate, null, null, $actorId);
    $awaitingIds = array_map(static fn (array $row): int => (int) $row['id'], $repo->awaitingAcknowledgment(100));
    check(!in_array($freshId, $awaitingIds, true), 'An acknowledged letter leaves the outstanding list');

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
