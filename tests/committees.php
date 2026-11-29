<?php

declare(strict_types=1);

/**
 * The committee layer (REQ-4.5): body, members, meetings and actions.
 *
 * Drives the real repository and service inside a transaction that is always
 * rolled back. It deliberately tries to break:
 *
 *  - a code/name/kind that is not usable;
 *  - two active chairs, a vacant chair, or a chair membership ended by hand;
 *  - a meeting with no chair, an impossible time, a future "held" claim, or no
 *    written minutes;
 *  - an action with no owner, a past or invalid due date, or a link to a
 *    meeting that belongs to another committee or was never held;
 *  - completing an action with no written outcome, or re-opening a closed one;
 *  - deactivating a committee that still has open work;
 *  - every step must reach the audit trail.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\CommitteeRepository;
use App\Services\CommitteeService;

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
$repo = new CommitteeRepository();
$service = new CommitteeService($repo);
$suffix = strtolower(bin2hex(random_bytes(3)));
$code = 'probe-' . $suffix;

$users = $db->query('SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY id LIMIT 3')->fetchAll() ?: [];

fwrite(STDOUT, "Schema\n");
$hasTable = false;
try {
    $db->query('SELECT 1 FROM committees LIMIT 1');
    $db->query('SELECT 1 FROM committee_members LIMIT 1');
    $db->query('SELECT 1 FROM committee_meetings LIMIT 1');
    $db->query('SELECT 1 FROM committee_actions LIMIT 1');
    $hasTable = true;
} catch (Throwable) {
    $hasTable = false;
}
check($hasTable, 'The four committee tables exist');

$db->beginTransaction();

try {
    check(count($users) >= 2, 'At least two active users exist');
    if (count($users) < 3) {
        $roleId = (int) ($db->query('SELECT id FROM roles ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
        $db->prepare(
            'INSERT INTO users (username, password_hash, full_name, role_id, is_active, created_at, updated_at)
             VALUES (:username, :hash, :name, :role, 1, NOW(), NOW())'
        )->execute([
            'username' => 'probe-' . $suffix . '-' . strtolower(bin2hex(random_bytes(2))),
            'hash' => 'probe-not-a-login',
            'name' => 'Probe Committee User',
            'role' => $roleId,
        ]);
        $users[] = ['id' => (int) $db->lastInsertId(), 'full_name' => 'Probe Committee User'];
    }
    $userA = (int) $users[0]['id'];
    $userB = (int) $users[1]['id'];
    $userC = (int) $users[2]['id'];

    // --- Committee validation --------------------------------------------
    fwrite(STDOUT, "\nCommittee\n");
    refuses(fn () => $service->createCommittee('Upper Case', 'A', 'ب', '', 'standing', null), 'code_invalid', 'A code with spaces is refused');
    refuses(fn () => $service->createCommittee('x', 'Probe', 'تجربة', '', 'standing', null), 'code_invalid', 'A one-character code is refused');
    refuses(fn () => $service->createCommittee($code, 'A', 'ب', '', 'standing', null), 'name_invalid', 'A one-character name is refused');
    refuses(fn () => $service->createCommittee($code, 'Probe', 'تجربة', str_repeat('a', 1001), 'standing', null), 'purpose_too_long', 'A 1001-character purpose is refused');
    refuses(fn () => $service->createCommittee($code, 'Probe', 'تجربة', '', 'council', null), 'kind_invalid', 'An unknown kind is refused');

    $committeeId = $service->createCommittee($code, 'Probe Committee', 'لجنة اختبار', 'Probe purpose', 'standing', $userA);
    $committee = $repo->findCommittee($committeeId);
    check($committee !== null, 'A valid committee is created');
    check((string) $committee['code'] === $code, 'The code is stored lowercase');
    check((int) $committee['is_active'] === 1, 'A new committee starts active');
    check($committee['purpose'] === 'Probe purpose', 'The purpose is stored');

    refuses(fn () => $service->createCommittee($code, 'Duplicate', 'مكرر', '', 'standing', null), 'code_taken', 'A duplicate code is refused');

    $service->updateCommittee($committee, $code, 'Probe Committee (edited)', 'لجنة اختبار (معدل)', '', 'ad_hoc', $userA);
    $committee = $repo->findCommittee($committeeId);
    check((string) $committee['name_en'] === 'Probe Committee (edited)', 'The committee can be edited');
    check((string) $committee['kind'] === 'ad_hoc', 'The kind can change');
    check($committee['purpose'] === null, 'An emptied purpose is stored as null');

    // --- Membership -------------------------------------------------------
    fwrite(STDOUT, "\nMembership\n");
    refuses(fn () => $service->addMember($committee, $userA, 'treasurer', null), 'seat_invalid', 'An unknown seat is refused');
    refuses(fn () => $service->addMember($committee, 999999, 'member', null), 'user_not_found', 'An unknown user is refused');

    $chairMember = $service->addMember($committee, $userA, 'chair', $userA);
    check($chairMember > 0, 'A chair is appointed');
    check((string) $repo->activeChair($committeeId)['user_id'] === (string) $userA, 'The active chair is the appointed person');

    refuses(fn () => $service->addMember($committee, $userB, 'chair', null), 'chair_taken', 'A second chair is refused');
    refuses(fn () => $service->addMember($committee, $userA, 'member', null), 'already_member', 'The same person cannot hold two seats');

    $memberB = $service->addMember($committee, $userB, 'member', null);
    $secretaryC = $service->addMember($committee, $userC, 'secretary', null);
    check(count($repo->members($committeeId)) === 3, 'Three members are listed');

    refuses(fn () => $service->endMember($committee, $repo->findMembership($chairMember), null), 'chair_must_be_replaced', 'The chair membership cannot be ended directly');

    $service->endMember($committee, $repo->findMembership($memberB), null);
    check($repo->findMembership($memberB)['ended_at'] !== null, 'An ordinary membership can be ended');
    refuses(fn () => $service->endMember($committee, $repo->findMembership($memberB), null), 'membership_already_ended', 'An ended membership cannot be ended again');

    // A member from another committee cannot be ended through this one.
    $otherCommitteeId = $service->createCommittee('other-' . $suffix, 'Other Committee', 'لجنة أخرى', '', 'standing', null);
    $otherCommittee = $repo->findCommittee($otherCommitteeId);
    $otherMember = $service->addMember($otherCommittee, $userA, 'member', null);
    refuses(fn () => $service->endMember($committee, $repo->findMembership($otherMember), null), 'member_not_in_committee', 'A membership from another committee is refused');

    // --- Chair replacement ------------------------------------------------
    fwrite(STDOUT, "\nChair replacement\n");
    $service->setChair($committee, $userC, $userA);
    check($repo->findMembership($chairMember)['ended_at'] !== null, 'The old chair membership is ended');
    check((int) $repo->activeChair($committeeId)['user_id'] === $userC, 'The new person is the only active chair');
    check((string) $repo->findMembership($secretaryC)['seat'] === 'chair', 'An existing member is promoted rather than duplicated');
    check(count(array_filter($repo->members($committeeId), static fn (array $m): bool => $m['ended_at'] === null && $m['seat'] === 'chair')) === 1, 'Exactly one active chair remains');

    // --- Meetings ---------------------------------------------------------
    fwrite(STDOUT, "\nMeetings\n");
    $noChairId = $service->createCommittee('nochair-' . $suffix, 'No Chair', 'بلا رئيس', '', 'standing', null);
    $noChair = $repo->findCommittee($noChairId);
    refuses(fn () => $service->addMeeting($noChair, date('Y-m-d\TH:i'), '', '', null), 'chair_required', 'A committee with no chair cannot schedule a meeting');
    refuses(fn () => $service->addMeeting($committee, 'not-a-date', '', '', null), 'scheduled_at_invalid', 'An impossible meeting time is refused');
    refuses(fn () => $service->addMeeting($committee, date('Y-m-d\TH:i'), str_repeat('a', 151), '', null), 'location_too_long', 'A 151-character location is refused');
    refuses(fn () => $service->addMeeting($committee, date('Y-m-d\TH:i'), '', str_repeat('a', 2001), null), 'agenda_too_long', 'A 2001-character agenda is refused');

    $pastMeetingId = $service->addMeeting($committee, date('Y-m-d\TH:i', strtotime('-2 days')), 'Room 1', 'Old business', $userA);
    $pastMeeting = $repo->findMeeting($pastMeetingId);
    check((string) $pastMeeting['status'] === 'planned', 'A meeting starts planned');

    refuses(fn () => $service->holdMeeting($committee, $pastMeeting, '', null), 'minutes_required', 'A held meeting needs written minutes');
    $service->holdMeeting($committee, $pastMeeting, 'Present: all. Agreed to proceed.', $userA);
    check((string) $repo->findMeeting($pastMeetingId)['status'] === 'held', 'The meeting is recorded as held');
    refuses(fn () => $service->holdMeeting($committee, $repo->findMeeting($pastMeetingId), 'Again', null), 'meeting_not_planned', 'A held meeting cannot be held twice');
    refuses(fn () => $service->cancelMeeting($committee, $repo->findMeeting($pastMeetingId), null), 'meeting_not_planned', 'A held meeting cannot be cancelled');

    $futureMeetingId = $service->addMeeting($committee, date('Y-m-d\TH:i', strtotime('+2 days')), '', '', null);
    $futureMeeting = $repo->findMeeting($futureMeetingId);
    refuses(fn () => $service->holdMeeting($committee, $futureMeeting, 'Cannot have happened yet.', null), 'meeting_in_future', 'A future meeting cannot be recorded as held');
    $service->cancelMeeting($committee, $futureMeeting, null);
    check((string) $repo->findMeeting($futureMeetingId)['status'] === 'cancelled', 'A planned meeting can be cancelled');

    refuses(fn () => $service->holdMeeting($otherCommittee, $repo->findMeeting($pastMeetingId), 'Minutes', null), 'meeting_not_in_committee', 'A meeting from another committee is refused');

    // --- Actions ----------------------------------------------------------
    fwrite(STDOUT, "\nActions\n");
    $futureDue = date('Y-m-d', strtotime('+7 days'));
    refuses(fn () => $service->addAction($committee, null, '', $userA, $futureDue, null), 'title_invalid', 'An empty action title is refused');
    refuses(fn () => $service->addAction($committee, null, 'Do something', 999999, $futureDue, null), 'owner_not_found', 'An unknown owner is refused');
    refuses(fn () => $service->addAction($committee, null, 'Do something', $userA, '2026-02-30', null), 'due_date_invalid', 'An impossible due date is refused');
    refuses(fn () => $service->addAction($committee, null, 'Do something', $userA, date('Y-m-d', strtotime('-1 day')), null), 'due_date_past', 'A past due date is refused');
    refuses(fn () => $service->addAction($committee, $futureMeetingId, 'From cancelled', $userA, $futureDue, null), 'meeting_not_held', 'An action cannot come from a meeting that was not held');

    $actionId = $service->addAction($committee, $pastMeetingId, 'Publish the minutes', $userB, $futureDue, $userA);
    $action = $repo->findAction($actionId);
    check((string) $action['status'] === 'open', 'An action starts open');
    check((int) $action['meeting_id'] === $pastMeetingId, 'The action is linked to its held meeting');

    refuses(fn () => $service->completeAction($committee, $action, '', null), 'outcome_required', 'Completing an action needs a written outcome');
    $service->completeAction($committee, $action, 'Minutes were published on the noticeboard.', $userA);
    $action = $repo->findAction($actionId);
    check((string) $action['status'] === 'done', 'The action is completed');
    check((string) $action['outcome'] !== '', 'The outcome is stored');
    refuses(fn () => $service->completeAction($committee, $action, 'Again', null), 'action_already_closed', 'A done action cannot be completed again');
    refuses(fn () => $service->cancelAction($committee, $action, null), 'action_already_closed', 'A done action cannot be cancelled');

    $openActionId = $service->addAction($committee, null, 'Tidy the archive', $userC, $futureDue, null);
    $openAction = $repo->findAction($openActionId);
    $service->cancelAction($committee, $openAction, null);
    check((string) $repo->findAction($openActionId)['status'] === 'cancelled', 'An open action can be cancelled');
    refuses(fn () => $service->cancelAction($otherCommittee, $openAction, null), 'action_not_in_committee', 'An action from another committee is refused');

    // --- Deactivation -----------------------------------------------------
    fwrite(STDOUT, "\nDeactivation\n");
    $blockingAction = $service->addAction($committee, null, 'Blocking action', $userA, $futureDue, null);
    refuses(fn () => $service->setCommitteeActive($committee, false, null), 'committee_has_open_actions', 'A committee with open work cannot be deactivated');
    $service->completeAction($committee, $repo->findAction($blockingAction), 'Done.', null);
    $service->setCommitteeActive($committee, false, null);
    check((int) $repo->findCommittee($committeeId)['is_active'] === 0, 'A committee with no open work can be deactivated');
    refuses(fn () => $service->addMember($repo->findCommittee($committeeId), $userB, 'member', null), 'committee_inactive', 'An inactive committee accepts no new member');
    refuses(fn () => $service->addAction($repo->findCommittee($committeeId), null, 'Later', $userA, $futureDue, null), 'committee_inactive', 'An inactive committee accepts no new action');

    // --- Audit trail ------------------------------------------------------
    fwrite(STDOUT, "\nAudit trail\n");
    $stmt = $db->prepare("SELECT action FROM activity_logs WHERE action LIKE 'committee.%' ORDER BY id DESC LIMIT 60");
    $stmt->execute();
    $logged = array_column($stmt->fetchAll(), 'action');
    foreach ([
        'committee.created',
        'committee.updated',
        'committee.member_added',
        'committee.member_ended',
        'committee.chair_set',
        'committee.meeting_scheduled',
        'committee.meeting_held',
        'committee.meeting_cancelled',
        'committee.action_opened',
        'committee.action_completed',
        'committee.action_cancelled',
        'committee.deactivated',
    ] as $expected) {
        check(in_array($expected, $logged, true), 'Audit trail records ' . $expected);
    }
} catch (Throwable $e) {
    check(false, 'The committees suite ran to completion (' . $e->getMessage() . ')');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
