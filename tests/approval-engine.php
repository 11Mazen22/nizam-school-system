<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * REQ-15.5 -- one approval workflow, not three.
 *
 * The claim is not "an approvals screen exists". It is that four separate
 * decision queues -- executive decisions, invoice waivers, improvement goals and
 * staff leave -- are presented, gated and decided through one engine, and that
 * every decision lands in one append-only history while the domain that owns the
 * record still takes the transition.
 *
 * Every fixture is created inside a transaction and rolled back.
 */

require dirname(__DIR__) . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\PersonAccountLinkRepository;
use App\Services\ApprovalService;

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

fwrite(STDOUT, "One approval engine (REQ-15.5)\n");
fwrite(STDOUT, str_repeat('=', 70) . "\n");

$actorId = (int) $pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn();
$otherId = (int) $pdo->query(
    'SELECT id FROM users WHERE id <> ' . $actorId . ' ORDER BY id ASC LIMIT 1'
)->fetchColumn();
$yearId = (int) $pdo->query('SELECT id FROM academic_years ORDER BY id ASC LIMIT 1')->fetchColumn();

check($actorId > 0 && $otherId > 0, 'Two distinct accounts exist to separate requester from decider');
check($yearId > 0, 'An academic year exists');

// The engine's own declarations must be real permissions, not invented codes.
$declared = ApprovalService::SOURCES;
$permissions = [];
foreach ($pdo->query('SELECT code FROM permissions') as $row) {
    $permissions[(string) $row['code']] = true;
}
check($declared === ['executive.decision', 'finance.waiver', 'improvement.goal', 'hr.leave'],
    'Four real decision queues are registered');
$service = new ApprovalService();
foreach ($service->definitions() as $source => $definition) {
    check(isset($permissions[$definition['permission']]),
        "The {$source} queue is decided by a real permission ({$definition['permission']})");
    check($definition['actions'] !== [], "The {$source} queue declares its accepted decisions");
    check(in_array('reject', $definition['actions'], true) || in_array('not_achieved', $definition['actions'], true),
        "The {$source} queue can refuse");
}

