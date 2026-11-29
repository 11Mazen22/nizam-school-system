<?php

declare(strict_types=1);

/**
 * Trips, activities and guardian consent.
 *
 * Runs against the real schema inside a transaction that is always rolled back.
 * The test creates its own learner and guardian records so no school data is
 * touched.
 *
 * What it deliberately tries to break:
 *  - a trip without a real destination, real times or a valid cost;
 *  - inviting an unknown or already-invited learner;
 *  - consent from a guardian who is not linked to that learner;
 *  - a second decision on the same invitation;
 *  - completing before approval, with consent outstanding, or with nobody
 *    consented;
 *  - withdrawal without a reason, and a decision after withdrawal;
 *  - cancelling without a reason;
 *  - adding a participant to a closed trip.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\TripRepository;
use App\Services\TripService;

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
$service = new TripService();
$repo = new TripRepository();
$actorId = (int) ($db->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn() ?: 0);

$db->beginTransaction();
try {
    check($actorId > 0, 'An active officer exists to plan trips');
    $permissions = array_map(
        static fn (array $row): string => (string) $row['code'],
        $db->query("SELECT code FROM permissions WHERE module = 'trips' ORDER BY code")->fetchAll()
    );
    check(count($permissions) === 3, '3 trip permissions are registered');
    $_SESSION['user_id'] = $actorId;
    $_SESSION['permissions'] = $permissions;

    $students = (int) $db->query('SELECT COUNT(*) FROM students')->fetchColumn();
    check($students >= 1, 'The test database has at least one learner');
    $yearId = (int) ($db->query('SELECT id FROM academic_years WHERE is_active = 1 LIMIT 1')->fetchColumn() ?: 0);
    $gradeId = (int) ($db->query('SELECT id FROM grades ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
    check($yearId > 0 && $gradeId > 0, 'An active year and a grade exist to enrol the test learners');

    fwrite(STDOUT, "\nPlanning\n");
    $start = date('Y-m-d\TH:i', strtotime('+14 days 08:00'));
    $end = date('Y-m-d\TH:i', strtotime('+14 days 15:00'));
    refuses(fn () => $service->create('Hi', 'Museum', null, $start, $end, null, $actorId, $actorId), 'title_required', 'A too-short title is refused');
    refuses(fn () => $service->create('Grade 5 museum visit', '', null, $start, $end, null, $actorId, $actorId), 'destination_required', 'A blank destination is refused');
    refuses(fn () => $service->create('Grade 5 museum visit', 'Museum', null, 'not-a-date', $end, null, $actorId, $actorId), 'invalid_date', 'An invalid start is refused');
    refuses(fn () => $service->create('Grade 5 museum visit', 'Museum', null, $end, $start, null, $actorId, $actorId), 'end_before_start', 'An end before the start is refused');
    refuses(fn () => $service->create('Grade 5 museum visit', 'Museum', null, $start, $end, 'free', $actorId, $actorId), 'invalid_cost', 'A non-numeric cost is refused');
    refuses(fn () => $service->create('Grade 5 museum visit', 'Museum', null, $start, $end, '-5', $actorId, $actorId), 'invalid_cost', 'A negative cost is refused');

    $created = $service->create(
        'Grade 5 museum visit',
        'National Museum',
        'A guided history visit for the Grade 5 unit.',
        $start,
        $end,
        '25.00',
        null,
        $actorId
    );
    $tripId = $created['id'];
    check((bool) preg_match('/^TR-\d{4}-\d{4}$/', $created['reference']), 'The trip reference follows TR-YYYY-NNNN [' . $created['reference'] . ']');
    $trip = $repo->find($tripId);
    check($trip !== null, 'The trip is stored');
    check((string) $trip['status'] === 'planned', 'A new trip starts planned');
    check((int) $trip['created_by'] === $actorId, 'The planner is recorded');
    check((int) $trip['lead_user_id'] === $actorId, 'The planner leads the trip when no other lead is given');
    check((float) $trip['cost_per_student'] === 25.0, 'The cost per learner is stored');
    check($trip['approved_at'] === null, 'A new trip has no approval date');

    fwrite(STDOUT, "\nInvitations\n");
    // Two real learners with a linked guardian each.
    $studentSql = 'INSERT INTO students (student_code, full_name, gender, date_of_birth, religion, status, created_at, updated_at)
                   VALUES (:code, :name, :gender, :dob, :religion, :status, :created, :updated)';
    $studentStmt = $db->prepare($studentSql);
    $codes = ['QA-TRIP-A-' . random_int(1000, 9999), 'QA-TRIP-B-' . random_int(1000, 9999)];
    $studentIds = [];
    foreach (['Amal QA Trip', 'Bassel QA Trip'] as $index => $name) {
        $studentStmt->execute([
            'code' => $codes[$index],
            'name' => $name,
            'gender' => $index === 0 ? 'f' : 'm',
            'dob' => '2014-05-0' . ($index + 1),
            'religion' => 'muslim',
            'status' => 'active',
            'created' => date('Y-m-d H:i:s'),
            'updated' => date('Y-m-d H:i:s'),
        ]);
        $studentIds[] = (int) $db->lastInsertId();
    }
    $enroll = $db->prepare('INSERT INTO student_enrollments (student_id, academic_year_id, grade_id, class_id, enrollment_date, status)
                            VALUES (:student, :year, :grade, NULL, :date, :status)');
    foreach ($studentIds as $studentId) {
        $enroll->execute([
            'student' => $studentId,
            'year' => $yearId,
            'grade' => $gradeId,
            'date' => date('Y-m-d'),
            'status' => 'active',
        ]);
    }
    $guardianStmt = $db->prepare('INSERT INTO guardians (full_name, phone, relationship_type, created_at, updated_at)
                                  VALUES (:name, :phone, :rel, :created, :updated)');
    $guardianIds = [];
    foreach (['QA Guardian Amal', 'QA Guardian Bassel'] as $index => $name) {
        $guardianStmt->execute([
            'name' => $name,
            'phone' => '0100000' . random_int(1000, 9999),
            'rel' => 'father',
            'created' => date('Y-m-d H:i:s'),
            'updated' => date('Y-m-d H:i:s'),
        ]);
        $guardianIds[] = (int) $db->lastInsertId();
    }
    $link = $db->prepare('INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, created_at)
                          VALUES (:student, :guardian, :rel, 1, :created)');
    foreach ($studentIds as $index => $studentId) {
        $link->execute([
            'student' => $studentId,
            'guardian' => $guardianIds[$index],
            'rel' => 'father',
            'created' => date('Y-m-d H:i:s'),
        ]);
    }
    // A third learner with no linked guardian, to prove the refusal.
    $studentStmt->execute([
        'code' => 'QA-TRIP-C-' . random_int(1000, 9999),
        'name' => 'Careem QA Trip',
        'gender' => 'm',
        'dob' => '2014-05-03',
        'religion' => 'muslim',
        'status' => 'active',
        'created' => date('Y-m-d H:i:s'),
        'updated' => date('Y-m-d H:i:s'),
    ]);
    $studentIds[] = (int) $db->lastInsertId();
    $enroll->execute([
        'student' => $studentIds[2],
        'year' => $yearId,
        'grade' => $gradeId,
        'date' => date('Y-m-d'),
        'status' => 'active',
    ]);

    refuses(fn () => $service->addParticipant($trip, 'NO-SUCH-CODE', null, $actorId), 'unknown_student', 'An unknown learner code is refused');
    refuses(fn () => $service->addParticipant($trip, '', null, $actorId), 'student_required', 'A blank learner code is refused');
    refuses(fn () => $service->addParticipant($trip, $codes[0], str_repeat('x', 1001), $actorId), 'field_too_long', 'An over-long medical note is refused');

    $first = $service->addParticipant($trip, $codes[0], 'Asthma inhaler in the school bag.', $actorId);
    $second = $service->addParticipant($trip, $codes[1], null, $actorId);
    $third = $service->addParticipant($trip, $db->query('SELECT student_code FROM students WHERE id = ' . $studentIds[2])->fetchColumn(), null, $actorId);
    refuses(fn () => $service->addParticipant($trip, $codes[0], null, $actorId), 'already_invited', 'The same learner cannot be invited twice');

    $participants = $repo->participants($tripId);
    check(count($participants) === 3, 'Three participants are listed');
    $byStudent = [];
    foreach ($participants as $row) {
        $byStudent[(int) $row['student_id']] = $row;
    }
    check((string) $byStudent[$studentIds[0]]['status'] === 'invited', 'A new participant starts invited');
    check((string) $byStudent[$studentIds[0]]['medical_note'] === 'Asthma inhaler in the school bag.', 'The medical note is kept');
    check(count($repo->guardiansForStudents($studentIds)) >= 2, 'Linked guardians resolve for the invited learners');

    fwrite(STDOUT, "\nConsent\n");
    $firstRow = $byStudent[$studentIds[0]];
    refuses(fn () => $service->recordDecision($firstRow, 'consented', null, null, $actorId), 'guardian_required', 'A decision without a guardian is refused');
    refuses(fn () => $service->recordDecision($firstRow, 'consented', $guardianIds[1], null, $actorId), 'guardian_not_linked', 'A guardian from another family is refused');
    refuses(fn () => $service->recordDecision($firstRow, 'maybe', $guardianIds[0], null, $actorId), 'invalid_decision', 'An invented decision is refused');
    refuses(fn () => $service->recordDecision($firstRow, 'consented', $guardianIds[0], str_repeat('n', 501), $actorId), 'field_too_long', 'An over-long decision note is refused');

    $service->recordDecision($firstRow, 'consented', $guardianIds[0], 'Happy to attend.', $actorId);
    $participants = $repo->participants($tripId);
    $byStudent = [];
    foreach ($participants as $row) {
        $byStudent[(int) $row['student_id']] = $row;
    }
    check((string) $byStudent[$studentIds[0]]['status'] === 'consented', 'The consent is recorded');
    check((int) $byStudent[$studentIds[0]]['guardian_id'] === $guardianIds[0], 'The consenting guardian is recorded');
    check((int) $byStudent[$studentIds[0]]['decided_by'] === $actorId, 'The officer who recorded the decision is kept');
    check($byStudent[$studentIds[0]]['decided_at'] !== null, 'The decision time is recorded');
    check($byStudent[$studentIds[0]]['guardian_name'] === 'QA Guardian Amal', 'The guardian name resolves for the sheet');
    refuses(fn () => $service->recordDecision($byStudent[$studentIds[0]], 'declined', $guardianIds[0], null, $actorId), 'invalid_transition', 'A second decision on the same invitation is refused');

    fwrite(STDOUT, "\nApproval and completion\n");
    refuses(fn () => $service->complete($trip, $actorId), 'invalid_transition', 'A planned trip cannot complete before approval');
    $service->approve($trip, $actorId);
    $trip = $repo->find($tripId);
    check((string) $trip['status'] === 'approved', 'The trip is approved');
    check((int) $trip['approved_by'] === $actorId, 'The approver is recorded');
    check($trip['approved_at'] !== null, 'The approval time is recorded');
    refuses(fn () => $service->approve($trip, $actorId), 'invalid_transition', 'An approved trip cannot be approved twice');

    refuses(fn () => $service->complete($trip, $actorId), 'consent_outstanding', 'Completion is refused while a participant has not responded');

    $service->recordDecision($byStudent[$studentIds[1]], 'declined', $guardianIds[1], 'Away that day.', $actorId);
    $trip = $repo->find($tripId);
    check((int) $trip['declined_count'] === 1, 'The decline is counted');
    check((int) $trip['pending_count'] === 1, 'Only the learner without a guardian is still pending');

    $service->withdraw($byStudent[$studentIds[2]], 'Family asked not to attend.', $actorId);
    $participants = $repo->participants($tripId);
    $byStudent = [];
    foreach ($participants as $row) {
        $byStudent[(int) $row['student_id']] = $row;
    }
    check((string) $byStudent[$studentIds[2]]['status'] === 'withdrawn', 'The participant is withdrawn');
    check((string) $byStudent[$studentIds[2]]['withdrawal_reason'] === 'Family asked not to attend.', 'The withdrawal reason is kept');
    check((int) $repo->find($tripId)['pending_count'] === 0, 'No participant is left pending');
    refuses(fn () => $service->recordDecision($byStudent[$studentIds[2]], 'consented', $guardianIds[0], null, $actorId), 'invalid_transition', 'A withdrawn participant cannot decide');

    fwrite(STDOUT, "\nNo consent\n");
    $other = $service->create('Grade 6 library visit', 'Public Library', null, $start, $end, null, null, $actorId);
    $otherTrip = $repo->find($other['id']);
    $service->addParticipant($otherTrip, $codes[1], null, $actorId);
    $service->approve($otherTrip, $actorId);
    $otherTrip = $repo->find($other['id']);
    $otherParticipants = $repo->participants((int) $other['id']);
    $service->recordDecision($otherParticipants[0], 'declined', $guardianIds[1], null, $actorId);
    refuses(fn () => $service->complete($otherTrip, $actorId), 'no_consented_participant', 'A trip with no consented participant cannot complete');

    $noOne = $service->create('Grade 7 garden visit', 'Botanical Garden', null, $start, $end, null, null, $actorId);
    $noOneTrip = $repo->find($noOne['id']);
    $service->approve($noOneTrip, $actorId);
    refuses(fn () => $service->complete($repo->find($noOne['id']), $actorId), 'participants_required', 'A trip with no participants cannot complete');

    fwrite(STDOUT, "\nCompletion and cancellation\n");
    $service->complete($trip, $actorId);
    $trip = $repo->find($tripId);
    check((string) $trip['status'] === 'completed', 'The trip completes once every participant responded and one consented');
    check((int) $trip['completed_by'] === $actorId, 'The officer who completed the trip is recorded');
    check($trip['completed_at'] !== null, 'The completion time is recorded');
    refuses(fn () => $service->cancel($trip, 'Too late now.', $actorId), 'invalid_transition', 'A completed trip cannot be cancelled');
    refuses(fn () => $service->addParticipant($trip, $codes[0], null, $actorId), 'trip_closed', 'A participant cannot be added to a closed trip');

    refuses(fn () => $service->cancel($otherTrip, '', $actorId), 'reason_required', 'Cancellation without a reason is refused');
    refuses(fn () => $service->cancel($otherTrip, 'No', $actorId), 'reason_required', 'A too-short cancellation reason is refused');
    $service->cancel($otherTrip, 'Transport could not be arranged.', $actorId);
    $otherTrip = $repo->find($other['id']);
    check((string) $otherTrip['status'] === 'cancelled', 'The trip is cancelled');
    check((string) $otherTrip['cancellation_reason'] === 'Transport could not be arranged.', 'The cancellation reason is kept');
    check((int) $otherTrip['cancelled_by'] === $actorId, 'The cancelling officer is recorded');
    refuses(fn () => $service->approve($otherTrip, $actorId), 'invalid_transition', 'A cancelled trip cannot be approved');

    fwrite(STDOUT, "\nWithdrawal rules\n");
    $service->addParticipant($noOneTrip, $codes[0], null, $actorId);
    $freshParticipants = $repo->participants((int) $noOne['id']);
    refuses(fn () => $service->withdraw($freshParticipants[0], '', $actorId), 'reason_required', 'Withdrawal without a reason is refused');
    $service->withdraw($freshParticipants[0], 'Learner moved to another school.', $actorId);
    check((string) $repo->participants((int) $noOne['id'])[0]['status'] === 'withdrawn', 'The withdrawal is stored');

    fwrite(STDOUT, "\nRegister\n");
    $summary = $repo->summary();
    check($summary['completed'] >= 1 && $summary['cancelled'] >= 1, 'The summary counts completed and cancelled trips');
    $page = $repo->paginate(['q' => 'QA', 'status' => ''], 1, 50);
    check($page['page'] === 1 && $page['pages'] >= 1, 'The register paginates without error');
    $filtered = $repo->paginate(['q' => 'National Museum', 'status' => 'completed'], 1, 50);
    check($filtered['total'] >= 1, 'The register filters by search term and status');
    try {
        $_SESSION['permissions'] = [];
        $service->approve($noOneTrip, $actorId);
        check(false, 'Approval without trips.approve is refused (nothing was refused)');
    } catch (RuntimeException $e) {
        check($e->getMessage() === 'forbidden', 'Approval without trips.approve is refused [forbidden]');
    }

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
