<?php

declare(strict_types=1);

/**
 * Examination sittings (REQ-5.11).
 *
 * Drives the real repository and service inside a transaction that is always
 * rolled back. It tries to break the scheduling rules:
 *
 *  - a sitting in the past, with a reversed time, an unknown room, subject or
 *    class, an invalid capacity or an invalid type;
 *  - two overlapping sittings in the same room;
 *  - one person invigilating two overlapping sittings;
 *  - one learner invited to two overlapping sittings;
 *  - a duplicate candidate, a candidate beyond capacity, a learner outside the
 *    sitting's class, an unknown student code and an unenrolled learner;
 *  - a replacement candidate with no approved opportunity and no written
 *    authorisation;
 *  - publishing with no candidate or no lead invigilator;
 *  - recording attendance before publication;
 *  - completing with an unmarked candidate;
 *  - cancelling without a reason, completing twice, cancelling a completed
 *    sitting, and marking a candidate through another sitting;
 *  - every step must reach the audit trail.
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';
restore_exception_handler();

use App\Database;
use App\Middleware\AcademicYearContext;
use App\Repositories\ExamRepository;
use App\Repositories\ExamSittingRepository;
use App\Services\ExamSittingService;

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
$repo = new ExamSittingRepository();
$service = new ExamSittingService($repo);
$suffix = strtolower(bin2hex(random_bytes(3)));

$year = $db->query('SELECT * FROM academic_years WHERE is_active = 1 ORDER BY id LIMIT 1')->fetch();
$yearId = $year === false ? 0 : (int) $year['id'];
AcademicYearContext::set($year === false ? null : [
    'id' => $yearId,
    'label' => (string) $year['label'],
    'is_closed' => (int) $year['is_closed'],
]);

fwrite(STDOUT, "Schema\n");
$hasTables = false;
try {
    $db->query('SELECT 1 FROM exam_sittings LIMIT 1');
    $db->query('SELECT 1 FROM exam_sitting_candidates LIMIT 1');
    $db->query('SELECT 1 FROM exam_sitting_invigilators LIMIT 1');
    $hasTables = true;
} catch (Throwable) {
    $hasTables = false;
}
check($hasTables, 'The three sitting tables exist');
check($yearId > 0, 'An active academic year exists');

if (!$hasTables || $yearId === 0) {
    fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
    fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
    exit(1);
}

$db->beginTransaction();

try {
    // --- Fixtures ---------------------------------------------------------
    $students = $db->prepare(
        "SELECT s.id, s.student_code, s.full_name, e.class_id
           FROM student_enrollments e
           JOIN students s ON s.id = e.student_id
          WHERE e.academic_year_id = :year AND e.status = 'active' AND e.class_id IS NOT NULL
            AND NOT EXISTS (
                SELECT 1 FROM baccalaureate_exception_cases c
                 WHERE c.student_id = s.id AND c.academic_year_id = :year2
                   AND c.approval_status = 'approved' AND c.second_opportunity_used_on IS NULL
            )
          ORDER BY e.class_id, s.id"
    );
    $students->execute(['year' => $yearId, 'year2' => $yearId]);
    $candidates = $students->fetchAll() ?: [];
    check(count($candidates) >= 2, 'At least two enrolled learners without a used opportunity exist');
    if (count($candidates) < 2) {
        throw new RuntimeException('fixtures_unavailable');
    }
    $studentA = $candidates[0];
    $studentB = null;
    foreach ($candidates as $row) {
        if ((int) $row['class_id'] !== (int) $studentA['class_id']) {
            $studentB = $row;
            break;
        }
    }
    if ($studentB === null) {
        $studentB = $candidates[count($candidates) - 1];
    }
    check((int) $studentA['class_id'] !== (int) $studentB['class_id'], 'The two probe learners are in different classes');

    $users = $db->query('SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 2')->fetchAll() ?: [];
    check(count($users) >= 2, 'At least two active accounts exist');
    $userA = (int) $users[0]['id'];
    $userB = (int) $users[1]['id'];

    $deactivatedRoom = 'old-' . $suffix;
    $db->prepare(
        'INSERT INTO rooms (code, name_en, name_ar, capacity, kind, is_active, created_at, updated_at)
         VALUES (:code, :en, :ar, 10, "classroom", 0, NOW(), NOW())'
    )->execute(['code' => $deactivatedRoom, 'en' => 'Old Room ' . $suffix, 'ar' => 'قاعة قديمة']);
    $deactivatedRoomId = (int) $db->lastInsertId();

    $roomIds = [];
    foreach (['a', 'b'] as $tag) {
        $db->prepare(
            'INSERT INTO rooms (code, name_en, name_ar, capacity, kind, is_active, created_at, updated_at)
             VALUES (:code, :en, :ar, :cap, "hall", 1, NOW(), NOW())'
        )->execute([
            'code' => 'probe-' . $tag . '-' . $suffix,
            'en' => 'Probe Hall ' . strtoupper($tag) . ' ' . $suffix,
            'ar' => 'قاعة اختبار ' . strtoupper($tag),
            'cap' => $tag === 'a' ? 1 : 40,
        ]);
        $roomIds[$tag] = (int) $db->lastInsertId();
    }
    check(count($roomIds) === 2 && $roomIds['a'] > 0 && $roomIds['b'] > 0, 'Two probe rooms are created');
    $roomA = $roomIds['a'];
    $roomB = $roomIds['b'];

    $examRepo = new ExamRepository();
    $examId = $examRepo->create($yearId, 'Sitting Probe ' . $suffix, 'اختبار جلسات ' . $suffix, 1, 100, 100);
    check($examId > 0, 'A probe examination is created');

    $subject = $db->query('SELECT id FROM subjects ORDER BY id LIMIT 1')->fetchColumn();
    $subjectId = $subject === false ? null : (int) $subject;
    $classId = (int) $studentA['class_id'];
    $tomorrow = date('Y-m-d', strtotime('+1 day'));

    // --- Creation rules ---------------------------------------------------
    fwrite(STDOUT, "\nCreation\n");
    refuses(fn () => $service->create(999999, 'regular', $tomorrow, '09:00', '11:00', null, null, null, null, '', null), 'exam_not_found', 'An unknown examination is refused');
    refuses(fn () => $service->create($examId, 'weekly', $tomorrow, '09:00', '11:00', null, null, null, null, '', null), 'type_invalid', 'An unknown sitting type is refused');
    refuses(fn () => $service->create($examId, 'regular', '2027-02-30', '09:00', '11:00', null, null, null, null, '', null), 'date_invalid', 'An impossible date is refused');
    refuses(fn () => $service->create($examId, 'regular', date('Y-m-d', strtotime('-1 day')), '09:00', '11:00', null, null, null, null, '', null), 'date_past', 'A past date is refused');
    refuses(fn () => $service->create($examId, 'regular', $tomorrow, '9am', '11:00', null, null, null, null, '', null), 'time_invalid', 'An invalid start time is refused');
    refuses(fn () => $service->create($examId, 'regular', $tomorrow, '11:00', '09:00', null, null, null, null, '', null), 'time_order', 'A reversed time window is refused');
    refuses(fn () => $service->create($examId, 'regular', $tomorrow, '09:00', '11:00', 999999, null, null, null, '', null), 'room_not_found', 'An unknown room is refused');
    refuses(fn () => $service->create($examId, 'regular', $tomorrow, '09:00', '11:00', $deactivatedRoomId, null, null, null, '', null), 'room_not_found', 'A deactivated room is refused');
    refuses(fn () => $service->create($examId, 'regular', $tomorrow, '09:00', '11:00', null, 999999, null, null, '', null), 'subject_not_found', 'An unknown subject is refused');
    refuses(fn () => $service->create($examId, 'regular', $tomorrow, '09:00', '11:00', null, null, 999999, null, '', null), 'class_not_found', 'A class outside the year is refused');
    refuses(fn () => $service->create($examId, 'regular', $tomorrow, '09:00', '11:00', null, null, null, 0, '', null), 'capacity_invalid', 'A zero capacity is refused');
    refuses(fn () => $service->create($examId, 'regular', $tomorrow, '09:00', '11:00', null, null, null, 1001, '', null), 'capacity_invalid', 'A capacity above 1000 is refused');
    refuses(fn () => $service->create($examId, 'regular', $tomorrow, '09:00', '11:00', null, null, null, null, str_repeat('a', 501), null), 'notes_too_long', 'A 501-character note is refused');

    $sitting1 = $service->create($examId, 'regular', $tomorrow, '09:00', '11:00', $roomA, $subjectId, null, 1, 'Probe sitting', $userA);
    $row1 = $repo->find($sitting1);
    check((string) $row1['status'] === 'planned', 'A new sitting starts planned');
    check((int) $row1['capacity'] === 1, 'The stated capacity is stored');
    check((string) $row1['start_time'] === '09:00:00', 'The start time is stored');

    refuses(fn () => $service->create($examId, 'regular', $tomorrow, '10:00', '12:00', $roomA, null, null, null, '', null), 'room_conflict', 'An overlapping booking of the same room is refused');

    $sitting2 = $service->create($examId, 'regular', $tomorrow, '09:00', '11:00', $roomB, $subjectId, null, 40, '', null);
    check($sitting2 > 0, 'A second overlapping sitting in another room is allowed');
    $sitting3 = $service->create($examId, 'regular', $tomorrow, '13:00', '15:00', null, null, null, null, '', null);
    $sitting4 = $service->create($examId, 'regular', $tomorrow, '16:00', '17:00', null, null, null, null, '', null);
    $sitting5 = $service->create($examId, 'replacement', $tomorrow, '18:00', '19:00', null, $subjectId, null, null, '', null);

    // --- Invigilators -----------------------------------------------------
    fwrite(STDOUT, "\nInvigilators\n");
    refuses(fn () => $service->addInvigilator($repo->find($sitting1), 999999, 'lead', null), 'user_not_found', 'An unknown invigilator is refused');
    refuses(fn () => $service->addInvigilator($repo->find($sitting1), $userA, 'observer', null), 'role_invalid', 'An unknown role is refused');

    $lead1 = $service->addInvigilator($repo->find($sitting1), $userA, 'lead', $userA);
    check($lead1 > 0, 'A lead invigilator is assigned');
    refuses(fn () => $service->addInvigilator($repo->find($sitting1), $userA, 'assistant', null), 'already_invigilating', 'The same person cannot hold two roles in one sitting');
    refuses(fn () => $service->addInvigilator($repo->find($sitting2), $userA, 'assistant', null), 'invigilator_conflict', 'One person cannot invigilate two overlapping sittings');
    check($service->addInvigilator($repo->find($sitting2), $userB, 'lead', $userA) > 0, 'A different person can invigilate the second sitting');
    check($service->addInvigilator($repo->find($sitting3), $userA, 'lead', null) > 0, 'A non-overlapping sitting accepts the same invigilator');

    // --- Candidates -------------------------------------------------------
    fwrite(STDOUT, "\nCandidates\n");
    refuses(fn () => $service->addCandidate($repo->find($sitting1), 'NO-SUCH-CODE', '', '', null), 'student_not_found', 'An unknown student code is refused');

    $outside = $db->prepare(
        "SELECT s.student_code FROM students s
          WHERE NOT EXISTS (SELECT 1 FROM student_enrollments e
                             WHERE e.student_id = s.id AND e.academic_year_id = :year)
          LIMIT 1"
    );
    $outside->execute(['year' => $yearId]);
    $outsideCode = $outside->fetchColumn();
    if ($outsideCode !== false) {
        refuses(fn () => $service->addCandidate($repo->find($sitting1), (string) $outsideCode, '', '', null), 'student_not_enrolled', 'A learner not enrolled this year is refused');
    }

    $candidate1 = $service->addCandidate($repo->find($sitting1), (string) $studentA['student_code'], '', 'Probe candidate', $userA);
    check($candidate1 > 0, 'An enrolled learner is invited');
    check((string) $repo->findCandidate($candidate1)['status'] === 'invited', 'A candidate starts invited');
    check($repo->findCandidate($candidate1)['attempt_number'] === null, 'A regular sitting records no attempt number');

    refuses(fn () => $service->addCandidate($repo->find($sitting1), (string) $studentA['student_code'], '', '', null), 'already_scheduled', 'The same learner cannot be invited twice');
    refuses(fn () => $service->addCandidate($repo->find($sitting1), (string) $studentB['student_code'], '', '', null), 'sitting_full', 'A candidacy beyond capacity is refused');
    refuses(fn () => $service->addCandidate($repo->find($sitting2), (string) $studentA['student_code'], '', '', null), 'candidate_conflict', 'A learner cannot be in two overlapping sittings');

    $classSitting = $service->create($examId, 'regular', $tomorrow, '20:00', '21:00', null, null, $classId, null, '', null);
    refuses(fn () => $service->addCandidate($repo->find($classSitting), (string) $studentB['student_code'], '', '', null), 'student_not_in_class', 'A learner outside the sitting class is refused');

    // --- Replacement authorisation ---------------------------------------
    fwrite(STDOUT, "\nReplacement authorisation\n");
    refuses(fn () => $service->addCandidate($repo->find($sitting5), (string) $studentB['student_code'], '', '', null), 'authorization_required', 'A replacement candidate without an approved opportunity or reference is refused');
    $replacementCandidate = $service->addCandidate($repo->find($sitting5), (string) $studentB['student_code'], 'School authorisation 12/2026', '', null);
    $replacementRow = $repo->findCandidate($replacementCandidate);
    check((int) $replacementRow['attempt_number'] >= 2, 'A replacement candidate is recorded against attempt 2 or later');

    // --- Publish, attendance, complete -----------------------------------
    fwrite(STDOUT, "\nPublication and attendance\n");
    refuses(fn () => $service->publish($repo->find($sitting3), null), 'no_candidates', 'A sitting with no candidates cannot be published');

    $withCandidate = $service->addCandidate($repo->find($sitting3), (string) $studentA['student_code'], '', '', null);
    $candidate4 = $service->addCandidate($repo->find($sitting4), (string) $studentA['student_code'], '', '', null);
    refuses(fn () => $service->publish($repo->find($sitting4), null), 'lead_invigilator_required', 'A sitting with no lead invigilator cannot be published');
    refuses(fn () => $service->markCandidate($repo->find($sitting4), $repo->findCandidate($candidate4), 'attended', null), 'sitting_not_open', 'Attendance cannot be recorded before publication');

    $service->publish($repo->find($sitting1), $userA);
    $published = $repo->find($sitting1);
    check((string) $published['status'] === 'open', 'A published sitting is open');
    check($published['notified_at'] !== null, 'Publication records the notice time');
    refuses(fn () => $service->publish($repo->find($sitting1), null), 'invalid_transition', 'A sitting cannot be published twice');

    refuses(fn () => $service->markCandidate($repo->find($sitting1), $repo->findCandidate($candidate1), 'present', null), 'status_invalid', 'An unknown attendance status is refused');
    refuses(fn () => $service->markCandidate($repo->find($sitting3), $repo->findCandidate($candidate1), 'attended', null), 'candidate_not_in_sitting', 'A candidate cannot be marked through another sitting');

    $service->markCandidate($repo->find($sitting1), $repo->findCandidate($candidate1), 'attended', $userA);
    check((string) $repo->findCandidate($candidate1)['status'] === 'attended', 'Attendance is recorded');
    $service->complete($repo->find($sitting1), $userA);
    check((string) $repo->find($sitting1)['status'] === 'completed', 'A fully marked sitting can be completed');
    refuses(fn () => $service->complete($repo->find($sitting1), null), 'invalid_transition', 'A completed sitting cannot be completed again');
    refuses(fn () => $service->cancel($repo->find($sitting1), 'A valid reason', null), 'already_completed', 'A completed sitting cannot be cancelled');

    // sitting3: one invited candidate, published, so completion is refused.
    $service->publish($repo->find($sitting3), null);
    refuses(fn () => $service->complete($repo->find($sitting3), null), 'attendance_incomplete', 'Completion is refused while a candidate is unmarked');
    $service->markCandidate($repo->find($sitting3), $repo->findCandidate($withCandidate), 'absent', null);
    $service->complete($repo->find($sitting3), null);
    check((string) $repo->find($sitting3)['status'] === 'completed', 'Completion is allowed once every candidate is marked');

    // --- Cancellation -----------------------------------------------------
    fwrite(STDOUT, "\nCancellation\n");
    refuses(fn () => $service->cancel($repo->find($sitting2), '', null), 'reason_required', 'Cancellation without a reason is refused');
    refuses(fn () => $service->cancel($repo->find($sitting2), 'no', null), 'reason_required', 'A two-character reason is refused');
    $service->cancel($repo->find($sitting2), 'Room unavailable after a flood', $userA);
    check((string) $repo->find($sitting2)['status'] === 'cancelled', 'A planned sitting can be cancelled with a reason');
    refuses(fn () => $service->cancel($repo->find($sitting2), 'Again, with a reason', null), 'already_cancelled', 'A cancelled sitting cannot be cancelled again');
    refuses(fn () => $service->addCandidate($repo->find($sitting2), (string) $studentB['student_code'], '', '', null), 'sitting_closed', 'A cancelled sitting accepts no candidate');
    refuses(fn () => $service->addInvigilator($repo->find($sitting2), $userB, 'assistant', null), 'sitting_closed', 'A cancelled sitting accepts no invigilator');

    // --- Assignment removal ----------------------------------------------
    fwrite(STDOUT, "\nAssignment removal\n");
    $assignment = $repo->activeInvigilator($sitting4, $userB);
    check($assignment === null, 'No assignment exists yet on the spare sitting');
    $assignmentId = $service->addInvigilator($repo->find($sitting4), $userB, 'assistant', null);
    $service->removeInvigilator($repo->find($sitting4), $repo->findInvigilator($assignmentId), $userA);
    check($repo->findInvigilator($assignmentId)['removed_at'] !== null, 'An assignment is ended, never deleted');
    refuses(fn () => $service->removeInvigilator($repo->find($sitting4), $repo->findInvigilator($assignmentId), null), 'already_removed', 'An ended assignment cannot be ended twice');
    refuses(fn () => $service->removeInvigilator($repo->find($sitting4), $repo->findInvigilator($lead1), null), 'invigilator_not_in_sitting', 'An assignment cannot be ended through another sitting');

    // --- Audit trail ------------------------------------------------------
    fwrite(STDOUT, "\nAudit trail\n");
    $stmt = $db->prepare("SELECT action FROM activity_logs WHERE action LIKE 'exam.sitting%' OR action LIKE 'exam.candidate%' OR action LIKE 'exam.invigilator%' ORDER BY id DESC LIMIT 80");
    $stmt->execute();
    $logged = array_column($stmt->fetchAll(), 'action');
    foreach ([
        'exam.sitting_created',
        'exam.sitting_published',
        'exam.sitting_completed',
        'exam.sitting_cancelled',
        'exam.candidate_scheduled',
        'exam.candidate_attended',
        'exam.invigilator_assigned',
        'exam.invigilator_removed',
    ] as $expected) {
        check(in_array($expected, $logged, true), 'Audit trail records ' . $expected);
    }
} catch (Throwable $e) {
    check(false, 'The sitting suite ran to completion (' . $e->getMessage() . ')');
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

fwrite(STDOUT, "\n" . str_repeat('=', 60) . "\n");
fwrite(STDOUT, "{$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
