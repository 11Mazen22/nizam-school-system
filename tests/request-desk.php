<?php

declare(strict_types=1);

/**
 * The request desk and SLA escalation (REQ-J.2).
 *
 * The desk is one read model over the front-office register and the executive
 * administrative register; escalation is the step that hands a breached
 * front-office request to a manager who can actually resolve it.
 *
 * The test drives the real repository, service and desk projection inside a
 * transaction that is always rolled back:
 *
 *  - only an overdue, still-open request can be escalated;
 *  - the target must be an active user holding `front_office.manage`;
 *  - the reason is required and stored with the escalation;
 *  - the original SLA deadline is kept, the owner changes, and the trail and
 *    activity log record the step;
 *  - the same manager cannot receive the same request twice;
 *  - resolved requests cannot be escalated;
 *  - the unified desk lists both sources, puts overdue rows first, and never
 *    reads executive rows for a caller who may not see them.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\FrontOfficeRepository;
use App\Services\FrontOfficeService;
use App\Services\RequestDeskService;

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
$repo = new FrontOfficeRepository();
$service = new FrontOfficeService($repo);
$suffix = strtolower(bin2hex(random_bytes(3)));

fwrite(STDOUT, "Schema\n");
$hasColumns = false;
try {
    $db->query('SELECT escalated_at, escalated_to, escalated_by, escalation_reason, escalation_count FROM front_office_requests LIMIT 1');
    $hasColumns = true;
} catch (Throwable) {
    $hasColumns = false;
}
check($hasColumns, 'The escalation columns exist on the request register');

$db->beginTransaction();

try {
    $managerRoleId = (int) ($db->query(
        "SELECT r.id FROM roles r
         JOIN role_permissions rp ON rp.role_id = r.id
         JOIN permissions p ON p.id = rp.permission_id
         WHERE p.code = 'front_office.manage' ORDER BY r.id LIMIT 1"
    )->fetchColumn() ?: 0);
    check($managerRoleId > 0, 'A role holds front_office.manage');

    $plainRoleId = (int) ($db->query(
        "SELECT r.id FROM roles r
         WHERE NOT EXISTS (
             SELECT 1 FROM role_permissions rp
             JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = r.id AND p.code = 'front_office.manage'
         )
         ORDER BY r.id LIMIT 1"
    )->fetchColumn() ?: 0);
    check($plainRoleId > 0, 'A role without front_office.manage exists');
    // A fresh install creates the leadership templates first, and several of
    // them legitimately hold front_office.manage; "the next id" is not a role
    // without the permission on every installation.

    $insertUser = $db->prepare(
        'INSERT INTO users (username, password_hash, full_name, role_id, is_active, failed_attempts, session_epoch, must_change_password, created_at, updated_at)
         VALUES (:u, :p, :n, :r, 1, 0, 1, 0, NOW(), NOW())'
    );
    $insertUser->execute(['u' => 'probe_mgr_a_' . $suffix, 'p' => password_hash('QaPass!2026', PASSWORD_DEFAULT), 'n' => 'Probe Manager A', 'r' => $managerRoleId]);
    $managerA = (int) $db->lastInsertId();
    $insertUser->execute(['u' => 'probe_mgr_b_' . $suffix, 'p' => password_hash('QaPass!2026', PASSWORD_DEFAULT), 'n' => 'Probe Manager B', 'r' => $managerRoleId]);
    $managerB = (int) $db->lastInsertId();
    $insertUser->execute(['u' => 'probe_plain_' . $suffix, 'p' => password_hash('QaPass!2026', PASSWORD_DEFAULT), 'n' => 'Probe Plain User', 'r' => $plainRoleId]);
    $plainUser = (int) $db->lastInsertId();
    check($managerA > 0 && $managerB > 0 && $plainUser > 0, 'The fixture accounts were created');

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['user_id'] = $managerA;
    } else {
        $_SESSION = ['user_id' => $managerA];
    }

    // --- Intake and the SLA clock ----------------------------------------
    fwrite(STDOUT, "\nIntake and SLA\n");
    $created = $service->submit([
        'subject' => 'Probe complaint ' . $suffix,
        'body' => 'The fixture request body.',
        'channel' => 'phone',
        'category' => 'complaint',
        'priority' => 'normal',
        'requester_name' => 'Probe Requester',
        'requester_phone' => '0100000000',
    ], $managerA);
    $requestId = (int) $created['id'];
    check(str_starts_with((string) $created['reference'], 'FO-'), 'A front-office request is recorded with a reference');

    $request = $repo->findRequest($requestId);
    check($request !== null && $request['due_at'] === null, 'A new request has no SLA deadline until it is assigned');

    refuses(fn () => $service->escalate($request, $managerB, 'Passed its deadline'), 'not_overdue', 'An unassigned request cannot be escalated');

    $service->assign($request, $managerA, 'normal', $managerA);
    $request = $repo->findRequest($requestId);
    $originalDue = (string) $request['due_at'];
    check($request['due_at'] !== null, 'Assignment starts the SLA clock');
    check((int) $request['assigned_to'] === $managerA, 'Assignment names the owner');

    refuses(fn () => $service->escalate($request, $managerB, 'Passed its deadline'), 'not_overdue', 'A request still inside its SLA cannot be escalated');

    // Move the deadline into the past without changing anything else.
    $repo->updateRequest($requestId, ['due_at' => date('Y-m-d H:i:s', strtotime('-2 hours'))]);
    $request = $repo->findRequest($requestId);

    // --- Escalation -------------------------------------------------------
    fwrite(STDOUT, "\nEscalation\n");
    refuses(fn () => $service->escalate($request, 0, 'Passed its deadline'), 'invalid_escalation_target', 'Escalation without a manager is refused');
    refuses(fn () => $service->escalate($request, $plainUser, 'Passed its deadline'), 'invalid_escalation_target', 'Escalation to a user without front_office.manage is refused');
    refuses(fn () => $service->escalate($request, $managerB, 'x'), 'escalation_reason_required', 'A one-character escalation reason is refused');
    refuses(fn () => $service->escalate($request, $managerB, str_repeat('a', 256)), 'escalation_reason_required', 'A 256-character escalation reason is refused');

    $service->escalate($request, $managerB, 'No answer after the deadline; handing to the manager.', $managerA);
    $request = $repo->findRequest($requestId);
    check((int) $request['escalated_to'] === $managerB, 'Escalation records the manager');
    check((int) $request['escalated_by'] === $managerA, 'Escalation records the officer');
    check((int) $request['escalation_count'] === 1, 'Escalation increments the count');
    check((string) $request['escalation_reason'] !== '', 'Escalation stores the reason');
    check((int) $request['assigned_to'] === $managerB, 'Escalation transfers ownership');
    check((string) $request['due_at'] === date('Y-m-d H:i:s', strtotime('-2 hours')), 'Escalation keeps the original deadline');
    check((string) $request['status'] === 'assigned', 'An assigned request keeps its status');

    $events = $repo->events($requestId);
    check(in_array('escalated', array_column($events, 'event'), true), 'The request trail records the escalation');

    refuses(fn () => $service->escalate($repo->findRequest($requestId), $managerB, 'Again please'), 'already_escalated', 'The same manager cannot receive the request twice');

    $service->escalate($repo->findRequest($requestId), $managerA, 'Second manager picks it up.', $managerB);
    $request = $repo->findRequest($requestId);
    check((int) $request['escalated_to'] === $managerA && (int) $request['escalation_count'] === 2, 'Escalation can move to a different manager');

    // --- Closed requests --------------------------------------------------
    fwrite(STDOUT, "\nClosed requests\n");
    $service->resolve($repo->findRequest($requestId), 'The complaint was answered and the family informed.', $managerA);
    refuses(fn () => $service->escalate($repo->findRequest($requestId), $managerB, 'Too late'), 'invalid_transition', 'A resolved request cannot be escalated');

    // --- Unified desk -----------------------------------------------------
    fwrite(STDOUT, "\nUnified desk\n");
    $db->prepare(
        "INSERT INTO executive_requests (reference, subject, description, category, status, requester_id, priority, due_on, created_at, updated_at)
         VALUES (:ref, :subject, 'Probe executive request.', 'administrative', 'submitted', :requester, 'high', :due, NOW(), NOW())"
    )->execute([
        'ref' => 'EX-PROBE-' . $suffix,
        'subject' => 'Probe administrative request ' . $suffix,
        'requester' => $managerA,
        'due' => date('Y-m-d', strtotime('-1 day')),
    ]);
    $executiveId = (int) $db->lastInsertId();
    check($executiveId > 0, 'An administrative request fixture exists');

    $desk = new RequestDeskService();
    $withoutExecutive = $desk->unified('', $managerA, false, false);
    check($withoutExecutive['rows'] !== [], 'The desk lists the front-office register');
    check(array_filter($withoutExecutive['rows'], static fn (array $row): bool => $row['source'] === 'executive') === [], 'Executive rows are not read without the executive permission');
    $mine = array_values(array_filter($withoutExecutive['rows'], static fn (array $row): bool => $row['source'] === 'front_office' && $row['id'] === $requestId));
    check(count($mine) === 1, 'The fixture request appears in the desk');
    check($mine[0]['link'] === '/front-office/requests/' . $requestId, 'The desk links back to the source record');

    $withExecutive = $desk->unified('', $managerA, true, true);
    $executiveRows = array_values(array_filter($withExecutive['rows'], static fn (array $row): bool => $row['source'] === 'executive' && $row['id'] === $executiveId));
    check(count($executiveRows) === 1, 'An administrative request appears in the unified desk');
    check($executiveRows[0]['link'] === '/executive/requests/' . $executiveId, 'An executive row links to the executive register');
    check($executiveRows[0]['overdue'] === true, 'A passed executive due date is reported as overdue');
    check($executiveRows[0]['priority'] === 'high', 'An executive row keeps its priority');
    $seenNonOverdue = false;
    $orderOk = true;
    foreach ($withExecutive['rows'] as $row) {
        if (!$row['overdue']) {
            $seenNonOverdue = true;
        } elseif ($seenNonOverdue) {
            $orderOk = false;
            break;
        }
    }
    check($orderOk, 'The desk shows overdue rows before rows that are still inside their promise');

    // Search is applied to both registers, never bypassed.
    $searched = $desk->unified('Probe complaint ' . $suffix, $managerA, true, true);
    check(count(array_filter($searched['rows'], static fn (array $row): bool => $row['source'] === 'front_office')) === 1, 'The desk search finds the fixture request');
    $none = $desk->unified('no-such-request-' . $suffix, $managerA, true, true);
    check($none['rows'] === [], 'A search with no match returns an empty desk');

    // --- Audit trail ------------------------------------------------------
    fwrite(STDOUT, "\nAudit trail\n");
    $stmt = $db->prepare("SELECT action FROM activity_logs WHERE action = 'front_office.request.escalated' ORDER BY id DESC LIMIT 5");
    $stmt->execute();
    check($stmt->fetchColumn() !== false, 'The audit trail records the escalation');
} catch (Throwable $e) {
    check(false, 'The request desk suite ran to completion (' . $e->getMessage() . ')');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