$stamp = bin2hex(random_bytes(4));
$teacherIds = $pdo->query('SELECT id FROM teachers ORDER BY id ASC LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
$studentId = (int) $pdo->query("SELECT id FROM students WHERE status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn();
check(count($teacherIds) >= 2, 'Two teachers exist for the leave fixtures', (string) count($teacherIds));
check($studentId > 0, 'An active learner exists for the invoice fixture');
$teacherA = (int) $teacherIds[0];
$teacherB = (int) $teacherIds[1];

$_SESSION['user_id'] = $actorId;
$allPermissions = ['executive.decisions.approve', 'finance.approve', 'improvement.review', 'hr.manage', 'executive.manage'];

$pdo->beginTransaction();
try {
    // ---------------------------------------------------------- fixtures
    $pdo->prepare(
        "INSERT INTO executive_decisions (reference, subject, body, status, created_by, created_at, updated_at)
         VALUES (:ref, 'QA decision', 'Fixture body', 'review', :creator, NOW(), NOW())"
    )->execute(['ref' => 'QA-D-' . $stamp, 'creator' => $otherId]);
    $decisionId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        "INSERT INTO student_invoices
            (invoice_number, student_id, academic_year_id, title, total_amount, discount_amount, paid_amount, status, due_date, created_at, updated_at)
         VALUES (:number, :student, :year, 'QA invoice', 1000.00, 0.00, 0.00, 'pending', CURRENT_DATE, NOW(), NOW())"
    )->execute(['number' => 'QA-INV-' . $stamp, 'student' => $studentId, 'year' => $yearId]);
    $invoiceId = (int) $pdo->lastInsertId();

    // A waiver raised by somebody else, and one raised by the decider.
    $pdo->prepare(
        "INSERT INTO finance_waivers (invoice_id, amount, reason, status, requested_by, requested_at)
         VALUES (:invoice, 100.00, 'QA hardship waiver', 'pending', :requester, NOW())"
    )->execute(['invoice' => $invoiceId, 'requester' => $otherId]);
    $waiverId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        "INSERT INTO finance_waivers (invoice_id, amount, reason, status, requested_by, requested_at)
         VALUES (:invoice, 50.00, 'QA own waiver', 'pending', :requester, NOW())"
    )->execute(['invoice' => $invoiceId, 'requester' => $actorId]);
    $ownWaiverId = (int) $pdo->lastInsertId();

    // The decider's own approval limit covers both amounts.
    $pdo->prepare('DELETE FROM finance_approval_limits WHERE user_id = :user')->execute(['user' => $actorId]);
    $pdo->prepare(
        'INSERT INTO finance_approval_limits (user_id, max_amount, set_by, created_at, updated_at)
         VALUES (:user, 999999.00, :setter, NOW(), NOW())'
    )->execute(['user' => $actorId, 'setter' => $actorId]);

    $pdo->prepare(
        "INSERT INTO improvement_plans (reference, title, academic_year_id, owner_id, status, started_on, created_by, created_at, updated_at)
         VALUES (:ref, 'QA plan', :year, :owner, 'active', CURRENT_DATE, :creator, NOW(), NOW())"
    )->execute(['ref' => 'QA-P-' . $stamp, 'year' => $yearId, 'owner' => $otherId, 'creator' => $otherId]);
    $planId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO improvement_goals (plan_id, seq, title, target, due_on, status, created_at, updated_at)
         VALUES (:plan, 1, 'QA goal', 'A measured target', CURRENT_DATE, 'open', NOW(), NOW())"
    )->execute(['plan' => $planId]);
    $goalId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO improvement_actions (goal_id, description, status, created_by, created_at, updated_at)
         VALUES (:goal, 'QA action', 'done', :creator, NOW(), NOW())"
    )->execute(['goal' => $goalId, 'creator' => $otherId]);

    $pdo->prepare(
        "INSERT INTO staff_leaves (teacher_id, academic_year_id, leave_type, start_date, end_date, days_count, reason, status, created_at)
         VALUES (:teacher, :year, 'unpaid', CURRENT_DATE, CURRENT_DATE, 1, 'QA leave', 'pending', NOW())"
    )->execute(['teacher' => $teacherB, 'year' => $yearId]);
    $leaveId = (int) $pdo->lastInsertId();

    // A goal whose work is unfinished is not a decision yet.
    $pdo->prepare(
        "INSERT INTO improvement_goals (plan_id, seq, title, target, status, created_at, updated_at)
         VALUES (:plan, 2, 'QA unfinished goal', 'Target', 'open', NOW(), NOW())"
    )->execute(['plan' => $planId]);
    $unfinishedGoalId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO improvement_actions (goal_id, description, status, created_by, created_at, updated_at)
         VALUES (:goal, 'QA open action', 'in_progress', :creator, NOW(), NOW())"
    )->execute(['goal' => $unfinishedGoalId, 'creator' => $otherId]);

    // ------------------------------------------------- one queue, one shape
    $_SESSION['permissions'] = $allPermissions;
    $groups = $service->pending();
    check(count($groups) === 4, 'A decision-maker sees one inbox with four queues', (string) count($groups));
    check(array_column($groups, 'source') === ApprovalService::SOURCES,
        'The queues render in the registered order');
    $bySource = [];
    foreach ($groups as $group) {
        $bySource[$group['source']] = $group;
    }
    check(in_array($decisionId, array_column($bySource['executive.decision']['items'], 'id'), true),
        'The executive decision appears in the inbox');
    check(in_array($waiverId, array_column($bySource['finance.waiver']['items'], 'id'), true),
        'The invoice waiver appears in the inbox');
    check(in_array($goalId, array_column($bySource['improvement.goal']['items'], 'id'), true),
        'The delivered improvement goal appears in the inbox');
    check(in_array($leaveId, array_column($bySource['hr.leave']['items'], 'id'), true),
        'The staff leave appears in the inbox');
    check(!in_array($unfinishedGoalId, array_column($bySource['improvement.goal']['items'], 'id'), true),
        'A goal whose work is unfinished is not offered as a decision');
    $item = $bySource['finance.waiver']['items'][0];
    foreach (['source', 'id', 'title', 'subtitle', 'meta', 'href'] as $field) {
        check(array_key_exists($field, $item), "Every inbox item carries {$field}");
    }

    // --------------------------------------------- visibility follows the right
    $_SESSION['permissions'] = ['hr.manage'];
    $filtered = $service->pending();
    check(array_column($filtered, 'source') === ['hr.leave'],
        'An inbox never lists a queue the viewer cannot decide');
    refuses(
        static fn () => $service->decide('finance.waiver', $waiverId, 'approve', 'ok', $actorId),
        'forbidden',
        'A viewer without the deciding permission is refused'
    );

    // ------------------------------------------------------ one decision API
    $_SESSION['permissions'] = $allPermissions;
    refuses(
        static fn () => $service->decide('nonsense.queue', 1, 'approve', null, $actorId),
        'unknown_source',
        'An unregistered queue is refused'
    );
    refuses(
        static fn () => $service->decide('finance.waiver', $waiverId, 'maybe', null, $actorId),
        'invalid_action',
        'An action the queue does not accept is refused'
    );
    refuses(
        static fn () => $service->decide('hr.leave', $leaveId, 'reject', 'no', $actorId),
        'note_required',
        'A refusal without a written reason is refused'
    );
    refuses(
        static fn () => $service->decide('finance.waiver', $ownWaiverId, 'approve', 'ok', $actorId),
        'self_decision',
        'Nobody decides a request they raised themselves'
    );

    // A leave raised by the decider's own linked teacher account is self-decision.
    (new PersonAccountLinkRepository())->create($actorId, 'teacher', $teacherA, $otherId, date('Y-m-d H:i:s'));
    $pdo->prepare(
        "INSERT INTO staff_leaves (teacher_id, academic_year_id, leave_type, start_date, end_date, days_count, reason, status, created_at)
         VALUES (:teacher, :year, 'unpaid', CURRENT_DATE, CURRENT_DATE, 1, 'QA own leave', 'pending', NOW())"
    )->execute(['teacher' => $teacherA, 'year' => $yearId]);
    $ownLeaveId = (int) $pdo->lastInsertId();
    refuses(
        static fn () => $service->decide('hr.leave', $ownLeaveId, 'approve', null, $actorId),
        'self_decision',
        'A leave raised by the decider’s linked teacher account is self-decision'
    );

    // ---------------------------------------------------------- real decisions
    $service->decide('executive.decision', $decisionId, 'approve', 'Approved in the inbox', $actorId);
    $decision = $pdo->query('SELECT status, approved_by FROM executive_decisions WHERE id = ' . $decisionId)->fetch();
    check((string) $decision['status'] === 'approved', 'An approved decision takes its domain transition');
    check((int) $decision['approved_by'] === $actorId, 'The domain records who approved it');

    $service->decide('finance.waiver', $waiverId, 'approve', 'Hardship accepted', $actorId);
    $waiver = $pdo->query('SELECT status, decided_by, decision_note FROM finance_waivers WHERE id = ' . $waiverId)->fetch();
    check((string) $waiver['status'] === 'approved', 'An approved waiver takes its domain transition');
    check((int) $waiver['decided_by'] === $actorId, 'The waiver records the deciding officer');
    $invoice = $pdo->query('SELECT discount_amount, status FROM student_invoices WHERE id = ' . $invoiceId)->fetch();
    check(abs((float) $invoice['discount_amount'] - 100.0) < 0.001,
        'Approving the waiver applied it to the invoice',
        (string) $invoice['discount_amount']);

    $service->decide('improvement.goal', $goalId, 'achieved', 'The target was met with evidence', $actorId);
    $goal = $pdo->query('SELECT status, reviewed_by, verdict_note FROM improvement_goals WHERE id = ' . $goalId)->fetch();
    check((string) $goal['status'] === 'achieved', 'A reviewed goal takes its domain verdict');
    check((int) $goal['reviewed_by'] === $actorId, 'The goal records the reviewer');
    check(str_contains((string) $goal['verdict_note'], 'evidence'), 'The verdict keeps the written reason');

    $service->decide('hr.leave', $leaveId, 'approve', null, $actorId);
    $leave = $pdo->query('SELECT status, approved_by FROM staff_leaves WHERE id = ' . $leaveId)->fetch();
    check((string) $leave['status'] === 'approved', 'A decided leave takes its domain transition');
    check((int) $leave['approved_by'] === $actorId, 'The leave records the deciding officer');

    // ------------------------------------------------------ one audit trail
    $history = $service->historyFor('finance.waiver', $waiverId);
    check(count($history) === 1, 'The decision is recorded once in the shared history');
    check((string) $history[0]['action'] === 'approve', 'The shared record names the decision');
    check((string) $history[0]['subject_label'] !== '', 'The shared record snapshots the subject label');
    check((string) $history[0]['note'] === 'Hardship accepted', 'The shared record keeps the reason');
    check((int) $history[0]['actor_id'] === $actorId, 'The shared record names the officer');

    $counts = $service->decidedCounts();
    check(($counts['executive.decision'] ?? 0) === 1, 'The executive decision is counted once');
    check(($counts['finance.waiver'] ?? 0) === 1, 'The waiver decision is counted once');
    check(($counts['improvement.goal'] ?? 0) === 1, 'The goal verdict is counted once');
    check(($counts['hr.leave'] ?? 0) === 1, 'The leave decision is counted once');

    $recent = $service->history(50);
    check($recent !== [] && isset($recent[0]['actor_name']), 'The history names the officer, not just the id');
    check(count($recent) === 4, 'All four decisions are in the one history', (string) count($recent));

    // The inbox is not a side channel: a signed-in account with no decision
    // permission (a guardian, a learner, a teacher) reads no history and no
    // counts, and a single-queue officer reads only their own queue.
    $_SESSION['permissions'] = [];
    check($service->history(50) === [], 'An account with no decision permission reads no history');
    check($service->decidedCounts() === [], 'An account with no decision permission reads no decision counts');
    check($service->pendingCounts() === [] && $service->pendingTotal() === 0,
        'An account with no decision permission reads no pending counts');

    $_SESSION['permissions'] = ['hr.manage'];
    $hrOnly = $service->history(50);
    check($hrOnly !== [], 'A single-queue officer still reads their own history');
    check(array_values(array_unique(array_column($hrOnly, 'source'))) === ['hr.leave'],
        'A single-queue officer reads only the queue they may decide',
        implode(',', array_unique(array_column($hrOnly, 'source'))));
    check(array_keys($service->decidedCounts()) === ['hr.leave'], 'Decision counts follow the same permission map');
    $_SESSION['permissions'] = $allPermissions;

    // ------------------------------------------------------------ one-shot
    refuses(
        static fn () => $service->decide('finance.waiver', $waiverId, 'approve', 'again', $actorId),
        'already_decided',
        'A decided waiver cannot be decided again'
    );
    refuses(
        static fn () => $service->decide('improvement.goal', $goalId, 'achieved', 'again', $actorId),
        'already_decided',
        'A reviewed goal cannot be reviewed again'
    );

    // ----------------------------------------------- refused decisions leave nothing
    $pdo->prepare(
        "INSERT INTO finance_waivers (invoice_id, amount, reason, status, requested_by, requested_at)
         VALUES (:invoice, 10.00, 'QA refused waiver', 'pending', :requester, NOW())"
    )->execute(['invoice' => $invoiceId, 'requester' => $otherId]);
    $refuseMeId = (int) $pdo->lastInsertId();
    refuses(
        static fn () => $service->decide('finance.waiver', $refuseMeId, 'reject', 'no', $actorId),
        'note_required',
        'A short refusal reason is refused before anything changes'
    );
    $stillPending = (string) $pdo->query('SELECT status FROM finance_waivers WHERE id = ' . $refuseMeId)->fetchColumn();
    check($stillPending === 'pending', 'A refused decision leaves the domain untouched');
    check($service->historyFor('finance.waiver', $refuseMeId) === [],
        'A refused decision writes no history row');

    // A real refusal, with a reason, records both the domain and the shared trail.
    $service->decide('finance.waiver', $refuseMeId, 'reject', 'Above the hardship policy', $actorId);
    check((string) $pdo->query('SELECT status FROM finance_waivers WHERE id = ' . $refuseMeId)->fetchColumn() === 'rejected',
        'A refusal takes its domain transition');
    $refusal = $service->historyFor('finance.waiver', $refuseMeId);
    check(count($refusal) === 1 && (string) $refusal[0]['action'] === 'reject',
        'The refusal is recorded with its reason');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

// ------------------------------------------------------------------- wiring
$routes = (string) file_get_contents(dirname(__DIR__) . '/public/index.php');
check(str_contains($routes, "'/approvals'") && str_contains($routes, "'/approvals/decide'"),
    'The inbox has its own screen and decision route');
$view = (string) file_get_contents(dirname(__DIR__) . '/views/approvals/index.php');
check(str_contains($view, 'data-approval-item'), 'The screen renders one row per pending item');
check(str_contains($view, '/approvals/decide'), 'The screen decides through the one route');
$nav = (string) file_get_contents(dirname(__DIR__) . '/app/helpers/functions.php');
check(str_contains($nav, "'href' => '/approvals'"), 'The inbox is reachable from the sidebar');

fwrite(STDOUT, "\n" . str_repeat('=', 70) . "\n");
fwrite(STDOUT, "Approval engine: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
