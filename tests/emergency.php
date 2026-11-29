<?php

declare(strict_types=1);

/**
 * Emergency plans and drills.
 *
 * The test drives the real services inside a transaction that is always
 * rolled back.
 *
 * What it deliberately tries to break:
 *  - a plan needs a title, a known type, a positive version and a real date;
 *  - a drill cannot be recorded against a draft or retired plan;
 *  - a drill cannot be dated in the future;
 *  - a partial or aborted drill must carry written findings;
 *  - approval is one-way and records the approver;
 *  - retirement is reasoned and one-way;
 *  - an overdue review date is reported as a fact.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\EmergencyRepository;
use App\Services\EmergencyService;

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
$service = new EmergencyService();
$repo = new EmergencyRepository();
$actorId = (int) ($db->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);

$db->beginTransaction();
try {
    check($actorId > 0, 'An active user exists to approve the plan');
    $overdueBefore = $repo->summary()['overdue'];

    fwrite(STDOUT, "\nDrafting\n");
    refuses(fn () => $service->createPlan('Fire', 'fire', null, null, 1, null, $actorId), 'title_required', 'A title shorter than five characters is refused');
    refuses(fn () => $service->createPlan('QA fire plan', 'meteor', null, null, 1, null, $actorId), 'invalid_type', 'An unknown plan type is refused');
    refuses(fn () => $service->createPlan('QA fire plan', 'fire', null, null, 0, null, $actorId), 'invalid_version', 'Version zero is refused');
    refuses(fn () => $service->createPlan('QA fire plan', 'fire', null, null, 100, null, $actorId), 'invalid_version', 'Version 100 is refused');
    refuses(fn () => $service->createPlan('QA fire plan', 'fire', null, null, 1, '2026-02-30', $actorId), 'invalid_date', 'An impossible review date is refused');
    refuses(fn () => $service->createPlan('QA fire plan', 'fire', str_repeat('x', 501), null, 1, null, $actorId), 'field_too_long', 'An over-long scope is refused');

    $created = $service->createPlan('QA fire evacuation plan', 'evacuation', 'All buildings', 'Assembly at the north gate.', 3, date('Y-m-d'), $actorId);
    $plan = $repo->findPlan($created['id']);
    check($plan !== null, 'The plan is stored');
    check((bool) preg_match('/^EP-\d{4}-\d{5}$/', (string) $plan['reference']), 'The reference follows EP-YYYY-NNNNN [' . $plan['reference'] . ']');
    check((string) $plan['status'] === 'draft', 'A new plan is a draft');
    check((int) $plan['version'] === 3, 'The version is recorded');
    check((int) $plan['created_by'] === $actorId, 'The creator is recorded');
    check($plan['approved_at'] === null, 'A draft has no approval time');

    fwrite(STDOUT, "\nDrills before approval\n");
    refuses(
        fn () => $service->addDrill($plan, date('Y-m-d'), 'completed', 12, 300, 'All', null, null, $actorId),
        'plan_not_approved',
        'A drill cannot be recorded against a draft'
    );

    fwrite(STDOUT, "\nApproval\n");
    $service->approve($plan, $actorId);
    $plan = $repo->findPlan($created['id']);
    check((string) $plan['status'] === 'approved', 'The plan is approved');
    check((int) $plan['approved_by'] === $actorId, 'The approver is recorded');
    check($plan['approved_at'] !== null, 'The approval time is recorded');
    refuses(fn () => $service->approve($plan, $actorId), 'invalid_transition', 'An approved plan cannot be approved twice');

    fwrite(STDOUT, "\nDrills\n");
    refuses(fn () => $service->addDrill($plan, date('Y-m-d', strtotime('+1 day')), 'completed', 10, 300, null, null, null, $actorId), 'future_drill', 'A future drill date is refused');
    refuses(fn () => $service->addDrill($plan, '2026-02-30', 'completed', 10, 300, null, null, null, $actorId), 'invalid_date', 'An impossible drill date is refused');
    refuses(fn () => $service->addDrill($plan, date('Y-m-d'), 'excellent', 10, 300, null, null, null, $actorId), 'invalid_outcome', 'An unknown outcome is refused');
    refuses(fn () => $service->addDrill($plan, date('Y-m-d'), 'completed', 0, 300, null, null, null, $actorId), 'invalid_duration', 'A zero duration is refused');
    refuses(fn () => $service->addDrill($plan, date('Y-m-d'), 'completed', 10, -1, null, null, null, $actorId), 'invalid_participants', 'A negative participant count is refused');
    refuses(fn () => $service->addDrill($plan, date('Y-m-d'), 'partial', 10, 300, null, null, null, $actorId), 'findings_required', 'A partial drill without findings is refused');
    refuses(fn () => $service->addDrill($plan, date('Y-m-d'), 'aborted', 10, 300, null, 'no', null, $actorId), 'findings_required', 'An aborted drill with placeholder findings is refused');

    $drillId = $service->addDrill($plan, date('Y-m-d'), 'completed', 14, 340, 'All buildings', 'Cleared in 6 minutes.', 'None.', $actorId);
    $drills = $repo->drillsForPlan((int) $plan['id']);
    check(count($drills) === 1, 'The drill is stored');
    check((int) $drills[0]['id'] === $drillId, 'The stored drill is the one just recorded');
    check((int) $drills[0]['participants'] === 340, 'The participant count is kept');
    check((int) $drills[0]['duration_minutes'] === 14, 'The duration is kept');
    check((int) $drills[0]['recorded_by'] === $actorId, 'The recorder is recorded');

    $partial = $service->addDrill($plan, date('Y-m-d', strtotime('-7 days')), 'partial', 9, 120, 'West wing', 'West stairwell door was locked.', 'Caretaker to check the door weekly.', $actorId);
    $drills = $repo->drillsForPlan((int) $plan['id']);
    check(count($drills) === 2, 'A partial drill with findings is accepted');
    check(str_contains((string) $repo->drillsForPlan((int) $plan['id'])[1]['findings'], 'stairwell'), 'The partial findings are kept');

    fwrite(STDOUT, "\nRetirement\n");
    refuses(fn () => $service->retire($plan, 'no', $actorId), 'retire_reason_required', 'Retiring a plan needs a reason');
    $service->retire($plan, 'Replaced by the 2027 revision.', $actorId);
    $plan = $repo->findPlan($created['id']);
    check((string) $plan['status'] === 'retired', 'The plan is retired');
    check(str_contains((string) $plan['retire_reason'], '2027'), 'The retirement reason is kept');
    check((int) $plan['retired_by'] === $actorId, 'The retirer is recorded');
    refuses(fn () => $service->retire($plan, 'Again, with a longer reason.', $actorId), 'invalid_transition', 'A retired plan cannot be retired twice');
    refuses(
        fn () => $service->addDrill($plan, date('Y-m-d'), 'completed', 10, 300, null, null, null, $actorId),
        'plan_not_approved',
        'A retired plan accepts no new drill'
    );

    fwrite(STDOUT, "\nReview dates\n");
    $review = $service->createPlan('QA overdue plan', 'fire', null, null, 1, date('Y-m-d', strtotime('-3 days')), $actorId);
    $reviewPlan = $repo->findPlan($review['id']);
    $service->approve($reviewPlan, $actorId);
    check($repo->summary()['overdue'] === $overdueBefore + 1, 'An approved plan past its review date is reported overdue');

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
