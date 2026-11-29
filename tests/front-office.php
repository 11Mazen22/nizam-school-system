<?php

declare(strict_types=1);

/**
 * Front office: intake, SLA clock, legal transitions and the visitor log.
 *
 * The test drives FrontOfficeService directly (the same object the controller
 * uses), inside a transaction that is always rolled back, so the rules are
 * proven against the real schema without leaving rows behind.
 *
 * What it deliberately tries to break:
 *  - a complaint cannot be "answered" without ever being assigned;
 *  - an answer shorter than five characters is refused and the state is kept;
 *  - closing before resolving is refused;
 *  - the SLA deadline is derived from the priority at assignment and survives
 *    an unrelated status change untouched;
 *  - a visitor can leave exactly once.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\FrontOfficeRepository;
use App\Services\FrontOfficeService;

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
$service = new FrontOfficeService();
$repo = new FrontOfficeRepository();
$actorId = (int) ($db->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
$studentCode = (string) ($db->query(
    "SELECT student_code FROM students WHERE status = 'active' ORDER BY id LIMIT 1"
)->fetchColumn() ?: '');

$db->beginTransaction();
try {
    check($actorId > 0, 'A staff account exists to record the request');

    fwrite(STDOUT, "\nIntake\n");
    refuses(
        fn () => $service->submit(['subject' => 'ab', 'requester_name' => 'QA Parent'], $actorId),
        'invalid_subject',
        'A subject shorter than three characters is refused'
    );
    refuses(
        fn () => $service->submit(['subject' => 'Broken window', 'requester_name' => 'QA Parent', 'channel' => 'carrier-pigeon'], $actorId),
        'invalid_channel',
        'An unknown channel is refused'
    );
    refuses(
        fn () => $service->submit(['subject' => 'Broken window', 'requester_name' => 'QA Parent', 'student_code' => 'NO-SUCH-STUDENT'], $actorId),
        'unknown_student',
        'A student number that matches no active student is refused'
    );

    $created = $service->submit([
        'subject' => 'Broken window in classroom 4B',
        'requester_name' => 'QA Parent',
        'requester_phone' => '0500000000',
        'channel' => 'counter',
        'category' => 'facilities',
        'priority' => 'normal',
        'body' => 'The window does not close since Monday.',
    ], $actorId);
    $record = $repo->findRequest($created['id']);
    check($record !== null, 'The request is stored');
    check((bool) preg_match('/^FO-\d{4}-\d{5}$/', (string) $record['reference']), 'The reference follows FO-YYYY-NNNNN [' . $record['reference'] . ']');
    check($record['status'] === 'new', 'A new request starts in `new`');
    check($record['due_at'] === null, 'No SLA clock has started before assignment');
    check($record['created_by'] === $actorId, 'The recording user is kept');
    $trail = $repo->events((int) $record['id']);
    check(count($trail) === 1 && $trail[0]['event'] === 'submitted', 'The intake writes one `submitted` trail entry');

    if ($studentCode !== '') {
        $linked = $service->submit([
            'subject' => 'Transport request for a learner',
            'requester_name' => 'QA Parent',
            'student_code' => $studentCode,
        ], $actorId);
        $linkedRecord = $repo->findRequest($linked['id']);
        check($linkedRecord['student_id'] !== null && $linkedRecord['student_code'] === $studentCode, 'A valid student number links the request to that learner');
    }

    fwrite(STDOUT, "\nSLA and assignment\n");
    refuses(
        fn () => $service->resolve($repo->findRequest($created['id']), 'Handled on the phone', $actorId),
        'invalid_transition',
        'An unassigned request cannot be answered'
    );
    refuses(
        fn () => $service->assign($repo->findRequest($created['id']), 0, null, $actorId),
        'invalid_assignee',
        'Assignment without an owner is refused'
    );

    $service->assign($repo->findRequest($created['id']), $actorId, 'urgent', $actorId);
    $assigned = $repo->findRequest($created['id']);
    check($assigned['status'] === 'assigned', 'Assignment moves the request to `assigned`');
    check((int) $assigned['assigned_to'] === $actorId, 'The owner is recorded');
    $due = $assigned['due_at'] === null ? 0 : strtotime((string) $assigned['due_at']);
    $expectedDue = time() + FrontOfficeService::SLA_HOURS['urgent'] * 3600;
    check($due !== 0 && abs($due - $expectedDue) < 120, 'The urgent SLA deadline is four hours out');

    $service->start($assigned, $actorId);
    $started = $repo->findRequest($created['id']);
    check($started['status'] === 'in_progress', 'Starting work moves the request to `in_progress`');
    check($started['due_at'] === $assigned['due_at'], 'Starting work does not move the SLA deadline');

    fwrite(STDOUT, "\nResolution and closing\n");
    refuses(
        fn () => $service->resolve($repo->findRequest($created['id']), 'ok', $actorId),
        'resolution_required',
        'An answer shorter than five characters is refused'
    );
    $afterShortNote = $repo->findRequest($created['id']);
    check($afterShortNote['status'] === 'in_progress' && $afterShortNote['resolution_note'] === null, 'A refused answer leaves the request untouched');
    refuses(
        fn () => $service->close($repo->findRequest($created['id']), $actorId),
        'invalid_transition',
        'Closing before resolving is refused'
    );

    $service->resolve($repo->findRequest($created['id']), 'Maintenance replaced the hinge on the same day.', $actorId);
    $resolved = $repo->findRequest($created['id']);
    check($resolved['status'] === 'resolved', 'A reasoned answer moves the request to `resolved`');
    check($resolved['resolved_at'] !== null && (int) $resolved['resolved_by'] === $actorId, 'Resolution keeps its time and author');
    $trail = $repo->events((int) $resolved['id']);
    $last = $trail[count($trail) - 1];
    check($last['event'] === 'resolved' && str_contains((string) $last['note'], 'hinge'), 'The answer is written into the append-only trail');

    $service->close($repo->findRequest($created['id']), $actorId);
    $closed = $repo->findRequest($created['id']);
    check($closed['status'] === 'closed' && $closed['closed_at'] !== null, 'Closing records the final state and time');
    refuses(
        fn () => $service->close($repo->findRequest($created['id']), $actorId),
        'invalid_transition',
        'A closed request cannot be closed twice'
    );
    check(count($repo->events((int) $closed['id'])) === 5, 'The trail holds the five state changes, in order');

    fwrite(STDOUT, "\nOverdue attention\n");
    $overdue = $service->submit([
        'subject' => 'Fee statement never delivered',
        'requester_name' => 'QA Parent',
        'priority' => 'high',
    ], $actorId);
    $service->assign($repo->findRequest($overdue['id']), $actorId, null, $actorId);
    $db->prepare('UPDATE front_office_requests SET due_at = :due WHERE id = :id')
        ->execute(['due' => date('Y-m-d H:i:s', time() - 7200), 'id' => $overdue['id']]);
    $summary = $service->summary();
    check($summary['overdue'] >= 1, 'A request past its deadline is counted as overdue');
    $overdueRows = $repo->overdueRequests(10);
    check(in_array((int) $overdue['id'], array_map('intval', array_column($overdueRows, 'id')), true), 'The overdue list names that request');
    check(in_array((int) $overdue['id'], array_map('intval', array_column($repo->paginateRequests(['overdue' => true])['rows'], 'id')), true), 'The overdue filter returns it');

    $service->resolve($repo->findRequest($overdue['id']), 'Statement reissued and emailed to the guardian.', $actorId);
    $afterResolve = $service->summary();
    check($afterResolve['overdue'] === $summary['overdue'] - 1, 'Answering the request stops the overdue count');

    fwrite(STDOUT, "\nVisitor log\n");
    refuses(
        fn () => $service->checkInVisitor(['full_name' => '', 'purpose' => 'Meeting'], $actorId),
        'invalid_visitor_name',
        'A visitor without a name is refused'
    );
    refuses(
        fn () => $service->checkInVisitor(['full_name' => 'QA Visitor', 'purpose' => ''], $actorId),
        'invalid_purpose',
        'A visit without a purpose is refused'
    );

    $visit = $service->checkInVisitor([
        'full_name' => 'QA Visitor',
        'purpose' => 'Meeting the principal',
        'host_user_id' => $actorId,
        'phone' => '0500000001',
    ], $actorId);
    $visitor = $repo->findVisitor($visit['id']);
    check($visitor !== null && $visitor['status'] === 'on_site', 'Checking in puts the visitor on site');
    check((bool) preg_match('/^V-\d{6}-\d{4}$/', (string) $visitor['badge_no']), 'A badge number is issued [' . $visitor['badge_no'] . ']');
    check($visitor['checked_out_at'] === null, 'No departure time before leaving');

    $service->checkOutVisitor($visit['id'], $actorId);
    $left = $repo->findVisitor($visit['id']);
    check($left['status'] === 'checked_out' && $left['checked_out_at'] !== null, 'Checking out records the departure');
    refuses(
        fn () => $service->checkOutVisitor($visit['id'], $actorId),
        'already_checked_out',
        'A visitor cannot leave twice'
    );

    $db->rollBack();
    fwrite(STDOUT, "\n" . str_repeat('-', 60) . "\n");
    fwrite(STDOUT, "Front office: {$passed} passed, {$failed} failed\n");
    exit($failed === 0 ? 0 : 1);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Front office test aborted: ' . $e->getMessage() . "\n");
    exit(1);
}
