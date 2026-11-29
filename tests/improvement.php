<?php

declare(strict_types=1);

/**
 * School improvement plans: the institution-level PDCA loop.
 *
 * The test drives the real services inside a transaction that is always
 * rolled back.
 *
 * What it deliberately tries to break:
 *  - a plan cannot start without a title, a known owner or a known year;
 *  - a plan cannot activate with no goal, and cannot activate twice;
 *  - goals need a title and a measurable target, with a real date;
 *  - actions run only on an active plan, and a reviewed goal accepts no work;
 *  - an action cannot be marked done without evidence;
 *  - evidence cannot attach to an action that never started;
 *  - a goal cannot be reviewed while an action is open or when every action
 *    was cancelled; the review needs a verdict and written findings;
 *  - the plan cannot complete while a goal is unreviewed, and completion is
 *    one-way; cancellation is reasoned and also one-way.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\ImprovementRepository;
use App\Services\ImprovementService;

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
$service = new ImprovementService();
$repo = new ImprovementRepository();
$actorId = (int) ($db->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);

$db->beginTransaction();
try {
    check($actorId > 0, 'An active user exists to own the plan');
    $year = $repo->academicYears()[0] ?? null;
    $yearId = $year === null ? null : (int) $year['id'];

    fwrite(STDOUT, "\nPlan lifecycle\n");
    refuses(fn () => $service->createPlan('PDCA', null, null, null, $actorId), 'title_required', 'A title shorter than five characters is refused');
    refuses(fn () => $service->createPlan('QA improvement plan', null, null, 999999, $actorId), 'unknown_owner', 'An unknown owner is refused');
    refuses(fn () => $service->createPlan('QA improvement plan', null, 999999, null, $actorId), 'unknown_year', 'An unknown academic year is refused');
    refuses(fn () => $service->createPlan('QA improvement plan', str_repeat('x', 2001), null, null, $actorId), 'field_too_long', 'An over-long summary is refused');

    $created = $service->createPlan('QA improvement plan 2026', 'Raised by the test.', $yearId, $actorId, $actorId);
    $plan = $repo->findPlan($created['id']);
    check($plan !== null, 'The plan is stored');
    check((bool) preg_match('/^IP-\d{4}-\d{5}$/', (string) $plan['reference']), 'The reference follows IP-YYYY-NNNNN [' . $plan['reference'] . ']');
    check($plan['status'] === 'draft', 'A new plan is a draft');
    check((int) $plan['owner_id'] === $actorId, 'The owner is recorded');
    check((int) $plan['created_by'] === $actorId, 'The creator is recorded');
    refuses(fn () => $service->activate($plan, $actorId), 'no_goals', 'A plan with no goal cannot activate');

    fwrite(STDOUT, "\nGoals\n");
    refuses(fn () => $service->addGoal($plan, 'Bad', null, 'x', null, null, $actorId), 'goal_title_required', 'A goal title shorter than five characters is refused');
    refuses(fn () => $service->addGoal($plan, 'QA first goal', null, 'ok', null, null, $actorId), 'target_required', 'A target shorter than three characters is refused');
    refuses(fn () => $service->addGoal($plan, 'QA first goal', null, 'Reading fluency from 40% to 65%', null, '2026-02-30', $actorId), 'invalid_date', 'An impossible due date is refused');

    $goalId = $service->addGoal($plan, 'Raise reading fluency', '40% fluent', '65% fluent by June', 'Running-record share', '2026-06-30', $actorId);
    $goal = $repo->findGoal($goalId);
    check($goal !== null, 'The goal is stored');
    check((int) $goal['seq'] === 1, 'The first goal is numbered 1');
    check((string) $goal['baseline'] === '40% fluent', 'The baseline is stored');
    check((string) $goal['target'] === '65% fluent by June', 'The target is stored');
    check((string) $goal['status'] === 'open', 'The goal starts open');

    $service->activate($plan, $actorId);
    $plan = $repo->findPlan($created['id']);
    check($plan['status'] === 'active', 'The plan is active');
    check($plan['started_on'] !== null, 'The start date is recorded');
    refuses(fn () => $service->activate($plan, $actorId), 'invalid_transition', 'An active plan cannot activate again');

    fwrite(STDOUT, "\nActions and evidence\n");
    refuses(fn () => $service->addAction($goal, 'Do', null, null, $actorId), 'action_required', 'An action shorter than five characters is refused');
    refuses(fn () => $service->addAction($goal, 'Run a reading club', 999999, null, $actorId), 'unknown_owner', 'An unknown action owner is refused');

    $actionId = $service->addAction($goal, 'Run a weekly reading club', $actorId, '2026-05-01', $actorId);
    $action = $repo->findAction($actionId);
    check($action !== null, 'The action is stored');
    check((string) $action['status'] === 'planned', 'The action starts planned');
    check((string) $action['plan_status'] === 'active', 'The action sees its active plan');

    refuses(fn () => $service->addEvidence($action, 'Attendance sheet', $actorId), 'evidence_needs_work', 'Evidence cannot attach to a planned action');
    $service->startAction($action, $actorId);
    $action = $repo->findAction($actionId);
    check((string) $action['status'] === 'in_progress', 'Starting moves the action to in progress');
    check($action['started_at'] !== null, 'The start time is recorded');

    refuses(fn () => $service->completeAction($action, $actorId), 'evidence_required', 'An action cannot be done without evidence');
    refuses(fn () => $service->addEvidence($action, 'x', $actorId), 'evidence_required', 'Evidence shorter than five characters is refused');
    $service->addEvidence($action, 'Weekly attendance sheet, 18 learners.', $actorId);
    check($repo->evidenceCount($actionId) === 1, 'The evidence is stored');
    $rows = $repo->evidenceForAction($actionId);
    check(count($rows) === 1 && (int) $rows[0]['added_by'] === $actorId, 'The evidence names who added it');

    $service->completeAction($action, $actorId);
    $action = $repo->findAction($actionId);
    check((string) $action['status'] === 'done', 'The action is done');
    check($action['completed_at'] !== null, 'The completion time is recorded');
    refuses(fn () => $service->completeAction($action, $actorId), 'invalid_transition', 'A done action cannot be completed twice');

    fwrite(STDOUT, "\nReview and completion\n");
    $goal = $repo->findGoal($goalId);
    $secondAction = $service->addAction($goal, 'Publish the reading log', null, null, $actorId);
    $openAction = $repo->findAction($secondAction);
    refuses(fn () => $service->reviewGoal($goal, 'achieved', 'Fluency rose from 40% to 66%.', $actorId), 'actions_open', 'A goal cannot be reviewed while an action is open');

    refuses(fn () => $service->cancelAction($openAction, 'no', $actorId), 'cancel_reason_required', 'Cancelling an action needs a reason');
    $service->cancelAction($openAction, 'Superseded by the club log.', $actorId);
    $openAction = $repo->findAction($secondAction);
    check((string) $openAction['status'] === 'cancelled', 'The action is cancelled');
    check(str_contains((string) $openAction['cancel_reason'], 'Superseded'), 'The cancellation reason is kept');

    refuses(fn () => $service->reviewGoal($goal, 'excellent', 'Fluency rose.', $actorId), 'invalid_verdict', 'An unknown verdict is refused');
    refuses(fn () => $service->reviewGoal($goal, 'achieved', 'ok', $actorId), 'review_note_required', 'Review findings shorter than five characters are refused');
    refuses(fn () => $service->complete($plan, $actorId), 'goals_unreviewed', 'A plan cannot complete while a goal is unreviewed');

    $service->reviewGoal($goal, 'achieved', 'Fluency rose from 40% to 66%; the club was attended weekly.', $actorId);
    $goal = $repo->findGoal($goalId);
    check((string) $goal['status'] === 'achieved', 'The goal is achieved');
    check((int) $goal['reviewed_by'] === $actorId, 'The reviewer is recorded');
    check($goal['reviewed_at'] !== null, 'The review time is recorded');
    check(str_contains((string) $goal['verdict_note'], '66%'), 'The findings are kept');
    refuses(fn () => $service->reviewGoal($goal, 'achieved', 'Attempted second review.', $actorId), 'invalid_transition', 'A reviewed goal refuses a second review');

    $secondGoalId = $service->addGoal($plan, 'Reduce late arrivals', '22 per week', 'Under 8 per week', 'Gate log', null, $actorId);
    $secondGoal = $repo->findGoal($secondGoalId);
    check((int) $secondGoal['seq'] === 2, 'The second goal is numbered 2');
    $allCancelled = $service->addAction($secondGoal, 'A token action that will be cancelled', null, null, $actorId);
    $token = $repo->findAction($allCancelled);
    $service->cancelAction($token, 'Not funded this year.', $actorId);
    refuses(fn () => $service->reviewGoal($secondGoal, 'not_achieved', 'Nothing delivered.', $actorId), 'no_delivered_action', 'A goal with no delivered action cannot be reviewed');
    $thirdAction = $service->addAction($secondGoal, 'Publish a punctuality notice', null, null, $actorId);
    $third = $repo->findAction($thirdAction);
    $service->startAction($third, $actorId);
    $third = $repo->findAction($thirdAction);
    $service->addEvidence($third, 'Notice sent to guardians on 12 November.', $actorId);
    $service->completeAction($third, $actorId);
    refuses(fn () => $service->complete($plan, $actorId), 'goals_unreviewed', 'A newly added unreviewed goal blocks completion');
    $service->reviewGoal($secondGoal, 'not_achieved', 'Late arrivals fell to 14, short of the 8 target.', $actorId);

    $service->complete($plan, $actorId);
    $plan = $repo->findPlan($created['id']);
    check($plan['status'] === 'completed', 'The plan is completed');
    check($plan['completed_at'] !== null, 'The completion time is recorded');
    check((int) $plan['completed_by'] === $actorId, 'The completer is recorded');
    refuses(fn () => $service->addGoal($plan, 'A goal after completion', null, 'Too late', null, null, $actorId), 'invalid_transition', 'A completed plan accepts no goal');
    refuses(fn () => $service->complete($plan, $actorId), 'invalid_transition', 'A completed plan cannot complete twice');

    fwrite(STDOUT, "\nCancellation\n");
    $cancel = $service->createPlan('QA cancelled plan', null, null, null, $actorId);
    $cancelPlan = $repo->findPlan($cancel['id']);
    refuses(fn () => $service->cancel($cancelPlan, 'no', $actorId), 'cancel_reason_required', 'Cancelling a plan needs a reason');
    $service->cancel($cancelPlan, 'The priority changed for this year.', $actorId);
    $cancelPlan = $repo->findPlan($cancel['id']);
    check($cancelPlan['status'] === 'cancelled', 'The plan is cancelled');
    check(str_contains((string) $cancelPlan['cancel_reason'], 'priority'), 'The cancellation reason is kept');
    refuses(fn () => $service->activate($cancelPlan, $actorId), 'invalid_transition', 'A cancelled plan cannot activate');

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
