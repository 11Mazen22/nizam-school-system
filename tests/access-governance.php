<?php

declare(strict_types=1);

/**
 * Access reviews and offboarding.
 *
 * The test drives the same services the controllers use, inside a transaction
 * that is always rolled back.
 *
 * What it deliberately tries to break:
 *  - a review cannot start without a title or with an unknown scope;
 *  - every active account starts undecided, and a review cannot complete while
 *    one remains undecided;
 *  - a decision other than "keep" needs a reason; "keep" does not;
 *  - completing a review opens an offboarding case for each offboard decision;
 *  - offboarding refuses a short reason, an unknown user, an inactive account,
 *    a duplicate open case and an impossible date;
 *  - the three access items can never be ticked by hand;
 *  - completion is refused until the human tasks are done, then performs the
 *    revocation: account disabled, session epoch raised, MFA cleared, password
 *    change forced;
 *  - cancellation needs a reason, keeps the reason, never reactivates, and
 *    leaves the person eligible for a future case.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\AccessGovernanceRepository;
use App\Services\AccessReviewService;
use App\Services\OffboardingService;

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
$reviews = new AccessReviewService();
$offboarding = new OffboardingService();
$repo = new AccessGovernanceRepository();
$actorId = (int) ($db->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
$roleId = (int) ($db->query('SELECT role_id FROM users WHERE id = ' . $actorId)->fetchColumn() ?: 0);

$db->beginTransaction();
try {
    // The test creates its own subjects so the proof does not depend on who
    // else happens to be in the development database.
    $makeUser = static function (string $username, string $name) use ($db, $roleId): int {
        $stmt = $db->prepare(
            'INSERT INTO users (username, password_hash, full_name, role_id, is_active)
             VALUES (:username, :hash, :name, :role, 1)'
        );
        $stmt->execute([
            'username' => $username,
            'hash' => password_hash('Fixture!2026', PASSWORD_BCRYPT),
            'name' => $name,
            'role' => $roleId,
        ]);

        return (int) $db->lastInsertId();
    };
    $targetId = $makeUser('qa_review_target', 'QA Review Target');
    $secondId = $makeUser('qa_leaver_cancelled', 'QA Leaver Cancelled');
    $thirdId = $makeUser('qa_leaver_completed', 'QA Leaver Completed');

    check($actorId > 0 && $targetId > 0, 'Active accounts exist for the review');

    fwrite(STDOUT, "\nAccess review\n");
    refuses(
        fn () => $reviews->start('QA', 'all', $actorId),
        'title_required',
        'A title shorter than five characters is refused'
    );
    refuses(
        fn () => $reviews->start('QA quarterly review', 'everything', $actorId),
        'invalid_scope',
        'An unknown scope is refused'
    );

    $review = $reviews->start('QA quarterly access review', 'all', $actorId, 'Prepared by the test.');
    $record = $repo->findReview($review['id']);
    check($record !== null, 'The review is stored');
    check((bool) preg_match('/^AR-\d{4}-\d{5}$/', (string) $record['reference']), 'The reference follows AR-YYYY-NNNNN [' . $record['reference'] . ']');
    check($record['status'] === 'draft', 'A new review is in progress');
    check($review['accounts'] >= 2, 'The review snapshotted every active account');
    $decisions = $repo->decisions($review['id']);
    check(count($decisions) === $review['accounts'], 'One decision row exists per account');
    check(count(array_filter($decisions, fn ($d) => (string) $d['decision'] === 'pending')) === $review['accounts'], 'Every account starts undecided');
    check((int) $record['started_by'] === $actorId, 'The starter is recorded');

    refuses(
        fn () => $reviews->decide($record, $targetId, 'pending', '', $actorId),
        'invalid_decision',
        'A decision of pending is refused'
    );
    refuses(
        fn () => $reviews->decide($record, $targetId, 'suspend', '', $actorId),
        'reason_required',
        'A suspend decision without a reason is refused'
    );
    refuses(
        fn () => $reviews->decide($record, 999999, 'keep', '', $actorId),
        'unknown_account',
        'A decision for an account outside the review is refused'
    );
    refuses(
        fn () => $reviews->complete($record, $actorId),
        'decisions_pending',
        'The review cannot complete while accounts are undecided'
    );

    $reviews->decide($record, $targetId, 'offboard', 'QA suite: the account is being retired.', $actorId);
    $targetDecision = $repo->decision($review['id'], $targetId);
    check($targetDecision['decision'] === 'offboard', 'The offboard decision is stored');
    check((int) $targetDecision['decided_by'] === $actorId, 'The decider is recorded');

    foreach ($repo->decisions($review['id']) as $row) {
        if ((string) $row['decision'] === 'pending') {
            $reviews->decide($record, (int) $row['user_id'], 'keep', '', $actorId);
        }
    }
    check($repo->pendingCount($review['id']) === 0, 'Every account now has a decision');

    $result = $reviews->complete($record, $actorId);
    $record = $repo->findReview($review['id']);
    check($record['status'] === 'completed', 'The review is completed');
    check($record['completed_at'] !== null, 'The completion time is recorded');
    check($result['offboarding'] >= 1, 'Completing the review opened an offboarding case');
    $caseRow = $db->query(
        'SELECT * FROM offboarding_cases WHERE review_id = ' . (int) $review['id'] . " AND status = 'open' LIMIT 1"
    )->fetch();
    check($caseRow !== false, 'The offboarding case is linked to the review');
    check((int) $caseRow['user_id'] === $targetId, 'The case names the offboarded account');
    check((bool) preg_match('/^OB-\d{4}-\d{5}$/', (string) $caseRow['reference']), 'The case reference follows OB-YYYY-NNNNN [' . $caseRow['reference'] . ']');
    refuses(
        fn () => $reviews->decide($record, $targetId, 'keep', '', $actorId),
        'invalid_transition',
        'A completed review accepts no more decisions'
    );
    refuses(
        fn () => $reviews->complete($record, $actorId),
        'invalid_transition',
        'A completed review cannot be completed twice'
    );

    fwrite(STDOUT, "\nOffboarding\n");
    $secondUser = $repo->user($secondId);
    check($secondUser !== null, 'A second active account exists for the cancellation path');

    refuses(
        fn () => $offboarding->open($secondId, 'bye', null, null, $actorId),
        'reason_required',
        'A reason shorter than five characters is refused'
    );
    refuses(
        fn () => $offboarding->open(999999, 'QA suite leaver reason.', null, null, $actorId),
        'unknown_user',
        'An unknown person is refused'
    );
    refuses(
        fn () => $offboarding->open($secondId, 'QA suite leaver reason.', '2026-02-30', null, $actorId),
        'invalid_date',
        'An impossible last working day is refused'
    );

    $case = $offboarding->open($thirdId, 'QA suite: contract ended.', '2026-12-31', null, $actorId);
    $caseRecord = $repo->findCase($case['id']);
    check($caseRecord['status'] === 'open', 'A new offboarding case is open');
    check((string) $caseRecord['last_working_day'] === '2026-12-31', 'The last working day is stored');
    $tasks = $repo->tasks($case['id']);
    check(count($tasks) === count(OffboardingService::TASKS), 'Every checklist item exists');
    check(count(array_filter($tasks, fn ($t) => (int) $t['is_done'] === 1)) === 0, 'No item starts done');

    refuses(
        fn () => $offboarding->open($thirdId, 'QA suite duplicate case.', null, null, $actorId),
        'open_case_exists',
        'A second open case for the same person is refused'
    );
    refuses(
        fn () => $offboarding->tick($caseRecord, 'access_suspended', true, null, $actorId),
        'automatic_task',
        'An access item cannot be ticked by hand'
    );
    refuses(
        fn () => $offboarding->tick($caseRecord, 'made_up', true, null, $actorId),
        'unknown_task',
        'An unknown checklist item is refused'
    );
    refuses(
        fn () => $offboarding->complete($caseRecord, $actorId),
        'checklist_incomplete',
        'Completion is refused while human tasks remain'
    );

    $offboarding->tick($caseRecord, 'handover', true, 'Handed over to the deputy.', $actorId);
    $offboarding->tick($caseRecord, 'assets_returned', true, 'Laptop and badge returned.', $actorId);
    $offboarding->tick($caseRecord, 'data_transferred', true, null, $actorId);
    $doneTasks = array_filter($repo->tasks($case['id']), fn ($t) => (int) $t['is_done'] === 1);
    check(count($doneTasks) === 3, 'The three human items are ticked');

    $before = $repo->user($thirdId);
    $offboarding->complete($caseRecord, $actorId);
    $after = $repo->user($thirdId);
    $caseRecord = $repo->findCase($case['id']);
    check($caseRecord['status'] === 'completed', 'The case is completed');
    check($caseRecord['completed_at'] !== null, 'The completion time is recorded');
    check((int) $after['is_active'] === 0, 'The account is disabled');
    check((int) $after['session_epoch'] === (int) $before['session_epoch'] + 1, 'The session epoch is raised, ending live sessions');
    check($after['mfa_secret'] === null && $after['mfa_enabled_at'] === null, 'Two-step verification is cleared');
    check((int) $after['must_change_password'] === 1, 'A password change is forced for any re-enable');
    $finalTasks = [];
    foreach ($repo->tasks($case['id']) as $task) {
        $finalTasks[(string) $task['task_key']] = (int) $task['is_done'];
    }
    foreach (OffboardingService::AUTOMATIC_TASKS as $key) {
        check(($finalTasks[$key] ?? 0) === 1, 'Completion records the access item ' . $key);
    }
    refuses(
        fn () => $offboarding->complete($caseRecord, $actorId),
        'invalid_transition',
        'A completed case cannot be completed twice'
    );
    refuses(
        fn () => $offboarding->tick($caseRecord, 'handover', false, null, $actorId),
        'invalid_transition',
        'A completed case accepts no checklist changes'
    );
    refuses(
        fn () => $offboarding->open($thirdId, 'QA suite after revocation.', null, null, $actorId),
        'already_inactive',
        'A disabled account cannot be offboarded again'
    );

    fwrite(STDOUT, "\nCancellation\n");
    $cancelCase = $offboarding->open($secondId, 'QA suite cancelled departure.', null, null, $actorId);
    refuses(
        fn () => $offboarding->cancel($repo->findCase($cancelCase['id']), 'no', $actorId),
        'cancel_reason_required',
        'A cancellation reason shorter than five characters is refused'
    );
    $offboarding->cancel($repo->findCase($cancelCase['id']), 'The departure was postponed.', $actorId);
    $cancelled = $repo->findCase($cancelCase['id']);
    check($cancelled['status'] === 'cancelled', 'The case is cancelled');
    check(str_contains((string) $cancelled['cancel_reason'], 'postponed'), 'The cancellation reason is kept');
    check((int) $repo->user($secondId)['is_active'] === 1, 'Cancelling does not deactivate the account');
    $again = $offboarding->open($secondId, 'QA suite new departure date.', null, null, $actorId);
    check($again['id'] > 0, 'A cancelled person can be offboarded later');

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
