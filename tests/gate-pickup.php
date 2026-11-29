<?php

declare(strict_types=1);

/**
 * Gate and pickup authorization: the refusal paths are the feature.
 *
 * A school is judged by what happens when the wrong person arrives. This test
 * therefore spends most of its assertions on refusals: an expired
 * authorization, a revoked one, one belonging to another learner, a guardian
 * without the pickup permission, a restricted learner, a second departure on
 * the same day, and an "exceptional" release attempted by someone who is not
 * allowed to approve one or without a written reason.
 *
 * Everything runs inside a transaction and is rolled back.
 */
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Repositories\GateRepository;
use App\Services\GateService;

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
$service = new GateService();
$repo = new GateRepository();

$yearId = (int) ($db->query('SELECT id FROM academic_years ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
$actorId = (int) ($db->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
$student = $db->query(
    "SELECT s.id, se.class_id FROM students s
     JOIN student_enrollments se ON se.student_id = s.id AND se.status = 'active'
     WHERE s.status = 'active' ORDER BY s.id LIMIT 1"
)->fetch();

$db->beginTransaction();
try {
    check($yearId > 0 && $actorId > 0 && $student !== false, 'Fixtures: an active year, a staff account and an enrolled learner');
    if ($student === false) {
        throw new RuntimeException('no enrolled learner to test with');
    }
    $studentId = (int) $student['id'];
    $classId = (int) $student['class_id'];
    $today = date('Y-m-d');

    // A second learner, to prove an authorization cannot be borrowed.
    $otherId = (int) ($db->query(
        "SELECT s.id FROM students s WHERE s.status = 'active' AND s.id <> {$studentId} ORDER BY s.id LIMIT 1"
    )->fetchColumn() ?: 0);

    fwrite(STDOUT, "\nAuthorizations\n");
    refuses(
        fn () => $service->addAuthorization($studentId, ['person_name' => 'Al', 'relationship' => 'uncle', 'effective_from' => $today], $actorId),
        'invalid_person_name',
        'A person name shorter than three characters is refused'
    );
    refuses(
        fn () => $service->addAuthorization($studentId, ['person_name' => 'QA Uncle', 'relationship' => 'uncle', 'effective_from' => 'not-a-date'], $actorId),
        'invalid_effective_from',
        'An invalid start date is refused'
    );
    refuses(
        fn () => $service->addAuthorization($studentId, [
            'person_name' => 'QA Uncle', 'relationship' => 'uncle',
            'effective_from' => '2026-05-10', 'effective_to' => '2026-05-01',
        ], $actorId),
        'invalid_effective_range',
        'An end date before the start date is refused'
    );

    $uncle = $service->addAuthorization($studentId, [
        'person_name' => 'QA Uncle',
        'relationship' => 'uncle',
        'id_document' => 'QA-DOC-1',
        'phone' => '0500000003',
        'effective_from' => $today,
    ], $actorId);
    check($uncle['id'] > 0, 'A valid authorization is recorded');
    refuses(
        fn () => $service->addAuthorization($studentId, [
            'person_name' => 'QA Uncle', 'relationship' => 'uncle',
            'id_document' => 'QA-DOC-1', 'effective_from' => $today,
        ], $actorId),
        'duplicate_authorization',
        'The same person cannot be authorized twice for one learner'
    );

    $expired = $service->addAuthorization($studentId, [
        'person_name' => 'QA Former Driver',
        'relationship' => 'driver',
        'effective_from' => '2025-01-01',
        'effective_to' => '2025-12-31',
    ], $actorId);
    $future = $service->addAuthorization($studentId, [
        'person_name' => 'QA Next Term',
        'relationship' => 'aunt',
        'effective_from' => date('Y-m-d', strtotime('+30 days')),
    ], $actorId);
    $revoked = $service->addAuthorization($studentId, [
        'person_name' => 'QA Revoked Person',
        'relationship' => 'family friend',
        'effective_from' => $today,
    ], $actorId);

    refuses(
        fn () => $service->revokeAuthorization($revoked['id'], 'ab', $actorId),
        'revoke_reason_required',
        'Revoking without a reason is refused'
    );
    $service->revokeAuthorization($revoked['id'], 'No longer known to the family', $actorId);
    $record = $repo->findAuthorization($revoked['id']);
    check((int) $record['is_active'] === 0 && $record['revoked_at'] !== null, 'Revocation takes effect immediately');
    refuses(
        fn () => $service->revokeAuthorization($revoked['id'], 'Again please', $actorId),
        'already_revoked',
        'An authorization cannot be revoked twice'
    );

    fwrite(STDOUT, "\nRelease: authorized, guardian, refused\n");
    refuses(
        fn () => $service->release($studentId, ['basis' => 'authorization', 'authorization_id' => $expired['id']], $actorId, false, $yearId),
        'expired_authorization',
        'An expired authorization cannot release the learner'
    );
    refuses(
        fn () => $service->release($studentId, ['basis' => 'authorization', 'authorization_id' => $future['id']], $actorId, false, $yearId),
        'expired_authorization',
        'A not-yet-effective authorization cannot release the learner'
    );
    refuses(
        fn () => $service->release($studentId, ['basis' => 'authorization', 'authorization_id' => $revoked['id']], $actorId, false, $yearId),
        'revoked_authorization',
        'A revoked authorization cannot release the learner'
    );
    if ($otherId > 0) {
        $borrowed = $service->addAuthorization($otherId, [
            'person_name' => 'QA Other Family', 'relationship' => 'father',
            'id_document' => 'QA-DOC-2', 'effective_from' => $today,
        ], $actorId);
        refuses(
            fn () => $service->release($studentId, ['basis' => 'authorization', 'authorization_id' => $borrowed['id']], $actorId, false, $yearId),
            'invalid_authorization',
            "Another learner's authorization cannot release this learner"
        );
    }
    refuses(
        fn () => $service->release($studentId, ['basis' => 'exceptional', 'released_to_name' => 'QA Stranger', 'reason' => 'because I said so'], $actorId, false, $yearId),
        'override_forbidden',
        'An exceptional release is refused for a user without pickup.manage'
    );

    $guardianId = 0;
    $blockedGuardianId = 0;
    if ($otherId > 0) {
        $db->prepare("INSERT INTO guardians (full_name, phone, relationship_type, created_at, updated_at) VALUES ('QA Gate Guardian', '0500000004', 'father', NOW(), NOW())")->execute();
        $guardianId = (int) $db->lastInsertId();
        $db->prepare("INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, is_emergency, can_pickup, receives_reports, created_at) VALUES (:s, :g, 'father', 1, 1, 1, 1, NOW())")
            ->execute(['s' => $studentId, 'g' => $guardianId]);

        $db->prepare("INSERT INTO guardians (full_name, phone, relationship_type, created_at, updated_at) VALUES ('QA Blocked Guardian', '0500000005', 'other', NOW(), NOW())")->execute();
        $blockedGuardianId = (int) $db->lastInsertId();
        $db->prepare("INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, is_emergency, can_pickup, receives_reports, created_at) VALUES (:s, :g, 'other', 0, 0, 0, 0, NOW())")
            ->execute(['s' => $studentId, 'g' => $blockedGuardianId]);
    }
    check($guardianId > 0 && $blockedGuardianId > 0, 'Two guardians are linked, one permitted to collect and one not');
    refuses(
        fn () => $service->release($studentId, ['basis' => 'guardian', 'guardian_id' => $blockedGuardianId], $actorId, false, $yearId),
        'guardian_not_permitted',
        'A linked guardian without pickup permission is refused'
    );

    // Attendance for today, so the departure can be tied to it.
    $db->prepare(
        'INSERT INTO attendance_records (academic_year_id, class_id, student_id, record_date, status, recorded_by, created_at, updated_at)
         VALUES (:y, :c, :s, :d, \'present\', :u, NOW(), NOW())'
    )->execute(['y' => $yearId, 'c' => $classId, 's' => $studentId, 'd' => $today, 'u' => $actorId]);

    $release = $service->release($studentId, [
        'basis' => 'authorization',
        'authorization_id' => $uncle['id'],
        'notes' => 'Collected at the end of the club.',
    ], $actorId, false, $yearId);
    check($release['basis'] === 'authorization', 'An authorization inside its window releases the learner');
    $departures = $repo->departuresForStudent($studentId);
    check(count($departures) === 1, 'Exactly one departure is recorded');
    check($departures[0]['released_to_name'] === 'QA Uncle', 'The departure names the authorized person');
    check((int) $departures[0]['pickup_authorization_id'] === $uncle['id'], 'The departure keeps the authorization it used');
    check((int) $departures[0]['gate_staff_id'] === $actorId, 'The departure records the staff member');
    check($departures[0]['attendance_record_id'] !== null, "The departure is tied to the day's attendance record");

    refuses(
        fn () => $service->release($studentId, ['basis' => 'authorization', 'authorization_id' => $uncle['id']], $actorId, false, $yearId),
        'already_released',
        'A second departure on the same day is refused'
    );
    refuses(
        fn () => $service->release($studentId, ['basis' => 'exceptional', 'released_to_name' => 'QA Stranger', 'reason' => 'too short'], $actorId, true, $yearId),
        'override_reason_required',
        'An exceptional release without a real reason is refused'
    );
    $second = $service->release($studentId, [
        'basis' => 'exceptional',
        'released_to_name' => 'QA Verified Emergency Contact',
        'relationship' => 'neighbour',
        'reason' => 'Mother called the office: family emergency, identity verified by the deputy.',
    ], $actorId, true, $yearId);
    check($second['basis'] === 'exceptional', 'A documented exceptional release is accepted');
    check(count($repo->departuresForStudent($studentId)) === 2, 'Both departures are kept, none overwritten');

    fwrite(STDOUT, "\nConfidentiality and restrictions\n");
    refuses(
        fn () => $service->setRestriction($studentId, true, '', null, null, $actorId),
        'restriction_note_required',
        'A restriction without a confidential note is refused'
    );

    $service->setRestriction($studentId, true, 'Court order 2026/1432: father excluded from collection.', $today, date('Y-m-d', strtotime('+90 days')), $actorId);
    $asGate = $service->restriction($studentId, false);
    $asOffice = $service->restriction($studentId, true);
    check((int) $asGate['is_restricted'] === 1, 'The restriction flag is visible to the gate');
    check($asGate['note'] === null, 'The confidential note is NOT returned to a gate-only reader');
    check($asOffice['note'] !== null && str_contains((string) $asOffice['note'], '1432'), 'The confidential note is returned only to pickup.manage');

    refuses(
        fn () => $service->release($studentId, ['basis' => 'authorization', 'authorization_id' => $uncle['id']], $actorId, true, $yearId),
        'restricted_student',
        'A restricted learner is not released on an authorization'
    );
    refuses(
        fn () => $service->release($studentId, ['basis' => 'guardian', 'guardian_id' => $guardianId], $actorId, true, $yearId),
        'restricted_student',
        'A restricted learner is not released to a guardian either'
    );

    $approved = $service->release($studentId, [
        'basis' => 'exceptional',
        'released_to_name' => 'QA Mother (order-holder)',
        'relationship' => 'mother',
        'reason' => 'Order-holder collected in person; office confirmed the identity and the order.',
    ], $actorId, true, $yearId);
    check($approved['basis'] === 'exceptional', 'Only a documented exceptional approval releases a restricted learner');
    check(count($repo->departuresForStudent($studentId)) === 3, 'The exceptional release is added to the history, not substituted');

    $service->setRestriction($studentId, false, null, null, null, $actorId);
    $cleared = $service->restriction($studentId, true);
    check($cleared !== null && (int) $cleared['is_restricted'] === 0, 'Clearing the restriction is recorded');

    // The guardian-basis success path is proven on the second learner, because
    // the first has already left three times today and a fourth release is
    // (correctly) refused as a duplicate departure.
    $db->prepare("INSERT INTO student_guardians (student_id, guardian_id, relationship, is_primary, is_emergency, can_pickup, receives_reports, created_at) VALUES (:s, :g, 'father', 1, 1, 1, 1, NOW())")
        ->execute(['s' => $otherId ?: $studentId, 'g' => $guardianId]);
    $byGuardian = $service->release($otherId ?: $studentId, [
        'basis' => 'guardian',
        'guardian_id' => $guardianId,
    ], $actorId, false, $yearId);
    check($byGuardian['basis'] === 'guardian', 'A permitted guardian can collect on the guardian basis');
    $last = $repo->departuresForStudent($otherId ?: $studentId)[0];
    check($last['released_to_name'] === 'QA Gate Guardian', 'The guardian basis stores the guardian name, not free text');
    check($last['id_document'] === null || $last['pickup_authorization_id'] === null, 'A guardian release is not disguised as an authorization');

    fwrite(STDOUT, "\nGate board\n");
    check($repo->releasedToday($studentId, $today) === true, "Today's release is visible to the board");
    $board = $service->departuresOn($today);
    check(count(array_filter($board, static fn (array $row): bool => (int) $row['student_id'] === $studentId)) === 3, 'All three departures of the restricted learner appear on the daily board');
    check(count(array_filter($board, static fn (array $row): bool => (int) $row['student_id'] === ($otherId ?: $studentId))) === 1, 'The guardian release appears on the daily board for its own learner');
    $search = $service->search((string) $db->query('SELECT student_code FROM students WHERE id = ' . $studentId)->fetchColumn(), $yearId);
    check($search !== [], 'The board finds the learner by student number');
    check($service->search('a', $yearId) === [], 'A one-character search returns nothing rather than the whole school');

    $db->rollBack();
    fwrite(STDOUT, "\n" . str_repeat('-', 60) . "\n");
    fwrite(STDOUT, "Gate & pickup: {$passed} passed, {$failed} failed\n");
    exit($failed === 0 ? 0 : 1);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Gate test aborted: ' . $e->getMessage() . "\n");
    exit(1);
}
