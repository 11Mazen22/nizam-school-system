<?php

declare(strict_types=1);

/**
 * Assets and maintenance: the register, and the repair lifecycle.
 *
 * The test drives AssetService directly (the same object the controllers use)
 * inside a transaction that is always rolled back, so the rules are proven
 * against the real schema without leaving rows behind.
 *
 * What it deliberately tries to break:
 *  - an asset cannot be registered with a blank name, a bad category, a room
 *    that does not exist, an impossible purchase date or a negative cost;
 *  - a retired asset can be neither edited nor repaired;
 *  - a maintenance request cannot be answered with a one-word problem;
 *  - assignment with no active person is refused, and assignment is what
 *    starts the deadline, from the priority;
 *  - repair cannot be verified before it was resolved;
 *  - a resolved-but-unverified repair still blocks retirement, and the asset
 *    returns to service only after verification;
 *  - cancellation needs a reason and restores the item only when no other
 *    open request remains;
 *  - each transition is recorded once, in order, in the append-only trail.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\AssetRepository;
use App\Services\AssetService;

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
$service = new AssetService();
$repo = new AssetRepository();
$actorId = (int) ($db->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
$roomId = (int) ($db->query('SELECT id FROM rooms ORDER BY id LIMIT 1')->fetchColumn() ?: 0);

$db->beginTransaction();
try {
    check($actorId > 0, 'A staff account exists to act on repairs');

    fwrite(STDOUT, "\nRegister\n");
    refuses(
        fn () => $service->register(['name' => 'X', 'category' => 'it'], $actorId),
        'invalid_name',
        'A one-character name is refused'
    );
    refuses(
        fn () => $service->register(['name' => 'QA Projector', 'category' => 'spaceship'], $actorId),
        'invalid_category',
        'An unknown category is refused'
    );
    refuses(
        fn () => $service->register(['name' => 'QA Projector', 'category' => 'it', 'condition_state' => 'melted'], $actorId),
        'invalid_condition',
        'An unknown condition is refused'
    );
    refuses(
        fn () => $service->register(['name' => 'QA Projector', 'category' => 'it', 'room_id' => 999999], $actorId),
        'unknown_room',
        'A room that does not exist is refused'
    );
    refuses(
        fn () => $service->register(['name' => 'QA Projector', 'category' => 'it', 'custodian_user_id' => 999999], $actorId),
        'unknown_custodian',
        'A custodian who is not an active user is refused'
    );
    refuses(
        fn () => $service->register(['name' => 'QA Projector', 'category' => 'it', 'purchase_date' => '2026-02-30'], $actorId),
        'invalid_purchase_date',
        'An impossible purchase date is refused'
    );
    refuses(
        fn () => $service->register(['name' => 'QA Projector', 'category' => 'it', 'purchase_cost' => '-1'], $actorId),
        'invalid_cost',
        'A negative purchase cost is refused'
    );

    $created = $service->register([
        'name' => 'QA Data Projector',
        'category' => 'it',
        'serial_no' => 'SN-QA-0001',
        'room_id' => $roomId > 0 ? $roomId : null,
        'custodian_user_id' => $actorId,
        'purchase_date' => '2026-01-15',
        'purchase_cost' => '1250.5',
        'condition_state' => 'good',
        'notes' => 'Ceiling mounted in the science lab.',
    ], $actorId);
    $asset = $repo->findAsset($created['id']);
    check($asset !== null, 'The asset is stored');
    check((bool) preg_match('/^AST-\d{4}-\d{5}$/', (string) $asset['asset_code']), 'The code follows AST-YYYY-NNNNN [' . $asset['asset_code'] . ']');
    check($asset['status'] === 'in_service', 'A new asset starts in service');
    check($asset['purchase_cost'] !== null && abs((float) $asset['purchase_cost'] - 1250.50) < 0.001, 'The purchase cost is stored to two decimals');
    check((int) $asset['custodian_user_id'] === $actorId, 'The custodian is recorded');
    check((int) $asset['created_by'] === $actorId, 'The registering user is kept');

    $service->update($asset, ['name' => 'QA Data Projector (moved)', 'condition_state' => 'fair'], $actorId);
    $asset = $repo->findAsset($created['id']);
    check($asset['name'] === 'QA Data Projector (moved)' && $asset['condition_state'] === 'fair', 'Editing replaces the supplied fields');
    check($asset['purchase_cost'] !== null && abs((float) $asset['purchase_cost'] - 1250.50) < 0.001, 'Editing the name does not erase the cost');

    fwrite(STDOUT, "\nReport and assignment\n");
    refuses(
        fn () => $service->report(999999, ['problem' => 'Will not turn on'], $actorId),
        'asset_not_found',
        'A repair against an unknown asset is refused'
    );
    refuses(
        fn () => $service->report((int) $asset['id'], ['problem' => 'dead'], $actorId),
        'problem_required',
        'A fault shorter than five characters is refused'
    );
    refuses(
        fn () => $service->report((int) $asset['id'], ['problem' => 'Will not turn on', 'priority' => 'whenever'], $actorId),
        'invalid_priority',
        'An unknown priority is refused'
    );

    $request = $service->report((int) $asset['id'], [
        'problem' => 'The lamp does not light up and the fan is noisy.',
        'priority' => 'high',
    ], $actorId);
    $record = $repo->findRequest($request['id']);
    check($record !== null, 'The repair request is stored');
    check((bool) preg_match('/^MNT-\d{4}-\d{5}$/', (string) $record['reference']), 'The reference follows MNT-YYYY-NNNNN [' . $record['reference'] . ']');
    check($record['status'] === 'reported', 'A new request starts as reported');
    check($record['due_at'] === null, 'No deadline exists before assignment');
    $trail = $repo->events((int) $record['id']);
    check(count($trail) === 1 && $trail[0]['event'] === 'reported', 'Reporting writes one trail entry');

    refuses(
        fn () => $service->assign((int) $record['id'], 0, null, $actorId),
        'invalid_assignee',
        'Assignment without a person is refused'
    );
    refuses(
        fn () => $service->start((int) $record['id'], $actorId),
        'invalid_transition',
        'A repair cannot start before it is assigned'
    );

    $service->assign((int) $record['id'], $actorId, 'urgent', $actorId);
    $record = $repo->findRequest($request['id']);
    check($record['status'] === 'assigned', 'Assignment moves the request to assigned');
    check((int) $record['assigned_to'] === $actorId, 'The assignee is recorded');
    check($record['priority'] === 'urgent', 'Assignment can correct the priority');
    $due = $record['due_at'] === null ? 0 : strtotime((string) $record['due_at']);
    $expectedDue = time() + AssetService::SLA_HOURS['urgent'] * 3600;
    check($due !== 0 && abs($due - $expectedDue) < 120, 'The urgent repair deadline is eight hours out');
    $asset = $repo->findAsset($created['id']);
    check($asset['status'] === 'in_service', 'Assignment alone does not take the asset out of service');

    fwrite(STDOUT, "\nRepair lifecycle\n");
    $service->start((int) $record['id'], $actorId);
    $record = $repo->findRequest($request['id']);
    $asset = $repo->findAsset($created['id']);
    check($record['status'] === 'in_progress', 'Starting moves the request to in progress');
    check($record['started_at'] !== null, 'Starting records the time');
    check($record['due_at'] !== null && strtotime((string) $record['due_at']) === $due, 'Starting does not move the deadline');
    check($asset['status'] === 'in_repair', 'Starting the repair takes the asset out of service');

    refuses(
        fn () => $service->verify((int) $record['id'], $actorId),
        'invalid_transition',
        'A repair cannot be verified before it is resolved'
    );
    refuses(
        fn () => $service->resolve((int) $record['id'], 'ok', null, $actorId),
        'resolution_required',
        'A resolution shorter than five characters is refused'
    );
    refuses(
        fn () => $service->resolve((int) $record['id'], 'Replaced the lamp and cleaned the fan.', '-5', $actorId),
        'invalid_cost',
        'A negative repair cost is refused'
    );
    $asset = $repo->findAsset($created['id']);
    check($asset['status'] === 'in_repair', 'A refused resolution leaves the asset in repair');

    $service->resolve((int) $record['id'], 'Replaced the lamp and cleaned the fan.', '85.75', $actorId);
    $record = $repo->findRequest($request['id']);
    $asset = $repo->findAsset($created['id']);
    check($record['status'] === 'resolved', 'Resolving moves the request to resolved');
    check($record['resolved_at'] !== null && $record['resolution'] !== null, 'Resolution keeps its time and text');
    check($record['repair_cost'] !== null && abs((float) $record['repair_cost'] - 85.75) < 0.001, 'The repair cost is stored');
    check($asset['status'] === 'in_repair', 'A resolved but unverified repair still keeps the asset out of service');

    $service->verify((int) $record['id'], $actorId);
    $record = $repo->findRequest($request['id']);
    $asset = $repo->findAsset($created['id']);
    check($record['status'] === 'verified', 'Verification moves the request to verified');
    check($record['verified_at'] !== null, 'Verification records the time');
    check($asset['status'] === 'in_service', 'Verification returns the asset to service');
    refuses(
        fn () => $service->verify((int) $record['id'], $actorId),
        'invalid_transition',
        'A repair cannot be verified twice'
    );
    $events = $repo->events((int) $record['id']);
    check(
        array_column($events, 'event') === ['reported', 'assigned', 'started', 'resolved', 'verified'],
        'The trail holds the five transitions in order'
    );
    check((string) $events[count($events) - 1]['to_status'] === 'verified', 'The last trail entry ends in verified');

    fwrite(STDOUT, "\nRetirement and cancellation\n");
    $second = $service->register(['name' => 'QA Spare Monitor', 'category' => 'it'], $actorId);
    $service->report($second['id'], ['problem' => 'The screen flickers constantly.'], $actorId);
    refuses(
        fn () => $service->retire($repo->findAsset($second['id']), 'Beyond economic repair.', $actorId),
        'open_maintenance',
        'An asset with an open repair cannot be retired'
    );
    $secondRequest = $db->query('SELECT id FROM asset_maintenance_requests WHERE asset_id = ' . (int) $second['id'])->fetchColumn();
    $service->cancel((int) $secondRequest, 'Fault was a loose cable; no repair needed.', $actorId);
    $secondAsset = $repo->findAsset($second['id']);
    check($secondAsset['status'] === 'in_service', 'Cancelling a request that never started leaves the asset in service');
    $service->retire($secondAsset, 'Replaced by a newer monitor in the lab.', $actorId);
    $secondAsset = $repo->findAsset($second['id']);
    check($secondAsset['status'] === 'retired' && $secondAsset['retired_at'] !== null, 'Retirement records the state and time');
    check(str_contains((string) $secondAsset['retire_reason'], 'newer monitor'), 'Retirement keeps the written reason');
    refuses(
        fn () => $service->update($secondAsset, ['name' => 'Renamed after retirement'], $actorId),
        'asset_not_editable',
        'A retired asset cannot be edited'
    );
    refuses(
        fn () => $service->report((int) $secondAsset['id'], ['problem' => 'Trying to repair a retired item.'], $actorId),
        'asset_retired',
        'A retired asset cannot be repaired'
    );
    refuses(
        fn () => $service->retire($secondAsset, 'Retire it again, twice.'),
        'invalid_transition',
        'A retired asset cannot be retired twice'
    );

    $third = $service->register(['name' => 'QA Lab Microscope', 'category' => 'laboratory'], $actorId);
    $thirdRequest = $service->report($third['id'], ['problem' => 'The focus wheel is jammed.'], $actorId);
    $service->assign($thirdRequest['id'], $actorId, 'normal', $actorId);
    $service->start($thirdRequest['id'], $actorId);
    check($repo->findAsset($third['id'])['status'] === 'in_repair', 'The third asset is in repair');
    refuses(
        fn () => $service->cancel($thirdRequest['id'], 'no', $actorId),
        'cancel_reason_required',
        'Cancellation shorter than five characters is refused'
    );
    $service->cancel($thirdRequest['id'], 'The jam cleared on its own; no parts needed.', $actorId);
    check($repo->findAsset($third['id'])['status'] === 'in_service', 'Cancelling the last open repair returns the asset to service');

    fwrite(STDOUT, "\nDeadline attention\n");
    $late = $service->report($third['id'], ['problem' => 'Second fault after the repair.'], $actorId);
    $service->assign($late['id'], $actorId, 'low', $actorId);
    $deadline = date('Y-m-d H:i:s', time() - 7200);
    $db->prepare('UPDATE asset_maintenance_requests SET due_at = :due WHERE id = :id')
        ->execute(['due' => $deadline, 'id' => $late['id']]);
    $service->start($late['id'], $actorId);
    $overdue = $repo->paginateRequests(['overdue' => true], 1, 50, date('Y-m-d H:i:s'));
    check(
        in_array((int) $late['id'], array_map('intval', array_column($overdue['rows'], 'id')), true),
        'A request past its deadline appears in the overdue filter'
    );
    $summary = $service->summary(date('Y-m-d H:i:s'));
    check($summary['overdue'] >= 1, 'The summary counts the overdue request');
    check($summary['open_requests'] >= 1, 'The summary counts open repairs');
    check($summary['in_repair'] >= 1, 'The summary counts items in repair');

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
